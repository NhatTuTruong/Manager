<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_login_page_loads(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_guest_is_redirected_from_dashboard(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_authenticated_pages_load(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();

        $this->actingAs($user);

        foreach ([
            '/',
            '/stores',
            '/affiliate-networks',
            '/commissions',
            '/payments',
            '/payment-calendar',
            '/google-ads-accounts',
            '/google-ads-campaigns',
            '/ad-costs',
            '/email-templates',
            '/email-logs',
            '/profit-loss',
            '/store-evaluation',
            '/no-orders',
            '/reports',
            '/settings',
        ] as $uri) {
            $this->get($uri)->assertOk();
        }
    }
}
