<?php

namespace App\Console\Commands;

use App\Enums\EmailTrigger;
use App\Models\AppSetting;
use App\Models\Store;
use App\Models\User;
use App\Services\PaymentReminderService;
use App\Support\Tenancy;
use Illuminate\Console\Command;
use Throwable;

class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'aff:send-reminders';

    protected $description = 'Gửi email nhắc thanh toán theo ngày đã cấu hình trên Store';

    public function handle(PaymentReminderService $reminders): int
    {
        $sent = 0;

        Tenancy::forEachUser(function (User $user) use ($reminders, &$sent): void {
            if (! AppSetting::current()->auto_reminders_enabled) {
                $this->line("{$user->email}: tự động nhắc đang tắt.");

                return;
            }

            $sent += $this->sendDueReminders($reminders);
        });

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
                    ->orWhere('reminder_day_2', $today);
            })
            ->each(function (Store $store) use ($reminders, &$sent): void {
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
