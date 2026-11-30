<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'ineffective' => 'inactive',
            'closed' => 'inactive',
            'discontinued' => 'inactive',
        ] as $from => $to) {
            DB::table('stores')->where('status', $from)->update(['status' => $to]);
        }
    }

    public function down(): void
    {
        DB::table('stores')->where('status', 'inactive')->update(['status' => 'closed']);
        DB::table('stores')->where('status', 'approved')->update(['status' => 'pending']);
        DB::table('stores')->where('status', 'no_ads')->update(['status' => 'testing']);
        DB::table('stores')->where('status', 'scaling')->update(['status' => 'active']);
        DB::table('stores')->where('status', 'locked')->update(['status' => 'paused']);
    }
};
