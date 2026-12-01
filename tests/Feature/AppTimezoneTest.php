<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppTimezoneTest extends TestCase
{
    public function test_application_uses_vietnam_utc_plus_seven(): void
    {
        $this->assertSame('Asia/Ho_Chi_Minh', config('app.timezone'));
        $this->assertSame('Asia/Ho_Chi_Minh', date_default_timezone_get());
        $this->assertSame(420, now()->utcOffset());
        $this->assertSame('Asia/Ho_Chi_Minh', Carbon::now()->timezoneName);
    }
}
