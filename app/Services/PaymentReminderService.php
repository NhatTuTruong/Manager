<?php

namespace App\Services;

use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\GmailAccount;
use App\Models\Store;
use App\Support\Tenancy;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use Throwable;

class PaymentReminderService
{
    public function __construct(
        private StoreMetricsService $metrics,
        private GmailMailer $gmail,
    ) {}

    /**
     * @return array{to: string, subject: string, body: string, template: ?EmailTemplate}
     */
    public function draft(Store $store): array
    {
        $template = Tenancy::runAs($store->user_id, fn (): ?EmailTemplate => EmailTemplate::query()
            ->where('type', 'payment_reminder')
            ->where('is_default', true)
            ->first()
            ?? EmailTemplate::query()->where('type', 'payment_reminder')->first());

        $metrics = $this->metrics->forStore($store);
        $contact = $store->contacts()->orderByRaw("type = 'payment_support' desc")->first();
        $to = $contact?->email
            ?? $store->registration_email
            ?? '';

        $replacements = [
            '{{store_name}}' => $store->name,
            '{{unpaid_amount}}' => '$'.number_format($metrics['unpaid_usd'], 2),
            '{{total_commission}}' => '$'.number_format($metrics['commissions_usd'], 2),
            '{{paid_amount}}' => '$'.number_format($metrics['payments_usd'], 2),
            '{{next_payment_date}}' => optional($store->next_payment_date)?->format('d/m/Y') ?? 'N/A',
            '{{payment_term_days}}' => (string) ($store->payment_term_days ?? 30),
        ];

        $subject = strtr($template?->subject ?? 'Payment reminder — {{store_name}}', $replacements);
        $body = strtr($template?->body ?? $this->fallbackBody(), $replacements);

        return [
            'to' => $to,
            'subject' => $subject,
            'body' => $body,
            'template' => $template,
        ];
    }

    public function send(
        Store $store,
        string $to,
        string $subject,
        string $body,
        ?EmailTemplate $template = null,
        EmailTrigger $trigger = EmailTrigger::Manual,
        ?CarbonInterface $scheduledFor = null,
        ?EmailLog $existing = null,
    ): EmailLog {
        $log = $existing ?? EmailLog::query()->create([
            'store_id' => $store->id,
            'email_template_id' => $template?->id,
            'to_email' => $to,
            'subject' => $subject,
            'body' => $body,
            'status' => EmailLogStatus::Draft,
            'trigger' => $trigger,
            'provider' => EmailProvider::Mail,
        ]);

        if ($scheduledFor !== null && $scheduledFor->isFuture()) {
            $log->update([
                'status' => EmailLogStatus::Scheduled,
                'scheduled_for' => $scheduledFor,
                'trigger' => EmailTrigger::Schedule,
            ]);

            return $log;
        }

        return $this->deliver($log);
    }

    public function deliver(EmailLog $log): EmailLog
    {
        $log->increment('attempt_count');

        try {
            $account = Tenancy::runAs($log->user_id, fn (): ?GmailAccount => GmailAccount::defaultActive());

            if ($account) {
                $messageId = $this->gmail->send($account, $log->to_email, $log->subject, $log->body);
                $log->update([
                    'gmail_account_id' => $account->id,
                    'from_email' => $account->email,
                    'provider' => EmailProvider::Gmail,
                    'gmail_message_id' => $messageId,
                    'status' => EmailLogStatus::Sent,
                    'sent_at' => now(),
                    'error_message' => null,
                ]);

                return $log->fresh();
            }

            Mail::raw($log->body, function ($message) use ($log): void {
                $message->to($log->to_email)->subject($log->subject);
            });

            $log->update([
                'from_email' => config('mail.from.address'),
                'provider' => EmailProvider::Mail,
                'status' => EmailLogStatus::Sent,
                'sent_at' => now(),
                'error_message' => null,
            ]);
        } catch (Throwable $exception) {
            $log->update([
                'status' => EmailLogStatus::Failed,
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return $log->fresh();
    }

    public function processDueScheduled(): int
    {
        $sent = 0;

        EmailLog::query()
            ->where('status', EmailLogStatus::Scheduled)
            ->whereNotNull('scheduled_for')
            ->where('scheduled_for', '<=', now())
            ->each(function (EmailLog $log) use (&$sent): void {
                try {
                    $this->deliver($log);
                    $sent++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return $sent;
    }

    public function alreadySentToday(Store $store): bool
    {
        return EmailLog::query()
            ->where('store_id', $store->id)
            ->where('trigger', EmailTrigger::Schedule)
            ->where('status', EmailLogStatus::Sent)
            ->whereDate('sent_at', today())
            ->exists();
    }

    private function fallbackBody(): string
    {
        return <<<'TXT'
Hello,

This is a friendly reminder regarding unpaid affiliate commissions for {{store_name}}.

Total commissions: {{total_commission}}
Already paid: {{paid_amount}}
Outstanding balance: {{unpaid_amount}}
Expected payment date: {{next_payment_date}} (Net {{payment_term_days}})

Please let us know the payment status or the expected transfer date.

Thank you,
AFF Manager
TXT;
    }
}
