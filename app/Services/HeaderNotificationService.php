<?php

namespace App\Services;

use App\Enums\EmailLogStatus;
use App\Enums\EvaluationStatus;
use App\Filament\Pages\GoogleAdsConnection;
use App\Filament\Pages\NoOrders;
use App\Filament\Pages\PaymentCalendar;
use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\StoreEvaluation;
use App\Filament\Resources\AdCostResource;
use App\Filament\Resources\CommissionResource;
use App\Filament\Resources\EmailLogResource;
use App\Filament\Resources\EmployeeTaskResource;
use App\Filament\Resources\StoreResource;
use App\Models\AdCost;
use App\Models\AppSetting;
use App\Models\EmailLog;
use App\Models\EmployeeTask;
use App\Models\GoogleAdsAccount;
use App\Models\NotificationRead;
use App\Models\Scopes\OwnerScope;
use App\Models\Store;
use App\Models\User;
use App\Support\Tenancy;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the 10 operational alert groups shown in the header bell.
 *
 * @phpstan-type AlertItem array{id: string, label: string, detail: string, time: string|null, url: string|null, read?: bool}
 * @phpstan-type AlertGroup array{key: string, condition: string, message: string, severity: string, count: int, unread?: int, url: string|null, items: list<AlertItem>}
 */
class HeaderNotificationService
{
    public const DAILY_ADS_SPEND_VND = 250_000;

    public const CACHE_MINUTES = 5;

    public function __construct(private StoreMetricsService $metrics) {}

    public static function fingerprint(string ...$parts): string
    {
        return hash('sha256', implode('|', $parts));
    }

    /**
     * @return array{total: int, unread: int, groups: list<AlertGroup>}
     */
    public function snapshot(): array
    {
        $user = Auth::user() ?? Filament::auth()->user();

        if (! $user instanceof User) {
            return ['total' => 0, 'unread' => 0, 'groups' => []];
        }

        $assigned = Tenancy::assignedStoreIds((int) $user->getKey());
        $scope = $assigned === null ? 'all' : implode('-', $assigned);

        $payload = Cache::remember(
            "header_notifications:{$user->getKey()}:{$scope}",
            now()->addMinutes(self::CACHE_MINUTES),
            fn (): array => $this->build(),
        );

        return $this->withReadState($payload);
    }

    public function markAsRead(string $fingerprint): void
    {
        if (! in_array($fingerprint, $this->visibleFingerprints(), true)) {
            return;
        }

        NotificationRead::query()->firstOrCreate(
            ['fingerprint' => $fingerprint],
            ['read_at' => now()],
        );
    }

    public function markAllAsRead(): void
    {
        foreach ($this->visibleFingerprints() as $fingerprint) {
            NotificationRead::query()->firstOrCreate(
                ['fingerprint' => $fingerprint],
                ['read_at' => now()],
            );
        }
    }

    /**
     * @return array{total: int, groups: list<AlertGroup>}
     */
    public function build(): array
    {
        $groups = array_filter([
            $this->dailyAdsSpendGroup(),
            $this->mappedGroup('losing', 'store_losing', 'Store có dấu hiệu lỗ', 'Yêu cầu kiểm tra Ads', 'danger', $this->pageUrl(ProfitLoss::class)),
            $this->mappedGroup('upcoming_payment', 'payment_due', 'Store đến hạn thanh toán', 'Nhắc kiểm tra tiền', 'warning', $this->pageUrl(PaymentCalendar::class)),
            $this->mappedGroup('overdue_payment', 'payment_overdue', 'Store quá hạn thanh toán', 'Nhắc gửi email', 'danger', $this->pageUrl(PaymentCalendar::class)),
            $this->mappedGroup('pending_long', 'commission_stale', 'Store chưa cập nhật hoa hồng', 'Nhắc nhân viên', 'warning', $this->resourceUrl(CommissionResource::class)),
            $this->mappedGroup('no_orders', 'no_orders', 'Store không phát sinh đơn', 'Yêu cầu kiểm tra', 'warning', $this->pageUrl(NoOrders::class)),
            $this->overdueTasksGroup(),
            $this->dueSoonTasksGroup(),
            $this->affiliateLinkGroup(),
            $this->googleAdsGroup(),
            $this->failedEmailGroup(),
            $this->topPerformerGroup(),
        ]);

        $groups = array_values($groups);

        return [
            'total' => array_sum(array_column($groups, 'count')),
            'groups' => $groups,
        ];
    }

