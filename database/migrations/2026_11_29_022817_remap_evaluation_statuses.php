<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'scale_up' => 's',
            'maintain' => 'b',
            'stop' => 'd',
        ] as $from => $to) {
            DB::table('stores')->where('evaluation_status', $from)->update(['evaluation_status' => $to]);
        }
    }

    public function down(): void
    {
        foreach ([
            's' => 'scale_up',
            'a' => 'scale_up',
            'b' => 'maintain',
            'c' => 'maintain',
            'd' => 'stop',
            'n' => 'maintain',
        ] as $from => $to) {
            DB::table('stores')->where('evaluation_status', $from)->update(['evaluation_status' => $to]);
        }
    }
};
