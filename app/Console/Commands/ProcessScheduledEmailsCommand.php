<?php

namespace App\Console\Commands;

use App\Services\PaymentReminderService;
use Illuminate\Console\Command;

class ProcessScheduledEmailsCommand extends Command
{
    protected $signature = 'aff:process-scheduled-emails';

    protected $description = 'Gửi các email đã đến lịch';

    public function handle(PaymentReminderService $reminders): int
    {
        // Workspace chung: chạy một lần cho toàn bộ EmailLog.
        $sent = $reminders->processDueScheduled();

        $this->info("Đã gửi {$sent} email theo lịch.");

        return self::SUCCESS;
    }
}
