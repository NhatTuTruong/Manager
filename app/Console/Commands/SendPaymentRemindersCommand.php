<?php

namespace App\Console\Commands;

use App\Enums\EmailTrigger;
use App\Models\AppSetting;
use App\Models\Store;
use App\Services\PaymentReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'aff:send-reminders';

    protected $description = 'Gửi email nhắc thanh toán theo ngày đã cấu hình trên Store';

    public function handle(PaymentReminderService $reminders): int
    {
        // Workspace chung: chạy một lần cho toàn bộ Store, không lặp theo từng user.
        $settings = AppSetting::current();

        if (! $settings->auto_reminders_enabled) {
            $this->line('Tự động nhắc đang tắt.');

            return self::SUCCESS;
        }

        $sendHour = (int) Carbon::parse($settings->reminder_send_time ?: '08:00:00')->format('G');

        if (now()->hour !== $sendHour) {
            $this->line('Chưa đến giờ gửi nhắc thanh toán.');

            return self::SUCCESS;
        }

        $sent = $this->sendDueReminders($reminders);

        $this->info("Đã gửi {$sent} email nhắc thanh toán.");

        return self::SUCCESS;
    }

    /** Sends today's reminders for the current owner's stores. */
    private function sendDueReminders(PaymentReminderService $reminders): int
    {
        $today = now()->day;
        $sent = 0;

        Store::query()
            ->where('auto_reminder_enabled', true)
            ->where(function ($query) use ($today): void {
                $query->where('reminder_day_1', $today)
                    ->orWhere('reminder_day_2', $today)
                    ->orWhere('reminder_day_3', $today);
            })
            ->each(function (Store $store) use ($reminders, &$sent): void {
                if (! $reminders->canSendAutomaticReminder($store) || $reminders->shouldPauseAutomaticReminders($store)) {
                    return;
                }

                if ($reminders->alreadySentToday($store)) {
                    return;
                }

                $draft = $reminders->draft($store);

                if (blank($draft['to'])) {
                    return;
                }

                try {
                    $reminders->send(
                        $store,
                        $draft['to'],
                        $draft['subject'],
                        $draft['body'],
                        $draft['template'],
                        EmailTrigger::Schedule,
                        mailboxUserId: $reminders->automaticMailboxUser($store)?->getKey(),
                    );
                    $sent++;
                } catch (Throwable $exception) {
                    report($exception);
                    $this->error("Store {$store->name}: {$exception->getMessage()}");
                }
            });

        return $sent;
    }
}
