<?php

namespace App\Services;

use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Enums\EmploymentStatus;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\GmailAccount;
use App\Models\Store;
use App\Models\User;
use App\Support\Brand;
use App\Support\Tenancy;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

class PaymentReminderService
{
    public const MISSING_CONNECTION_MESSAGE = 'Chưa kết nối Gmail. Hãy vào menu Kết nối Gmail, thêm hộp thư và mật khẩu ứng dụng rồi thử gửi lại.';

    public const AUTOMATIC_REMINDERS_PAUSED_MESSAGE = 'Tính năng gửi mail tự động đang tạm dừng.';

    public function __construct(
        private StoreMetricsService $metrics,
        private GmailMailer $gmail,
    ) {}

    public function connectedAccount(?int $userId): ?GmailAccount
    {
        return $this->sendableAccounts($userId)->first();
    }

    /** @return Collection<int, GmailAccount> */
    public function sendableAccounts(?int $userId): Collection
    {
        return Tenancy::runAs(
            $userId ?? Tenancy::id(),
            fn (): Collection => GmailAccount::sendable(),
        );
    }

    public function requireConnectedAccount(?int $userId): GmailAccount
    {
        $account = $this->connectedAccount($userId);

        if ($account === null) {
            throw new RuntimeException(self::MISSING_CONNECTION_MESSAGE);
        }

        return $account;
    }

    /**
     * @return array{to: list<string>, subject: string, body: string, template: ?EmailTemplate}
     */
    public function draft(Store $store, ?EmailTemplate $template = null): array
    {
        $template ??= $this->defaultTemplate();
        $metrics = $this->metrics->forStore($store);
        $to = $this->recipientsFor($store);
        $replacements = $this->replacements($store, $metrics);

        return [
            'to' => $to,
            'subject' => strtr($template?->subject ?? 'Payment reminder — {{store_name}}', $replacements),
            'body' => strtr($this->applyAppName($template?->body ?? $this->fallbackBody()), $replacements),
            'template' => $template,
        ];
    }

    public function defaultTemplate(): ?EmailTemplate
    {
        return EmailTemplate::query()
            ->where('is_default', true)
            ->orderByRaw("type = 'payment_reminder' desc")
            ->orderBy('name')
            ->first()
            ?? EmailTemplate::query()->where('type', 'payment_reminder')->orderBy('name')->first()
            ?? EmailTemplate::query()->orderBy('name')->first();
    }

