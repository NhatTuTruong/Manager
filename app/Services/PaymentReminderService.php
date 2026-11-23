<?php

namespace App\Services;

use App\Enums\EmailLogStatus;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Store;
use Illuminate\Support\Facades\Mail;

class PaymentReminderService
{
    public function __construct(private StoreMetricsService $metrics) {}

    /**
     * @return array{to: string, subject: string, body: string, template: ?EmailTemplate}
     */
    public function draft(Store $store): array
    {
        $template = EmailTemplate::query()
            ->where('type', 'payment_reminder')
            ->where('is_default', true)
            ->first()
            ?? EmailTemplate::query()->where('type', 'payment_reminder')->first();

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

    public function send(Store $store, string $to, string $subject, string $body, ?EmailTemplate $template = null): EmailLog
    {
        $log = EmailLog::query()->create([
            'store_id' => $store->id,
            'email_template_id' => $template?->id,
            'to_email' => $to,
            'subject' => $subject,
            'body' => $body,
            'status' => EmailLogStatus::Draft,
        ]);

        try {
            Mail::raw($body, function ($message) use ($to, $subject): void {
                $message->to($to)->subject($subject);
            });

            $log->update([
                'status' => EmailLogStatus::Sent,
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update([
                'status' => EmailLogStatus::Failed,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }

        return $log;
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
