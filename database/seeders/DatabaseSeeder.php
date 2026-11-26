<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@affmanager.test'],
            [
                'name' => 'AFF Admin',
                'password' => 'password',
                'role' => UserRole::Admin->value,
            ],
        );

        Tenancy::runAs($admin, fn () => $this->call(AffManagerSeeder::class));
    }
}
