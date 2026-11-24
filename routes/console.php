<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('aff:evaluate-stores')->dailyAt('06:00');
Schedule::command('aff:send-reminders')->dailyAt('08:00');
Schedule::command('aff:process-scheduled-emails')->everyFiveMinutes();
Schedule::command('aff:sync-google-ads')->everyFifteenMinutes();
