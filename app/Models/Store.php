<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Enums\EvaluationStatus;
use App\Enums\PaymentMethod;
use App\Enums\StoreStatus;
use App\Models\Concerns\BelongsToOwner;
use App\Models\Concerns\CascadesSoftDelete;
use App\Models\Scopes\OwnerScope;
use App\Services\AdCostArchiveService;
use App\Support\PaymentCommissionBalance;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Store extends Model
{
    use BelongsToOwner, CascadesSoftDelete, SoftDeletes;

    protected $fillable = [
        'name',
        'website',
        'coupon_website',
        'coupon_url',
        'affiliate_link',
        'login_url',
        'affiliate_network_id',
        'registration_email',
        'registered_at',
        'login_email',
        'login_username',
        'login_password',
        'commission_rate',
        'payment_term_days',
        'currency',
        'status',
        'evaluation_status',
        'payment_method',
        'payment_email',
        'next_payment_date',
        'last_payment_date',
        'first_order_at',
        'last_order_at',
        'has_running_ads',
        'ads_started_at',
        'auto_reminder_enabled',
        'reminder_day_1',
        'reminder_day_2',
        'reminder_day_3',
        'account_locked',
        'affiliate_link_changed',
        'does_not_pay',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'login_password' => 'encrypted',
            'commission_rate' => 'decimal:2',
            'status' => StoreStatus::class,
            'evaluation_status' => EvaluationStatus::class,
            'payment_method' => PaymentMethod::class,
            'next_payment_date' => 'date',
            'last_payment_date' => 'date',
            'registered_at' => 'date',
            'first_order_at' => 'date',
            'last_order_at' => 'date',
            'has_running_ads' => 'boolean',
            'ads_started_at' => 'date',
            'auto_reminder_enabled' => 'boolean',
            'account_locked' => 'boolean',
            'affiliate_link_changed' => 'boolean',
            'does_not_pay' => 'boolean',
        ];
    }

    public static function nameIsTaken(string $name, int|string|null $ignoreId = null): bool
    {
        $name = mb_strtolower(trim($name));

        if ($name === '') {
            return false;
        }

        return static::withoutGlobalScope(OwnerScope::class)
            ->whereRaw('lower(name) = ?', [$name])
            ->when($ignoreId !== null, fn (Builder $query): Builder => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    protected static function booted(): void
    {
        static::saving(function (Store $store): void {
            if ($store->name === null || ! static::nameIsTaken((string) $store->name, $store->exists ? $store->getKey() : null)) {
                return;
            }

            throw ValidationException::withMessages([
                'name' => 'Tên Store đã tồn tại.',
            ]);
        });

        static::deleting(function (Store $store): void {
            if ($store->isForceDeleting()) {
                return;
            }

            $hasClosedCosts = $store->adCosts()
                ->whereIn('period_month', app(AdCostArchiveService::class)->closedMonthsQuery($store->user_id))
                ->exists();

            if ($hasClosedCosts) {
                throw ValidationException::withMessages(['store' => 'Store có chi phí Ads đã chốt. Hãy mở lại tháng trước khi xóa Store.']);
            }
        });
    }

    public function network(): BelongsTo
    {
        return $this->belongsTo(AffiliateNetwork::class, 'affiliate_network_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(StoreContact::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function paymentPeriods(): HasManyThrough
    {
        return $this->hasManyThrough(PaymentPeriod::class, Payment::class);
    }

    public function remainingCommissionUsd(?int $exceptPaymentId = null): float
    {
        return PaymentCommissionBalance::remainingUsd((int) $this->getKey(), $exceptPaymentId);
    }

    public function adCosts(): HasMany
    {
        return $this->hasMany(AdCost::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(GoogleAdsCampaign::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', StoreStatus::Active);
    }

    public static function syncOrderDatesFromCommissions(int|string|null ...$storeIds): void
    {
        foreach (array_unique(array_filter($storeIds, fn (int|string|null $id): bool => $id !== null && (int) $id > 0)) as $storeId) {
            $store = static::query()->find((int) $storeId);

            if (! $store instanceof self) {
                continue;
            }

            $orders = Commission::query()
                ->where('store_id', $store->id)
                ->where('status', '!=', CommissionStatus::Rejected)
                ->whereNotNull('occurred_on');

            $store->forceFill([
                'first_order_at' => (clone $orders)->min('occurred_on'),
                'last_order_at' => (clone $orders)->max('occurred_on'),
            ]);

            if ($store->isDirty(['first_order_at', 'last_order_at'])) {
                $store->save();
            }
        }
    }

    public function daysWithoutOrder(): ?int
    {
        $from = $this->last_order_at ?? $this->created_at;

        return $from?->diffInDays(now());
    }

    public function expectedPaymentDate(?CarbonInterface $from = null): ?CarbonInterface
    {
        if ($this->next_payment_date) {
            return $this->next_payment_date;
        }

        if (! $this->payment_term_days) {
            return null;
        }

        $from ??= $this->last_order_at ?? $this->created_at;

        return $from?->copy()->addDays($this->payment_term_days);
    }
}
