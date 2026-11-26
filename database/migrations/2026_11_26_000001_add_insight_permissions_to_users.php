<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $newPermissions = [
        'profit_loss',
        'no_orders',
        'reports',
        'payment_calendar',
        'gmail_connection',
        'google_ads_connection',
        'settings',
    ];

    public function up(): void
    {
        DB::table('users')->orderBy('id')->each(function (object $user): void {
            $current = $user->permissions ? (json_decode($user->permissions, true) ?: []) : [];
            $merged = array_values(array_unique(array_merge($current, $this->newPermissions)));

            DB::table('users')->where('id', $user->id)->update([
                'permissions' => json_encode($merged, JSON_THROW_ON_ERROR),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('users')->orderBy('id')->each(function (object $user): void {
            $current = $user->permissions ? (json_decode($user->permissions, true) ?: []) : [];
            $filtered = array_values(array_diff($current, $this->newPermissions));

            DB::table('users')->where('id', $user->id)->update([
                'permissions' => json_encode($filtered, JSON_THROW_ON_ERROR),
            ]);
        });
    }
};
