<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OwnerIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->manager = User::factory()->create([
            'role' => UserRole::Manager->value,
            'permissions' => ['stores', 'commissions'],
        ]);
    }

    public function test_user_only_sees_and_opens_their_own_records(): void
    {
        $this->actingAs($this->manager);
        $ownStore = Store::query()->create(['name' => 'Manager Store']);

        $this->assertSame($this->manager->id, $ownStore->user_id);
        $this->assertSame(['Manager Store'], Store::query()->pluck('name')->all());

        $adminStore = Store::withoutGlobalScopes()->where('user_id', $this->admin->id)->firstOrFail();
        $this->assertNull(Store::query()->find($adminStore->id));
        $this->get("/stores/{$adminStore->id}/edit")->assertNotFound();
    }

    public function test_admin_sees_every_users_records(): void
    {
        $this->actingAs($this->manager);
        Store::query()->create(['name' => 'Manager Store']);

        $this->actingAs($this->admin);

        $this->assertTrue(Store::query()->where('name', 'Manager Store')->exists());
        $this->assertGreaterThan(1, Store::query()->distinct()->count('user_id'));
    }

    public function test_child_records_follow_their_store_owner(): void
    {
        $this->actingAs($this->manager);
        $store = Store::query()->create(['name' => 'Manager Store']);

        $this->actingAs($this->admin);
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
        ]);

        $this->assertSame($this->manager->id, $commission->user_id);
    }

    public function test_user_cannot_attach_records_to_another_users_store(): void
    {
        $adminStore = Store::withoutGlobalScopes()->where('user_id', $this->admin->id)->firstOrFail();
        $this->actingAs($this->manager);

        $this->expectException(ValidationException::class);

        Commission::query()->create([
            'store_id' => $adminStore->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 10,
        ]);
    }

    public function test_settings_are_separate_per_user(): void
    {
        $this->actingAs($this->admin);
        AppSetting::current()->update(['usd_vnd_rate' => 25000]);

        $this->actingAs($this->manager);
        $managerSettings = AppSetting::current();

        $this->assertSame($this->manager->id, $managerSettings->user_id);
        $this->assertEquals(AppSetting::DEFAULT_USD_VND_RATE, (float) $managerSettings->usd_vnd_rate);
    }
}
