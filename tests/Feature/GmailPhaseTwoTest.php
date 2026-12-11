<?php

namespace Tests\Feature;

use App\Enums\ContactType;
use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Enums\EmploymentStatus;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Filament\Resources\EmailTemplateResource;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\GmailAccount;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\StoreContact;
use App\Models\User;
use App\Services\GmailMailer;
use App\Services\PaymentReminderService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Mockery\MockInterface;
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

    public function test_template_replacements_include_login_account(): void
    {
        $store = Store::query()->firstOrFail();
        $store->update([
            'login_email' => 'login@brand.test',
            'login_username' => 'brand_aff',
        ]);

        $replacements = app(PaymentReminderService::class)->replacements($store->fresh());

        $this->assertSame('login@brand.test', $replacements['{{email_account}}']);
        $this->assertSame('brand_aff', $replacements['{{name_account}}']);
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

    public function test_send_uses_another_mailbox_when_default_fails(): void
    {
        $store = Store::query()->firstOrFail();
        $user = User::query()->findOrFail($store->user_id);
        $default = $this->connectGmailFor($user, 'default-box@gmail.com');
        $this->connectGmailFor($user, 'backup-box@gmail.com');
        Tenancy::runAs($user, fn () => $default->fresh()->markAsDefault());

        $this->mock(GmailMailer::class, function (MockInterface $mailer): void {
            $mailer->shouldReceive('send')
                ->once()
                ->withArgs(fn (GmailAccount $account): bool => $account->email === 'default-box@gmail.com')
                ->andThrow(new RuntimeException('SMTP rejected'));
            $mailer->shouldReceive('send')
                ->once()
                ->withArgs(fn (GmailAccount $account): bool => $account->email === 'backup-box@gmail.com')
                ->andReturn('msg-backup');
        });

        $log = app(PaymentReminderService::class)->send(
            $store,
            'partner@brand.test',
            'Nhắc',
            'Body',
        );

        $this->assertSame(EmailLogStatus::Sent, $log->status);
        $this->assertSame('backup-box@gmail.com', $log->from_email);
    }

    public function test_remind_popup_prefills_default_template_and_updates_content_on_change(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $this->actingAs($user);

        $store = Store::query()->firstOrFail();
        $reminders = app(PaymentReminderService::class);
        $default = EmailTemplate::query()->where('is_default', true)->firstOrFail();
        $other = EmailTemplate::query()->create([
            'name' => 'Theo dõi test',
            'type' => 'follow_up',
            'is_default' => false,
            'subject' => 'Follow {{store_name}}',
            'body' => 'Please follow up {{store_name}}',
        ]);
        $defaultDraft = $reminders->draft($store, $default);
        $otherDraft = $reminders->draft($store, $other);

        Livewire::test(ListStores::class)
            ->mountTableAction('remind', $store)
            ->assertTableActionDataSet([
                'email_template_id' => $default->id,
                'subject' => $defaultDraft['subject'],
                'body' => $defaultDraft['body'],
            ])
            ->fillForm(['email_template_id' => $other->id])
            ->assertTableActionDataSet([
                'email_template_id' => $other->id,
                'subject' => $otherDraft['subject'],
                'body' => $otherDraft['body'],
            ]);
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

    public function test_automatic_mailbox_uses_store_creator_when_they_can_still_send(): void
    {
        Mail::fake();

        [$admin, $manager, $store] = $this->managerOwnedStore();
        $this->connectGmailFor($admin, 'admin-box@gmail.com');
        $this->connectGmailFor($manager, 'creator-box@gmail.com');

        $service = app(PaymentReminderService::class);

        $this->assertSame($manager->id, $service->automaticMailboxUser($store)?->id);

        $log = $service->send(
            $store,
            'partner@brand.test',
            'Nhắc',
            'Body',
            trigger: EmailTrigger::Schedule,
            mailboxUserId: $service->automaticMailboxUser($store)?->getKey(),
        );

        $this->assertSame('creator-box@gmail.com', $log->from_email);
    }

    public function test_automatic_mailbox_falls_back_to_admin_when_creator_loses_store_access(): void
    {
        Mail::fake();

        [$admin, $manager, $store] = $this->managerOwnedStore();
        $this->connectGmailFor($admin, 'admin-box@gmail.com');
        $this->connectGmailFor($manager, 'creator-box@gmail.com');

        StoreAssignment::query()
            ->where('store_id', $store->id)
            ->where('assignee_user_id', $manager->id)
            ->update(['is_active' => false]);

        $service = app(PaymentReminderService::class);

        $this->assertSame($admin->id, $service->automaticMailboxUser($store->fresh())?->id);

        $log = $service->send(
            $store,
            'partner@brand.test',
            'Nhắc',
            'Body',
            trigger: EmailTrigger::Schedule,
            mailboxUserId: $service->automaticMailboxUser($store)?->getKey(),
        );

        $this->assertSame('admin-box@gmail.com', $log->from_email);
    }

    public function test_automatic_mailbox_falls_back_to_admin_when_creator_loses_mail_permission(): void
    {
        [$admin, $manager, $store] = $this->managerOwnedStore();
        $this->connectGmailFor($admin, 'admin-box@gmail.com');
        $this->connectGmailFor($manager, 'creator-box@gmail.com');
        $manager->update(['permissions' => []]);

        $this->assertSame($admin->id, app(PaymentReminderService::class)->automaticMailboxUser($store->fresh())?->id);
    }

    public function test_automatic_mailbox_falls_back_to_admin_when_creator_account_is_deleted(): void
    {
        [$admin, $manager, $store] = $this->managerOwnedStore();
        $this->connectGmailFor($admin, 'admin-box@gmail.com');
        $manager->delete();

        $this->assertSame($admin->id, app(PaymentReminderService::class)->automaticMailboxUser($store->fresh())?->id);
    }

    public function test_authenticated_user_can_open_gmail_page(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();

        $this->actingAs($user)->get('/gmail-connection')->assertOk();
    }

    /**
     * @return array{0: User, 1: User, 2: Store}
     */
    private function managerOwnedStore(): array
    {
        $admin = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => [UserPermission::GmailConnection->value],
            'employment_status' => EmploymentStatus::Working,
        ]);
        $store = Tenancy::runAs($manager, function () use ($manager): Store {
            $store = Store::query()->create([
                'name' => 'Auto Mail Store '.$manager->id,
                'registration_email' => 'partner@brand.test',
            ]);
            StoreAssignment::assignToCurrentUser($store);

            return $store;
        });

        return [$admin, $manager, $store->fresh()];
    }

    public function test_email_template_form_explains_variables_in_vietnamese(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $this->get(EmailTemplateResource::getUrl('create'))
            ->assertOk()
            ->assertSee('Ý nghĩa các biến')
            ->assertSee('{{store_name}}', false)
            ->assertSee('Tên Store.')
            ->assertSee('{{unpaid_amount}}', false)
            ->assertSee('Số tiền còn chưa nhận')
            ->assertSee('{{total_commission}}', false)
            ->assertSee('Tổng hoa hồng của Store')
            ->assertSee('{{paid_amount}}', false)
            ->assertSee('Tổng số tiền đã nhận')
            ->assertSee('{{next_payment_date}}', false)
            ->assertSee('Ngày thanh toán dự kiến')
            ->assertSee('{{payment_term_days}}', false)
            ->assertSee('Số ngày Net')
            ->assertSee('{{email_account}}', false)
            ->assertSee('Email đăng nhập của Store')
            ->assertSee('{{name_account}}', false)
            ->assertSee('Tài khoản đăng nhập của Store');
    }

    private function connectGmail(Store $store): GmailAccount
    {
        return $this->connectGmailFor(User::query()->findOrFail($store->user_id), 'owner@gmail.com');
    }

    private function connectGmailFor(User $user, string $email): GmailAccount
    {
        return Tenancy::runAs($user, fn (): GmailAccount => GmailAccount::query()->create([
            'email' => $email,
            'name' => $user->name,
            'app_password' => 'abcdefghijklmnop',
            'is_default' => true,
            'is_active' => true,
            'connected_at' => now(),
        ]));
    }
}
