<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Models\Concerns\BelongsToOwner;
use App\Services\CurrencyConverter;
use App\Services\FinanceMonthService;
use App\Services\PaymentCommissionAllocator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;

class Commission extends Model
{
    use BelongsToOwner, SoftDeletes;

    protected $fillable = [
        'store_id',
        'payment_id',
        'occurred_on',
        'period_month',
        'amount',
        'currency',
        'amount_usd',
        'status',
        'order_reference',
        'order_count',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'payment_id' => 'integer',
            'amount' => 'decimal:2',
            'amount_usd' => 'decimal:2',
            'status' => CommissionStatus::class,
            'order_reference' => 'array',
            'order_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Commission $commission): void {
            $commission->guardClosedMonths();

            if ($commission->occurred_on && blank($commission->period_month)) {
                $commission->period_month = $commission->occurred_on->format('Y-m');
            }

            if ($commission->amount !== null) {
                $commission->amount_usd = app(CurrencyConverter::class)
                    ->toUsd((float) $commission->amount, $commission->currency ?? 'USD');
            }

            $codes = static::normalizeOrderReferences($commission->order_reference);
            $commission->order_reference = $codes === [] ? null : $codes;

            if ($commission->order_count === null || (int) $commission->order_count < 1) {
                $commission->order_count = 1;
            }
        });

        static::saved(function (Commission $commission): void {
            Store::syncOrderDatesFromCommissions(
                (int) $commission->store_id,
                $commission->getOriginal('store_id'),
            );

            app(PaymentCommissionAllocator::class)->reconcileAfterSave($commission);
        });

        static::deleted(function (Commission $commission): void {
            Store::syncOrderDatesFromCommissions((int) $commission->store_id);

            app(PaymentCommissionAllocator::class)->reconcileAfterDelete($commission);
        });

        static::deleting(function (Commission $commission): void {
            $commission->guardClosedMonths();
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isMonthClosed(): bool
    {
        $service = app(FinanceMonthService::class);

        foreach ($this->touchedMonths() as $month) {
            if ($service->isClosed($month)) {
                return true;
            }
        }

        return false;
    }

    private function guardClosedMonths(): void
    {
        $service = app(FinanceMonthService::class);

        foreach ($this->touchedMonths() as $month) {
            $service->assertOpen($month, 'occurred_on');
        }
    }

    /**
     * @return list<string>
     */
    private function touchedMonths(): array
    {
        $months = [];

        if ($this->occurred_on) {
            $months[] = $this->occurred_on->format('Y-m');
        }

        if (filled($this->period_month)) {
            $months[] = substr((string) $this->period_month, 0, 7);
        }

        $originalDate = $this->getOriginal('occurred_on');

        if ($originalDate) {
            $months[] = Carbon::parse($originalDate)->format('Y-m');
        }

        $originalMonth = $this->getOriginal('period_month');

        if (filled($originalMonth)) {
            $months[] = substr((string) $originalMonth, 0, 7);
        }

        return array_values(array_unique($months));
    }

    /**
     * @param  Builder<Commission>  $query
     * @return Builder<Commission>
     */
    public function scopeWithCumulative(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();
        $columns = $query->getQuery()->columns ?? [];

        foreach ($columns as $column) {
            if ($column instanceof Expression && str_contains($column->getValue($query->getQuery()->getGrammar()), 'as cumulative_usd')) {
                return $query;
            }
        }

        if ($columns === []) {
            $query->select("{$table}.*");
        }

        return $query->selectRaw(
            "(SELECT COALESCE(SUM(c2.amount_usd), 0)
                FROM {$table} AS c2
                WHERE c2.store_id = {$table}.store_id
                  AND (c2.user_id = {$table}.user_id OR (c2.user_id IS NULL AND {$table}.user_id IS NULL))
                  AND c2.status != ?
                  AND (
                    c2.occurred_on < {$table}.occurred_on
                    OR (c2.occurred_on = {$table}.occurred_on AND c2.id <= {$table}.id)
                  )
            ) as cumulative_usd",
            [CommissionStatus::Rejected->value],
        );
    }

    /**
     * @param  Builder<Commission>  $query
     * @return Builder<Commission>
     */
    public function scopeWhereOrderReference(Builder $query, string $code): Builder
    {
        $encoded = json_encode([$code]);

        return $query->where(function (Builder $inner) use ($code, $encoded): void {
            $inner->where('order_reference', $code)
                ->orWhere('order_reference', $encoded)
                ->orWhereJsonContains('order_reference', $code);
        });
    }

    /**
     * @return list<string>
     */
    public static function normalizeOrderReferences(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            $parts = $value;
        } else {
            $decoded = json_decode((string) $value, true);
            $parts = is_array($decoded)
                ? $decoded
                : (preg_split('/[\s,;|]+/u', (string) $value) ?: []);
        }

        $codes = [];

        foreach ($parts as $part) {
            $part = trim((string) $part);

            if ($part !== '' && ! in_array($part, $codes, true)) {
                $codes[] = $part;
            }
        }

        return $codes;
    }
}
