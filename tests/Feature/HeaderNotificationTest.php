<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\EmailLogStatus;
use App\Enums\EmployeeTaskStatus;
use App\Enums\EvaluationStatus;
use App\Enums\UserRole;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\EmailLog;
use App\Models\EmployeeTask;
use App\Models\GoogleAdsAccount;
use App\Models\NotificationRead;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Services\HeaderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@affmanager.test')->firstOrFail();
    }

    public function test_snapshot_requires_login(): void
    {
        $snapshot = app(HeaderNotificationService::class)->snapshot();

        $this->assertSame(0, $snapshot['total']);
        $this->assertSame(0, $snapshot['unread']);
        $this->assertSame([], $snapshot['groups']);
    }

    /**
     * Bao phủ cả 12 điều kiện: seed tạo sẵn một phần, test dựng thêm
     * (vượt Ads/ngày, hoa hồng quá hạn, store không đơn, link lỗi,
     * mất kết nối Ads, email lỗi, việc quá hạn, việc tới hạn).
     */
    public function test_build_covers_all_ten_alert_conditions(): void
    {
        $this->actingAs($this->admin());

        $store = Store::query()->firstOrFail();
        AdCost::query()->create([
            'store_id' => $store->getKey(),
            'period_date' => today()->toDateString(),
            'cost' => 1000,
            'currency' => 'USD',
        ]);

        // Hoa hồng chờ duyệt + quá hạn thanh toán → triggers commission_stale.
        $store->update(['next_payment_date' => now()->subDays(20)->toDateString()]);
        Commission::query()->create([
            'store_id' => $store->getKey(),
            'occurred_on' => now()->subDays(20)->toDateString(),
            'amount' => 100,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);

        // Store không phát sinh đơn + link lỗi.
        $store->forceFill([
            'last_order_at' => null,
            'account_locked' => true,
            'created_at' => now()->subDays(45),
        ])->save();

        // Việc quá hạn + việc tới hạn trong 3 ngày.
        EmployeeTask::query()->create([
            'assignee_user_id' => $this->admin()->getKey(),
            'title' => 'Việc quá hạn test',
            'status' => EmployeeTaskStatus::Doing,
            'due_at' => now()->subDay(),
        ]);
        EmployeeTask::query()->create([
            'assignee_user_id' => $this->admin()->getKey(),
            'title' => 'Việc tới hạn test',
            'status' => EmployeeTaskStatus::Todo,
            'due_at' => now()->addDays(2),
        ]);

        GoogleAdsAccount::query()->create([
            'name' => 'Lỗi đồng bộ',
            'customer_id' => '111-222-3333',
            'is_active' => true,
            'last_sync_error' => 'INVALID_TOKEN',
        ]);

        EmailLog::query()->create([
            'store_id' => $store->getKey(),
            'to_email' => 'aff@example.com',
            'subject' => 'Nhắc thanh toán',
            'body' => 'Nội dung thử',
            'status' => EmailLogStatus::Failed,
            'error_message' => 'SMTP timeout',
        ]);

        $snapshot = app(HeaderNotificationService::class)->build();
        $groups = collect($snapshot['groups']);
        $keys = $groups->pluck('key')->all();

        $expected = [
            'ads_over_budget' => ['condition' => 'Ads vượt 250.000đ/Store/ngày', 'message' => 'Cảnh báo vượt chi phí', 'severity' => 'danger'],
            'store_losing' => ['condition' => 'Store có dấu hiệu lỗ', 'message' => 'Yêu cầu kiểm tra Ads', 'severity' => 'danger'],
            'payment_due' => ['condition' => 'Store đến hạn thanh toán', 'message' => 'Nhắc kiểm tra tiền', 'severity' => 'warning'],
            'payment_overdue' => ['condition' => 'Store quá hạn thanh toán', 'message' => 'Nhắc gửi email', 'severity' => 'danger'],
            'commission_stale' => ['condition' => 'Store chưa cập nhật hoa hồng', 'message' => 'Nhắc nhân viên', 'severity' => 'warning'],
            'no_orders' => ['condition' => 'Store không phát sinh đơn', 'message' => 'Yêu cầu kiểm tra', 'severity' => 'warning'],
            'task_overdue' => ['condition' => 'Công việc quá hạn', 'message' => 'Yêu cầu xử lý ngay', 'severity' => 'danger'],
            'task_due_soon' => ['condition' => 'Công việc tới hạn 3 ngày', 'message' => 'Sắp xếp ưu tiên', 'severity' => 'warning'],
            'affiliate_link_issue' => ['condition' => 'Affiliate Link bị lỗi', 'message' => 'Kiểm tra đường dẫn', 'severity' => 'danger'],
            'google_ads_disconnected' => ['condition' => 'Google Ads mất kết nối', 'message' => 'Báo lỗi hệ thống', 'severity' => 'danger'],
            'email_failed' => ['condition' => 'Email gửi thất bại', 'message' => 'Yêu cầu xử lý', 'severity' => 'danger'],
            'store_top_performer' => ['condition' => 'Store chủ lực', 'message' => 'Tỷ lệ hoa hồng/Ads ≥ 3 lần', 'severity' => 'success'],
        ];

        $this->assertSame(array_keys($expected), $keys);

        foreach ($expected as $key => $meta) {
            $group = $groups->firstWhere('key', $key);
            $this->assertSame($meta['condition'], $group['condition']);
            $this->assertSame($meta['message'], $group['message']);
            $this->assertSame($meta['severity'], $group['severity']);
            $this->assertGreaterThan(0, $group['count']);
            $this->assertNotEmpty($group['items']);
            $this->assertArrayHasKey('time', $group['items'][0]);
        }

        $this->assertSame($groups->sum('count'), $snapshot['total']);
    }

    public function test_store_losing_comes_from_negative_profit(): void
    {
        $this->actingAs($this->admin());

        $losing = Store::query()->create([
            'name' => 'Store Lỗ Test',
            'next_payment_date' => now()->addYear()->toDateString(),
            'last_order_at' => now()->toDateString(),
        ]);
        AdCost::query()->create([
            'store_id' => $losing->getKey(),
            'period_date' => today()->toDateString(),
            'cost' => 500,
            'currency' => 'USD',
        ]);

        $groups = collect(app(HeaderNotificationService::class)->build()['groups']);
        $labels = collect($groups->firstWhere('key', 'store_losing')['items'] ?? [])->pluck('label')->all();

        $this->assertContains('Store Lỗ Test', $labels);
    }

    public function test_top_performer_comes_from_scale_up_evaluation(): void
    {
        $this->actingAs($this->admin());

        $labels = collect(app(HeaderNotificationService::class)->build()['groups'])
            ->firstWhere('key', 'store_top_performer')['items'] ?? [];

        $this->assertNotEmpty($labels);

        foreach (Store::query()->where('evaluation_status', EvaluationStatus::S)->pluck('name')->all() as $name) {
            $this->assertContains($name, collect($labels)->pluck('label')->all());
        }
    }

    public function test_affiliate_link_issue_reports_lock_reason(): void
    {
        $this->actingAs($this->admin());

        Store::query()->firstOrFail()->update(['account_locked' => true]);

        $group = collect(app(HeaderNotificationService::class)->build()['groups'])
            ->firstWhere('key', 'affiliate_link_issue');

        $this->assertNotNull($group);
        $this->assertSame('Tài khoản bị khóa', $group['items'][0]['detail']);
    }

    public function test_account_locked_and_link_changed_only_counts_unlocked_changes(): void
    {
        $this->actingAs($this->admin());

        $first = Store::query()->orderBy('id')->firstOrFail();
        $second = Store::query()->orderBy('id')->skip(1)->firstOrFail();
        $first->update(['account_locked' => true]);
        $second->update(['affiliate_link_changed' => true]);

        $group = collect(app(HeaderNotificationService::class)->build()['groups'])
            ->firstWhere('key', 'affiliate_link_issue');

        $this->assertGreaterThanOrEqual(2, $group['count']);
        $this->assertContains('Affiliate Link đã đổi', collect($group['items'])->pluck('detail')->all());
    }

    public function test_pending_commission_overdue_triggers_staff_reminder(): void
    {
        $this->actingAs($this->admin());

        $store = Store::query()->firstOrFail();
        $store->update(['next_payment_date' => now()->subDays(20)->toDateString()]);
        Commission::query()->create([
            'store_id' => $store->getKey(),
            'occurred_on' => now()->subDays(20)->toDateString(),
            'amount' => 100,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);

        $groups = collect(app(HeaderNotificationService::class)->build()['groups']);
        $labels = collect($groups->firstWhere('key', 'commission_stale')['items'] ?? [])->pluck('label')->all();

        $this->assertContains($store->name, $labels);
    }

    public function test_overdue_and_due_soon_task_groups(): void
    {
        $employee = User::factory()->create(['role' => UserRole::Manager->value, 'permissions' => ['hr']]);
        $this->actingAs($this->admin());

        EmployeeTask::query()->create([
            'assignee_user_id' => $employee->getKey(),
            'title' => 'Việc trễ của nhân viên',
            'status' => EmployeeTaskStatus::Todo,
            'due_at' => now()->subHours(5),
        ]);

        // Nhân viên chỉ thấy việc quá hạn của chính mình.
        $this->actingAs($employee);
        $groups = collect(app(HeaderNotificationService::class)->build()['groups']);
        $overdue = $groups->firstWhere('key', 'task_overdue');
        $this->assertNotNull($overdue);
        $this->assertSame(1, $overdue['count']);
        $this->assertStringContainsString('Việc trễ của nhân viên', (string) $overdue['items'][0]['detail']);
        $this->assertStringContainsString('Quá hạn', (string) $overdue['items'][0]['detail']);

        // Admin thấy toàn đội.
        $this->actingAs($this->admin());
        $groups = collect(app(HeaderNotificationService::class)->build()['groups']);
        $this->assertNotNull($groups->firstWhere('key', 'task_overdue'));
    }

    public function test_employee_only_sees_notifications_for_assigned_stores(): void
    {
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => ['stores', 'hr'],
        ]);

        $this->actingAs($this->admin());

        $assigned = Store::query()->create([
            'name' => 'Store Giao Nhan Vien',
            'next_payment_date' => now()->subDays(3)->toDateString(),
            'evaluation_status' => EvaluationStatus::S,
            'account_locked' => true,
        ]);
        $hidden = Store::query()->create([
            'name' => 'Store Khong Giao',
            'next_payment_date' => now()->subDays(4)->toDateString(),
            'evaluation_status' => EvaluationStatus::S,
            'account_locked' => true,
        ]);

        StoreAssignment::query()->create([
            'assignee_user_id' => $manager->id,
            'store_id' => $assigned->id,
            'is_active' => true,
        ]);

        AdCost::query()->create([
            'store_id' => $assigned->id,
            'period_date' => today()->toDateString(),
            'cost' => 1000,
            'currency' => 'USD',
        ]);
        AdCost::query()->create([
            'store_id' => $hidden->id,
            'period_date' => today()->toDateString(),
            'cost' => 1000,
            'currency' => 'USD',
        ]);

        EmailLog::query()->create([
            'store_id' => $hidden->id,
            'to_email' => 'hidden@example.com',
            'subject' => 'Email store không giao',
            'body' => 'Ẩn',
            'status' => EmailLogStatus::Failed,
            'error_message' => 'Hidden fail',
        ]);
        EmailLog::query()->create([
            'store_id' => $assigned->id,
            'to_email' => 'assigned@example.com',
            'subject' => 'Email store được giao',
            'body' => 'Hiện',
            'status' => EmailLogStatus::Failed,
            'error_message' => 'Assigned fail',
        ]);

        $this->actingAs($manager);
        $groups = collect(app(HeaderNotificationService::class)->build()['groups']);
        $labels = $groups->pluck('items')->flatten(1)->pluck('label')->unique()->values()->all();

        $this->assertContains('Store Giao Nhan Vien', $labels);
        $this->assertNotContains('Store Khong Giao', $labels);

        $emailFailed = $groups->firstWhere('key', 'email_failed');
        $this->assertNotNull($emailFailed);
        $this->assertSame(1, $emailFailed['count']);
        $this->assertSame('Store Giao Nhan Vien', $emailFailed['items'][0]['label']);

        $adsOverBudget = $groups->firstWhere('key', 'ads_over_budget');
        $this->assertNotNull($adsOverBudget);
        $this->assertSame(1, $adsOverBudget['count']);
        $this->assertSame(['Store Giao Nhan Vien'], collect($adsOverBudget['items'])->pluck('label')->all());

        $this->actingAs($this->admin());
        $adminLabels = collect(app(HeaderNotificationService::class)->build()['groups'])
            ->pluck('items')->flatten(1)->pluck('label')->unique()->all();
        $this->assertContains('Store Giao Nhan Vien', $adminLabels);
        $this->assertContains('Store Khong Giao', $adminLabels);
    }

    public function test_snapshot_is_cached_per_user_and_popup_renders(): void
    {
        $this->actingAs($this->admin());

        $first = app(HeaderNotificationService::class)->snapshot();
        $second = app(HeaderNotificationService::class)->snapshot();

        $this->assertSame($first, $second);
        $this->assertSame(collect($first['groups'])->sum('count'), $first['total']);
        $this->assertSame(collect($first['groups'])->sum('unread'), $first['unread']);

        $this->get('/')->assertOk()->assertSee('aff-notif__button', false);
    }

    public function test_notification_items_include_formatted_time(): void
    {
        $this->actingAs($this->admin());

        $store = Store::query()->firstOrFail();
        $store->update(['next_payment_date' => now()->subDays(2)->toDateString()]);

        EmailLog::query()->create([
            'store_id' => $store->getKey(),
            'to_email' => 'aff@example.com',
            'subject' => 'Nhắc thanh toán',
            'body' => 'Nội dung thử',
            'status' => EmailLogStatus::Failed,
            'error_message' => 'SMTP timeout',
        ]);

        $groups = collect(app(HeaderNotificationService::class)->build()['groups']);

        $overdue = $groups->firstWhere('key', 'payment_overdue');
        $this->assertNotNull($overdue);
        $this->assertMatchesRegularExpression(
            '/^\d{2}:\d{2} \d{2}\/\d{2}\/\d{4}$/',
            (string) $overdue['items'][0]['time']
        );

        $emailFailed = $groups->firstWhere('key', 'email_failed');
        $this->assertNotNull($emailFailed);
        $this->assertMatchesRegularExpression(
            '/^\d{2}:\d{2} \d{2}\/\d{2}\/\d{4}$/',
            (string) $emailFailed['items'][0]['time']
        );

        $this->get('/')->assertOk()->assertSee('aff-notif__item-time', false);
        $this->get('/')->assertOk()->assertSee('Đánh dấu đã đọc', false);
    }

    public function test_marking_a_notification_as_read_is_per_user(): void
    {
        $this->actingAs($this->admin());

        Store::query()->firstOrFail()->update(['account_locked' => true]);

        $snapshot = app(HeaderNotificationService::class)->snapshot();
        $item = collect($snapshot['groups'])->firstWhere('key', 'affiliate_link_issue')['items'][0];
        $this->assertFalse($item['read']);
        $this->assertGreaterThan(0, $snapshot['unread']);

        $this->from('/')
            ->post(route('notifications.read'), ['fingerprint' => $item['id']])
            ->assertRedirect('/');

        $after = app(HeaderNotificationService::class)->snapshot();
        $readItem = collect($after['groups'])->firstWhere('key', 'affiliate_link_issue')['items'][0];
        $this->assertTrue($readItem['read']);
        $this->assertSame($snapshot['unread'] - 1, $after['unread']);
        $this->assertSame(1, NotificationRead::withoutGlobalScopes()->count());

        $other = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($other);
        $otherItem = collect(app(HeaderNotificationService::class)->snapshot()['groups'])
            ->firstWhere('key', 'affiliate_link_issue')['items'][0];
        $this->assertFalse($otherItem['read']);
    }

    public function test_mark_all_notifications_as_read(): void
    {
        $this->actingAs($this->admin());

        Store::query()->firstOrFail()->update(['account_locked' => true]);

        $this->from('/')
            ->post(route('notifications.read-all'))
            ->assertRedirect('/');

        $snapshot = app(HeaderNotificationService::class)->snapshot();
        $this->assertSame(0, $snapshot['unread']);
        $this->assertGreaterThan(0, $snapshot['total']);

        foreach ($snapshot['groups'] as $group) {
            $this->assertSame(0, $group['unread']);

            foreach ($group['items'] as $item) {
                $this->assertTrue($item['read']);
            }
        }

        $this->get('/')->assertOk()
            ->assertSee('Đã đọc', false)
            ->assertDontSee('Đánh dấu tất cả đã đọc', false);
    }

    public function test_employee_cannot_mark_a_hidden_store_notification_as_read(): void
    {
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'permissions' => ['stores'],
        ]);

        $this->actingAs($this->admin());
        $assigned = Store::query()->create(['name' => 'Store Duoc Giao Read']);
        $hidden = Store::query()->create([
            'name' => 'Store An Read',
            'account_locked' => true,
        ]);
        StoreAssignment::query()->create([
            'assignee_user_id' => $manager->id,
            'store_id' => $assigned->id,
            'is_active' => true,
        ]);

        $hiddenFingerprint = HeaderNotificationService::fingerprint(
            'affiliate_link_issue',
            'store',
            (string) $hidden->getKey(),
            'locked',
        );

        $this->actingAs($manager)
            ->from('/')
            ->post(route('notifications.read'), ['fingerprint' => $hiddenFingerprint])
            ->assertRedirect('/');

        $this->assertSame(0, NotificationRead::withoutGlobalScopes()->count());
    }
}
