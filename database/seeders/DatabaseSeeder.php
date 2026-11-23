<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@affmanager.test'],
            [
                'name' => 'AFF Admin',
                'password' => 'password',
            ],
        );

        $this->call(AffManagerSeeder::class);
    }
}
