<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('aff:evaluate-stores')->dailyAt('06:00');
Schedule::command('aff:send-reminders')->hourly();
Schedule::command('aff:process-scheduled-emails')->everyFiveMinutes();