    /**
     * Reuses the dashboard alert scan for store-based conditions.
     *
     * @return AlertGroup|null
     */
    private function mappedGroup(string $alertType, string $key, string $condition, string $message, string $severity, ?string $url): ?array
    {
        $matches = collect($this->metrics->alerts())
            ->where('type', $alertType)
            ->filter(fn (array $alert): bool => $this->storeIsVisible($alert['store'] ?? null))
            ->values();

        if ($matches->isEmpty()) {
            return null;
        }

        return [
            'key' => $key,
            'condition' => $condition,
            'message' => $message,
            'severity' => $severity,
            'count' => $matches->count(),
            'url' => $url,
            'items' => $matches->take(5)->map(fn (array $alert): array => $this->item(
                self::fingerprint($key, 'store', (string) $alert['store']->getKey(), $this->alertFingerprintState($alert['type'], $alert['store'])),
                $alert['store']->name,
                $alert['title'],
                $this->alertTime($alert['type'], $alert['store']),
                $this->storeUrl($alert['store']),
            ))->all(),
        ];
    }

    private function alertTime(string $type, Store $store): ?string
    {
        $date = match ($type) {
            'upcoming_payment', 'overdue_payment' => $store->next_payment_date,
            'no_orders' => $store->last_order_at,
            'pending_long' => $store->commissions()->latest('occurred_on')->value('occurred_on'),
            default => $store->updated_at,
        };

        return $this->formatTime($date);
    }

    /**
     * Ads vượt 250.000đ/Store/ngày → Cảnh báo vượt chi phí.
     *
     * @return AlertGroup|null
     */
    private function dailyAdsSpendGroup(): ?array
    {
        $settings = AppSetting::current();
        $thresholdUsd = self::DAILY_ADS_SPEND_VND / max((float) $settings->usd_vnd_rate, 1);

        $spend = $this->constrainToAssignedStores(
            AdCost::query()
                ->withoutGlobalScope(OwnerScope::class)
                ->withoutDuplicateConnections()
                ->whereDate('period_date', today()),
        )
            ->selectRaw('store_id, SUM(cost_usd) as total')
            ->groupBy('store_id')
            ->get()
            ->filter(fn (AdCost $row): bool => (float) $row->total > $thresholdUsd)
            ->pluck('total', 'store_id');

        if ($spend->isEmpty()) {
            return null;
        }

        $stores = $this->visibleStores()->whereKey($spend->keys())->orderBy('name')->limit(5)->get();

        return [
            'key' => 'ads_over_budget',
            'condition' => 'Ads vượt 250.000đ/Store/ngày',
            'message' => 'Cảnh báo vượt chi phí',
            'severity' => 'danger',
            'count' => $spend->count(),
            'url' => $this->resourceUrl(AdCostResource::class),
            'items' => $stores->map(fn (Store $store): array => $this->item(
                self::fingerprint('ads_over_budget', 'store', (string) $store->getKey(), today()->toDateString()),
                $store->name,
                'Hôm nay: '.number_format((float) $spend[$store->getKey()], 2).' $',
                $this->formatTime(now()),
                $this->storeUrl($store),
            ))->all(),
        ];
    }

    /**
     * Affiliate Link bị lỗi → Kiểm tra đường dẫn.
     *
     * @return AlertGroup|null
     */
    private function affiliateLinkGroup(): ?array
    {
        $stores = $this->visibleStores()
            ->where(function ($query): void {
                $query->where('account_locked', true)->orWhere('affiliate_link_changed', true);
            })
            ->orderBy('name')
            ->get();

        if ($stores->isEmpty()) {
            return null;
        }

        return [
            'key' => 'affiliate_link_issue',
            'condition' => 'Affiliate Link bị lỗi',
            'message' => 'Kiểm tra đường dẫn',
            'severity' => 'danger',
            'count' => $stores->count(),
            'url' => $this->resourceUrl(StoreResource::class),
            'items' => $stores->take(5)->map(fn (Store $store): array => $this->item(
                self::fingerprint('affiliate_link_issue', 'store', (string) $store->getKey(), $store->account_locked ? 'locked' : 'link_changed'),
                $store->name,
                $store->account_locked ? 'Tài khoản bị khóa' : 'Affiliate Link đã đổi',
                $this->formatTime($store->updated_at),
                $this->storeUrl($store),
            ))->all(),
        ];
    }

