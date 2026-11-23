<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Models\Store;
use App\Services\PaymentReminderService;
use Illuminate\Console\Command;

class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'aff:send-reminders';

    protected $description = 'Send scheduled payment reminder emails for stores due today';

    public function handle(PaymentReminderService $reminders): int
    {
        $settings = AppSetting::current();

        if (! $settings->auto_reminders_enabled) {
            $this->info('Auto reminders are disabled.');

            return self::SUCCESS;
        }

        $today = now()->day;
        $sent = 0;

        Store::query()
            ->where('auto_reminder_enabled', true)
            ->where(function ($query) use ($today): void {
                $query->where('reminder_day_1', $today)
                    ->orWhere('reminder_day_2', $today);
            })
            ->each(function (Store $store) use ($reminders, &$sent): void {
                $draft = $reminders->draft($store);

                if (blank($draft['to'])) {
                    return;
                }

                $reminders->send($store, $draft['to'], $draft['subject'], $draft['body'], $draft['template']);
                $sent++;
            });

        $this->info("Sent {$sent} reminder emails.");

        return self::SUCCESS;
    }
}
