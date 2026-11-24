<?php

namespace Tests\Feature;

use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Models\GmailAccount;
use App\Models\Store;
use App\Models\User;
use App\Services\PaymentReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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

    public function test_send_reminder_uses_mail_when_gmail_is_not_connected(): void
    {
        Mail::fake();

        $store = Store::query()->firstOrFail();
        $log = app(PaymentReminderService::class)->send($store, 'brand@example.com', 'Nhắc thanh toán', 'Nội dung thử');

        $this->assertSame(EmailLogStatus::Sent, $log->status);
        $this->assertSame(EmailProvider::Mail, $log->provider);
        $this->assertSame(EmailTrigger::Manual, $log->trigger);
    }

    public function test_send_reminder_uses_gmail_smtp_when_connected(): void
    {
        Mail::fake();

        $account = GmailAccount::query()->create([
            'email' => 'owner@gmail.com',
            'name' => 'Owner',
            'app_password' => 'abcdefghijklmnop',
            'is_default' => true,
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $store = Store::query()->firstOrFail();
        $log = app(PaymentReminderService::class)->send($store, 'brand@example.com', 'Nhắc', 'Body');

        $this->assertSame(EmailLogStatus::Sent, $log->status);
        $this->assertSame(EmailProvider::Gmail, $log->provider);
        $this->assertSame($account->id, $log->gmail_account_id);
        $this->assertSame('owner@gmail.com', $log->from_email);
        $this->assertNotNull($account->fresh()->last_used_at);
    }

    public function test_scheduled_email_is_sent_when_due(): void
    {
        Mail::fake();

        $store = Store::query()->firstOrFail();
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
}