    /**
     * Công việc quá hạn → Yêu cầu xử lý ngay (nhân viên chỉ thấy việc của mình
     * nhờ AssigneeScope; admin thấy toàn đội).
     *
     * @return AlertGroup|null
     */
    private function overdueTasksGroup(): ?array
    {
        $count = EmployeeTask::query()->overdue()->count();

        if ($count === 0) {
            return null;
        }

        $items = EmployeeTask::query()->overdue()->with('assignee')->oldest('due_at')->limit(5)->get();

        return [
            'key' => 'task_overdue',
            'condition' => 'Công việc quá hạn',
            'message' => 'Yêu cầu xử lý ngay',
            'severity' => 'danger',
            'count' => $count,
            'url' => $this->resourceUrl(EmployeeTaskResource::class),
            'items' => $items->map(fn (EmployeeTask $task): array => $this->item(
                self::fingerprint('task_overdue', 'task', (string) $task->getKey(), (string) $task->due_at),
                $task->assignee?->name ?? '—',
                $task->title.' — '.$task->overdueLabel(),
                $this->formatTime($task->due_at),
                null,
            ))->all(),
        ];
    }

    /**
     * Công việc tới hạn trong 3 ngày tới → Sắp xếp ưu tiên.
     *
     * @return AlertGroup|null
     */
    private function dueSoonTasksGroup(): ?array
    {
        $count = EmployeeTask::query()->dueSoon()->whereNotIn('id', EmployeeTask::query()->overdue()->select('id'))->count();

        if ($count === 0) {
            return null;
        }

        $items = EmployeeTask::query()->dueSoon()
            ->whereNotIn('id', EmployeeTask::query()->overdue()->select('id'))
            ->with('assignee')->oldest('due_at')->limit(5)->get();

        return [
            'key' => 'task_due_soon',
            'condition' => 'Công việc tới hạn 3 ngày',
            'message' => 'Sắp xếp ưu tiên',
            'severity' => 'warning',
            'count' => $count,
            'url' => $this->resourceUrl(EmployeeTaskResource::class),
            'items' => $items->map(fn (EmployeeTask $task): array => $this->item(
                self::fingerprint('task_due_soon', 'task', (string) $task->getKey(), (string) $task->due_at),
                $task->assignee?->name ?? '—',
                $task->title,
                $this->formatTime($task->due_at),
                null,
            ))->all(),
        ];
    }

    /**
     * Google Ads mất kết nối → Báo lỗi hệ thống.
     *
     * @return AlertGroup|null
     */
    private function googleAdsGroup(): ?array
    {
        $accounts = GoogleAdsAccount::query()
            ->whereNotNull('last_sync_error')
            ->when(
                Tenancy::assignedStoreIds() !== null,
                function ($query): void {
                    $ids = Tenancy::assignedStoreIds() ?: [-1];
                    $query->whereHas('campaigns', fn ($campaigns) => $campaigns->whereIn('store_id', $ids));
                },
            )
            ->orderBy('name')
            ->get();

        if ($accounts->isEmpty()) {
            return null;
        }

        return [
            'key' => 'google_ads_disconnected',
            'condition' => 'Google Ads mất kết nối',
            'message' => 'Báo lỗi hệ thống',
            'severity' => 'danger',
            'count' => $accounts->count(),
            'url' => $this->pageUrl(GoogleAdsConnection::class),
            'items' => $accounts->take(5)->map(fn (GoogleAdsAccount $account): array => $this->item(
                self::fingerprint('google_ads_disconnected', 'account', (string) $account->getKey(), (string) $account->last_sync_error),
                $account->name,
                (string) $account->last_sync_error,
                $this->formatTime($account->last_synced_at ?? $account->updated_at),
                null,
            ))->all(),
        ];
    }

    /**
     * Email gửi thất bại → Yêu cầu xử lý.
     *
     * @return AlertGroup|null
     */
    private function failedEmailGroup(): ?array
    {
        $query = $this->constrainToAssignedStores(
            EmailLog::query()
                ->withoutGlobalScope(OwnerScope::class)
                ->where('status', EmailLogStatus::Failed)
                ->where('created_at', '>=', now()->subDays(7)),
        );

        $count = (clone $query)->count();

        if ($count === 0) {
            return null;
        }

        $items = (clone $query)->with('store')->latest()->limit(5)->get();

        return [
            'key' => 'email_failed',
            'condition' => 'Email gửi thất bại',
            'message' => 'Yêu cầu xử lý',
            'severity' => 'danger',
            'count' => $count,
            'url' => EmailLogResource::canViewAny()
                ? EmailLogResource::getUrl('index', ['filters' => ['status' => ['value' => EmailLogStatus::Failed->value]]])
                : null,
            'items' => $items->map(fn (EmailLog $log): array => $this->item(
                self::fingerprint('email_failed', 'email', (string) $log->getKey()),
                $log->store?->name ?? $log->to_email,
                (string) ($log->error_message ?? $log->subject),
                $this->formatTime($log->created_at),
                null,
            ))->all(),
        ];
    }

