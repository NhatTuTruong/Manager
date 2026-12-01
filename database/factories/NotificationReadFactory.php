<?php

namespace Database\Factories;

use App\Models\NotificationRead;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationRead>
 */
class NotificationReadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'read_at' => now(),
        ];
    }
}
