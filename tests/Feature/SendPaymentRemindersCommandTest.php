<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Resources\StoreResource\Pages\CreateStore;
use App\Filament\Resources\StoreResource\Pages\EditStore;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\EmailLog;
use App\Models\GmailAccount;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use App\Services\PaymentReminderService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class SendPaymentRemindersCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_third_reminder_day_sends_regardless_of_payment_dates(): void
    {
        Mail::fake();

        Store::query()->update(['auto_reminder_enabled' => false]);
        AppSetting::query()->update([
            'auto_reminders_enabled' => true,
            'reminder_send_time' => now()->format('H:i:s'),
        ]);

        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $store = $this->dueReminderStore($owner);
        $this->connectGmail($store);

        $this->artisan('aff:send-reminders')->assertSuccessful();

        $this->assertSame(1, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_automatic_reminders_pause_when_outstanding_balance_is_settled(): void
    {
        Mail::fake();

        Store::query()->update(['auto_reminder_enabled' => false]);
        AppSetting::query()->update([
            'auto_reminders_enabled' => true,
            'reminder_send_time' => now()->format('H:i:s'),
        ]);

        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $store = $this->dueReminderStore($owner, fullyPaid: true);
        $this->connectGmail($store);

        $this->assertTrue(app(PaymentReminderService::class)->shouldPauseAutomaticReminders($store));

        $this->artisan('aff:send-reminders')->assertSuccessful();

        $this->assertSame(0, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_edit_store_shows_paused_automatic_mail_note(): void
    {
        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($owner);
        $store = $this->dueReminderStore($owner, fullyPaid: true);

        Livewire::test(EditStore::class, ['record' => $store->getRouteKey()])
            ->assertSee(PaymentReminderService::AUTOMATIC_REMINDERS_PAUSED_MESSAGE);
    }

    public function test_manual_remind_still_sends_when_automatic_mail_is_paused(): void
    {
        Mail::fake();

        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($owner);
        $store = $this->dueReminderStore($owner, fullyPaid: true);
        $this->connectGmail($store);

        Livewire::test(ListStores::class)
            ->callTableAction('remind', $store, data: [
                'to' => ['partner@brand.test'],
                'subject' => 'Nhắc thanh toán',
                'body' => 'Nội dung thử',
                'when' => 'now',
            ]);

        $this->assertSame(1, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_reminders_wait_until_the_configured_hour(): void
    {
        Mail::fake();

        Store::query()->update(['auto_reminder_enabled' => false]);
        AppSetting::query()->update([
            'auto_reminders_enabled' => true,
            'reminder_send_time' => now()->subHour()->format('H:i:s'),
        ]);

        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $store = $this->dueReminderStore($owner);
        $this->connectGmail($store);

        $this->artisan('aff:send-reminders')
            ->expectsOutput('Chưa đến giờ gửi nhắc thanh toán.')
            ->assertSuccessful();

        $this->assertSame(0, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_create_store_form_has_three_reminder_days(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        Livewire::test(CreateStore::class)
            ->assertFormFieldExists('reminder_day_1')
            ->assertFormFieldExists('reminder_day_2')
            ->assertFormFieldExists('reminder_day_3')
            ->assertFormSet(['auto_reminder_enabled' => true]);
    }

    public function test_automatic_reminder_skips_a_store_without_a_partner_email(): void
    {
        Mail::fake();

        Store::query()->update(['auto_reminder_enabled' => false]);
        AppSetting::query()->update([
            'auto_reminders_enabled' => true,
            'reminder_send_time' => now()->format('H:i:s'),
        ]);

        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $store = $this->dueReminderStore($owner);
        $store->update([
            'registration_email' => null,
            'login_email' => 'login@brand.test',
        ]);
        $this->connectGmail($store);

        $this->artisan('aff:send-reminders')->assertSuccessful();

        $this->assertSame(0, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_automatic_reminder_skips_a_store_without_a_reminder_day(): void
    {
        Mail::fake();

        Store::query()->update(['auto_reminder_enabled' => false]);
        AppSetting::query()->update([
            'auto_reminders_enabled' => true,
            'reminder_send_time' => now()->format('H:i:s'),
        ]);

        $owner = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $store = $this->dueReminderStore($owner);
        $store->update([
            'reminder_day_1' => null,
            'reminder_day_2' => null,
            'reminder_day_3' => null,
        ]);
        $this->connectGmail($store);

        $this->artisan('aff:send-reminders')->assertSuccessful();

        $this->assertSame(0, EmailLog::query()->where('store_id', $store->id)->count());
    }

    private function dueReminderStore(User $owner, bool $fullyPaid = false): Store
    {
        $today = now()->day;

        return Tenancy::runAs($owner, function () use ($today, $fullyPaid): Store {
            $store = Store::query()->create([
                'name' => 'Reminder Store '.$today.($fullyPaid ? ' Paid' : ' Open'),
                'registration_email' => 'partner@brand.test',
                'auto_reminder_enabled' => true,
                'reminder_day_1' => $today === 1 ? 2 : 1,
                'reminder_day_2' => $today === 15 ? 16 : 15,
                'reminder_day_3' => $today,
                'next_payment_date' => now()->addYear()->toDateString(),
                'last_payment_date' => now()->subDay()->toDateString(),
            ]);

            Commission::query()->create([
                'store_id' => $store->id,
                'occurred_on' => now()->toDateString(),
                'amount' => 80,
                'currency' => 'USD',
                'status' => CommissionStatus::Approved,
            ]);

            if ($fullyPaid) {
                Payment::query()->create([
                    'store_id' => $store->id,
                    'paid_on' => now()->toDateString(),
                    'amount' => 80,
                    'currency' => 'USD',
                ]);
            }

            return $store->fresh();
        });
    }

    private function connectGmail(Store $store): GmailAccount
    {
        return Tenancy::runAs(User::query()->findOrFail($store->user_id), fn (): GmailAccount => GmailAccount::query()->create([
            'email' => 'owner@gmail.com',
            'name' => 'Owner',
            'app_password' => 'abcdefghijklmnop',
            'is_default' => true,
            'is_active' => true,
            'connected_at' => now(),
        ]));
    }
}