    /**
     * Store chủ lực (hoa hồng/Ads ≥ 3 lần).
     *
     * @return AlertGroup|null
     */
    private function topPerformerGroup(): ?array
    {
        $stores = $this->visibleStores()
            ->where('evaluation_status', EvaluationStatus::S)
            ->orderBy('name')
            ->get();

        if ($stores->isEmpty()) {
            return null;
        }

        return [
            'key' => 'store_top_performer',
            'condition' => 'Store chủ lực',
            'message' => 'Tỷ lệ hoa hồng/Ads ≥ 3 lần',
            'severity' => 'success',
            'count' => $stores->count(),
            'url' => $this->pageUrl(StoreEvaluation::class),
            'items' => $stores->take(5)->map(fn (Store $store): array => $this->item(
                self::fingerprint('store_top_performer', 'store', (string) $store->getKey(), EvaluationStatus::S->value),
                $store->name,
                EvaluationStatus::S->getLabel(),
                $this->formatTime($store->updated_at),
                $this->storeUrl($store),
            ))->all(),
        ];
    }

    /**
     * @param  array{total: int, groups: list<AlertGroup>}  $payload
     * @return array{total: int, unread: int, groups: list<AlertGroup>}
     */
    private function withReadState(array $payload): array
    {
        $read = array_flip(NotificationRead::query()->pluck('fingerprint')->all());
        $unread = 0;
        $groups = [];

        foreach ($payload['groups'] as $group) {
            $groupUnread = 0;
            $items = [];

            foreach ($group['items'] as $item) {
                $isRead = isset($read[$item['id'] ?? '']);
                $item['read'] = $isRead;

                if (! $isRead) {
                    $groupUnread++;
                    $unread++;
                }

                $items[] = $item;
            }

            $group['items'] = $items;
            $group['unread'] = $groupUnread;
            $groups[] = $group;
        }

        return [
            'total' => $payload['total'],
            'unread' => $unread,
            'groups' => $groups,
        ];
    }

    /**
     * @return list<string>
     */
    private function visibleFingerprints(): array
    {
        return collect($this->build()['groups'])
            ->pluck('items')
            ->flatten(1)
            ->pluck('id')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return AlertItem
     */
    private function item(string $id, string $label, string $detail, ?string $time, ?string $url): array
    {
        return [
            'id' => $id,
            'label' => $label,
            'detail' => $detail,
            'time' => $time,
            'url' => $url,
        ];
    }

    private function alertFingerprintState(string $type, Store $store): string
    {
        return match ($type) {
            'upcoming_payment', 'overdue_payment' => (string) ($store->next_payment_date?->toDateString() ?? ''),
            'no_orders' => (string) ($store->last_order_at?->toDateString() ?? 'none'),
            'pending_long' => (string) ($store->commissions()->latest('occurred_on')->value('occurred_on') ?? ''),
            default => $type,
        };
    }

    private function constrainToAssignedStores(Builder $query, string $column = 'store_id'): Builder
    {
        $ids = Tenancy::assignedStoreIds();

        if ($ids === null) {
            return $query;
        }

        return $query->whereIn($column, $ids === [] ? [-1] : $ids);
    }

    /**
     * @return Builder<Store>
     */
    private function visibleStores(): Builder
    {
        return $this->constrainToAssignedStores(Store::query(), (new Store)->getKeyName());
    }

    private function storeIsVisible(mixed $store): bool
    {
        if (! $store instanceof Store) {
            return false;
        }

        $ids = Tenancy::assignedStoreIds();

        return $ids === null || in_array((int) $store->getKey(), $ids, true);
    }

    private function formatTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('H:i d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function storeUrl(Store $store): ?string
    {
        return StoreResource::canViewAny()
            ? StoreResource::getUrl('edit', ['record' => $store])
            : null;
    }

    private function resourceUrl(string $resource): ?string
    {
        return $resource::canViewAny() ? $resource::getUrl('index') : null;
    }

    private function pageUrl(string $page): ?string
    {
        return $page::canAccess() ? $page::getUrl() : null;
    }
}