    /**
     * @return array<int, string>
     */
    public function templateOptions(): array
    {
        return EmailTemplate::query()
            ->orderByDesc('is_default')
            ->orderByRaw("type = 'payment_reminder' desc")
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (EmailTemplate $template): array => [
                $template->id => $template->name.($template->is_default ? ' (Mặc định)' : ''),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return array<string, string>
     */
    public function replacements(Store $store, ?array $metrics = null): array
    {
        $metrics ??= $this->metrics->forStore($store);

        return [
            '{{store_name}}' => $store->name,
            '{{unpaid_amount}}' => '$'.number_format((float) $metrics['unpaid_usd'], 2),
            '{{total_commission}}' => '$'.number_format((float) $metrics['commissions_usd'], 2),
            '{{paid_amount}}' => '$'.number_format((float) $metrics['payments_usd'], 2),
            '{{next_payment_date}}' => optional($store->next_payment_date)?->format('d/m/Y') ?? 'N/A',
            '{{payment_term_days}}' => (string) ($store->payment_term_days ?? 30),
            '{{email_account}}' => filled($store->login_email) ? (string) $store->login_email : 'N/A',
            '{{name_account}}' => filled($store->login_username) ? (string) $store->login_username : 'N/A',
        ];
    }

    /** @return list<string> */
    public function recipientsFor(Store $store): array
    {
        $contactEmails = $store->contacts()
            ->whereNotNull('email')
            ->orderByRaw("type = 'payment_support' desc")
            ->pluck('email');

        return self::normalizeRecipients($contactEmails->merge([
            $store->registration_email,
            $store->login_email,
            $store->payment_email,
        ]));
    }

    /**
     * @param  iterable<string|null>  $emails
     * @return list<string>
     */
    public static function normalizeRecipients(iterable $emails): array
    {
        $normalized = [];

        foreach ($emails as $email) {
            foreach (preg_split('/[,\s;]+/', (string) $email) ?: [] as $part) {
                $part = mb_strtolower(trim($part));

                if ($part !== '' && filter_var($part, FILTER_VALIDATE_EMAIL) && ! in_array($part, $normalized, true)) {
                    $normalized[] = $part;
                }
            }
        }

        return array_values($normalized);
    }

    public function automaticMailboxUser(Store $store): ?User
    {
        $creator = $store->user_id !== null
            ? User::query()->whereKey($store->user_id)->first()
            : null;

        if ($creator instanceof User && $this->canSendAutomaticReminders($creator, $store) && $this->connectedAccount($creator->id) !== null) {
            return $creator;
        }

        return $this->adminWithMailbox();
    }

    public function outstandingBalanceUsd(Store $store): float
    {
        return round((float) $this->metrics->forStore($store)['unpaid_usd'], 2);
    }

    public function shouldPauseAutomaticReminders(Store $store): bool
    {
        return $this->outstandingBalanceUsd($store) <= 0;
    }

    /** Automatic mail goes only to the partner address, and only after a reminder day is set. */
    public function canSendAutomaticReminder(Store $store): bool
    {
        return filled($store->registration_email)
            && (filled($store->reminder_day_1) || filled($store->reminder_day_2) || filled($store->reminder_day_3));
    }

    public function canSendAutomaticReminders(User $user, Store $store): bool
    {
        if ($user->employment_status === EmploymentStatus::Resigned) {
            return false;
        }

        if (! $this->userCanAccessStore($user, $store)) {
            return false;
        }

        return $this->userCanManageMail($user);
    }

    public function send(
        Store $store,
        string|array $to,
        string $subject,
        string $body,
        ?EmailTemplate $template = null,
        EmailTrigger $trigger = EmailTrigger::Manual,
        ?CarbonInterface $scheduledFor = null,
        ?EmailLog $existing = null,
        ?int $mailboxUserId = null,
    ): EmailLog {
        $recipients = self::normalizeRecipients(is_array($to) ? $to : [$to]);

        if ($recipients === []) {
            throw new RuntimeException('Thiếu email người nhận.');
        }

        $mailboxUserId ??= $this->resolveMailboxUserId($store, $trigger);

        $this->requireConnectedAccount($mailboxUserId);

        $log = $existing ?? EmailLog::query()->create([
            'store_id' => $store->id,
            'email_template_id' => $template?->id,
            'to_email' => implode(', ', $recipients),
            'subject' => $subject,
            'body' => $body,
            'status' => EmailLogStatus::Draft,
            'trigger' => $trigger,
            'provider' => EmailProvider::Gmail,
        ]);

        if ($scheduledFor !== null && $scheduledFor->isFuture()) {
            $log->update([
                'status' => EmailLogStatus::Scheduled,
                'scheduled_for' => $scheduledFor,
                'trigger' => EmailTrigger::Schedule,
            ]);

            return $log;
        }

        return $this->deliver($log, $mailboxUserId);
    }

    public function deliver(EmailLog $log, ?int $mailboxUserId = null): EmailLog
    {
        $log->increment('attempt_count');

        $accounts = $this->sendableAccounts($mailboxUserId ?? $log->user_id ?? Tenancy::id());

        if ($accounts->isEmpty()) {
            $log->update([
                'status' => EmailLogStatus::Failed,
                'error_message' => self::MISSING_CONNECTION_MESSAGE,
            ]);

            throw new RuntimeException(self::MISSING_CONNECTION_MESSAGE);
        }

        $lastException = null;

        foreach ($accounts as $account) {
            try {
                $messageId = $this->gmail->send(
                    $account,
                    self::normalizeRecipients([$log->to_email]),
                    $log->subject,
                    $log->body,
                );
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
            } catch (Throwable $exception) {
                $lastException = $exception;
            }
        }

        $log->update([
            'status' => EmailLogStatus::Failed,
            'error_message' => $lastException?->getMessage(),
        ]);

        throw $lastException ?? new RuntimeException(self::MISSING_CONNECTION_MESSAGE);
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

    private function resolveMailboxUserId(Store $store, EmailTrigger $trigger): ?int
    {
        if ($trigger === EmailTrigger::Schedule && Tenancy::id() === null) {
            return $this->automaticMailboxUser($store)?->getKey() ?? $store->user_id;
        }

        return Tenancy::id() ?? $store->user_id;
    }

    private function userCanAccessStore(User $user, Store $store): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $assigned = Tenancy::assignedStoreIds((int) $user->getKey()) ?? [];

        return in_array((int) $store->getKey(), $assigned, true);
    }

    private function userCanManageMail(User $user): bool
    {
        return $user->canAccessPermission(UserPermission::GmailConnection->value);
    }

    private function adminWithMailbox(): ?User
    {
        $admins = User::query()
            ->where('role', UserRole::Admin)
            ->where(function ($query): void {
                $query->where('employment_status', EmploymentStatus::Working)
                    ->orWhereNull('employment_status');
            })
            ->orderBy('id')
            ->get();

        foreach ($admins as $admin) {
            if ($this->connectedAccount($admin->id) !== null) {
                return $admin;
            }
        }

        return $admins->first();
    }

    private function fallbackBody(): string
    {
        $name = Brand::name();

        return <<<TXT
Hello,

This is a friendly reminder regarding unpaid affiliate commissions for {{store_name}}.

Total commissions: {{total_commission}}
Already paid: {{paid_amount}}
Outstanding balance: {{unpaid_amount}}
Expected payment date: {{next_payment_date}} (Net {{payment_term_days}})

Please let us know the payment status or the expected transfer date.

Thank you,
{$name}
TXT;
    }

    private function applyAppName(string $text): string
    {
        return str_replace(['AFF Manager', 'Manager Store'], Brand::name(), $text);
    }
}
