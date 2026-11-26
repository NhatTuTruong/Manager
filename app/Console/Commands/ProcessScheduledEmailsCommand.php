<?php

namespace App\Console\Commands;

use App\Services\PaymentReminderService;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class ProcessScheduledEmailsCommand extends Command
{
    protected $signature = 'aff:process-scheduled-emails';

    protected $description = 'Gửi các email đã đến lịch';

    public function handle(PaymentReminderService $reminders): int
    {
        $sent = 0;

        Tenancy::forEachUser(function () use ($reminders, &$sent): void {
            $sent += $reminders->processDueScheduled();
        });

        $this->info("Đã gửi {$sent} email theo lịch.");

        return self::SUCCESS;
    }
}
