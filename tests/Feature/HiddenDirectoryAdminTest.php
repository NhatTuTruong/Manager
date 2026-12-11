<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HiddenDirectoryAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_unlisted_admin_can_sign_in_but_is_absent_from_the_user_list(): void
    {
        $this->seed();

        $hidden = User::factory()->create([
            'name' => 'Quản trị viên riêng',
            'email' => 'private-admin@affmanager.test',
            'role' => UserRole::Admin,
            'test_account' => true,
        ]);
        $visible = User::factory()->create([
            'name' => 'Quản trị viên hiện',
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($hidden);
        $this->get('/')->assertOk();

        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$visible])
            ->assertCanNotSeeTableRecords([$hidden]);
    }
}
