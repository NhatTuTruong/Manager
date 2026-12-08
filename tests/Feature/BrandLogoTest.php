<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_logo_uses_the_public_svg(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => UserRole::Admin,
        ]));

        $name = config('app.name');

        $this->get('/')
            ->assertOk()
            ->assertSee('logo/logo.svg', false)
            ->assertSee('favicon.svg', false)
            ->assertSee($name, false);

        auth()->logout();

        $this->get('/login')
            ->assertOk()
            ->assertSee($name, false);
    }
}
