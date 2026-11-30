<?php

namespace Tests\Feature;

use App\Enums\ContactType;
use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\EmailLog;
use App\Models\GmailAccount;
use App\Models\Store;
use App\Models\StoreContact;
use App\Models\User;
use App\Services\PaymentReminderService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class GmailPhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_guest_cannot_open_gmail_connection(): void
    {
        $this->get('/gmail-connection')->assertRedirect('/login');
    }

    public function test_gmail_smtp_account_can_be_saved(): void
    {
        $account = GmailAccount::query()->create([
            'email' => 'owner@gmail.com',
            'name' => 'Owner',
            'app_password' => GmailAccount::normalizeAppPassword('abcd efgh ijkl mnop'),
            'is_default' => true,
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $this->assertSame('abcdefghijklmnop', $account->fresh()->app_password);
        $this->assertTrue($account->fresh()->is_default);
    }

    public function test_draft_prefill_includes_all_linked_store_emails(): void
    {
        $store = Store::query()->firstOrFail();
        $store->update([
            'login_email' => 'login@brand.test',
            'payment_email' => 'payout@brand.test',
        ]);

        StoreContact::query()->updateOrCreate(
            ['store_id' => $store->id, 'email' => 'am@brand.test'],
            ['type' => ContactType::AffiliateManager, 'name' => 'Affiliate Manager'],
        );

        $draft = app(PaymentReminderService::class)->draft($store->fresh());

        $this->assertContains(mb_strtolower((string) $store->registration_email), $draft['to']);
        $this->assertContains('login@brand.test', $draft['to']);
        $this->assertContains('payout@brand.test', $draft['to']);
        $this->assertContains('am@brand.test', $draft['to']);
        $this->assertSame($draft['to'], array_values(array_unique($draft['to'])));
    }

    public function test_send_reminder_delivers_to_multiple_recipients(): void
    {
        Mail::fake();

        $store = Store::query()->firstOrFail();
        $this->connectGmail($store);
        $log = app(PaymentReminderService::class)->send(
            $store,
            'finance@brand.test, am@brand.test; payout@brand.test',
            'Nhắc thanh toán',
            'Nội dung thử',
        );

        $this->assertSame('finance@brand.test, am@brand.test, payout@brand.test', $log->to_email);
        $this->assertSame(EmailLogStatus::Sent, $log->status);
    }

    public function test_send_reminder_requires_gmail_connection(): void
    {
        $store = Store::query()->firstOrFail();

        try {
            app(PaymentReminderService::class)->send($store, 'brand@example.com', 'Nhắc thanh toán', 'Nội dung thử');
            $this->fail('Expected a missing Gmail connection exception.');
        } catch (RuntimeException $exception) {
            $this->assertSame(PaymentReminderService::MISSING_CONNECTION_MESSAGE, $exception->getMessage());
        }

        $this->assertSame(0, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_remind_action_notifies_when_gmail_is_not_connected(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $store = Store::query()->firstOrFail();

        $this->actingAs($user);

        Livewire::test(ListStores::class)
            ->callTableAction('remind', $store, data: [
                'to' => ['brand@example.com'],
                'subject' => 'Nhắc thanh toán',
                'body' => 'Nội dung thử',
                'when' => 'now',
            ])
            ->assertNotified('Chưa kết nối Gmail');

        $this->assertSame(0, EmailLog::query()->where('store_id', $store->id)->count());
    }

    public function test_send_reminder_uses_gmail_smtp_when_connected(): void
    {
        Mail::fake();

        $store = Store::query()->firstOrFail();
        $account = $this->connectGmail($store);

        $log = app(PaymentReminderService::class)->send(
            $store,
            ['brand@example.com', 'finance@brand.test'],
            'Nhắc',
            'Body',
        );

        $this->assertSame(EmailLogStatus::Sent, $log->status);
        $this->assertSame('brand@example.com, finance@brand.test', $log->to_email);
        $this->assertSame(EmailProvider::Gmail, $log->provider);
        $this->assertSame($account->id, $log->gmail_account_id);
        $this->assertSame('owner@gmail.com', $log->from_email);
        $this->assertNotNull($account->fresh()->last_used_at);
    }

    public function test_scheduled_email_is_sent_when_due(): void
    {
        Mail::fake();

        $store = Store::query()->firstOrFail();
        $this->connectGmail($store);
        $service = app(PaymentReminderService::class);

        $log = $service->send(
            $store,
            'brand@example.com',
            'Lịch nhắc',
            'Body',
            trigger: EmailTrigger::Schedule,
            scheduledFor: now()->addHour(),
        );

        $this->assertSame(EmailLogStatus::Scheduled, $log->status);

        $log->update(['scheduled_for' => now()->subMinute()]);

        $this->assertSame(1, $service->processDueScheduled());
        $this->assertSame(EmailLogStatus::Sent, $log->fresh()->status);
    }

    public function test_authenticated_user_can_open_gmail_page(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();

        $this->actingAs($user)->get('/gmail-connection')->assertOk();
    }

    private function connectGmail(Store $store): GmailAccount
    {
        return Tenancy::runAs($store->user_id, fn (): GmailAccount => GmailAccount::query()->create([
            'email' => 'owner@gmail.com',
            'name' => 'Owner',
            'app_password' => 'abcdefghijklmnop',
            'is_default' => true,
            'is_active' => true,
            'connected_at' => now(),
        ]));
    }
}
