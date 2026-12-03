<?php

namespace App\Filament\Concerns;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

trait InteractsWithPeriodFilter
{
    #[Url(as: 'period', except: 'this_month')]
    public string $selectedPeriod = 'this_month';

    public ?string $dateFrom = null;

    public ?string $dateUntil = null;

    public function mountInteractsWithPeriodFilter(): void
    {
        $this->dateFrom ??= now()->startOfMonth()->format('d/m/Y');
        $this->dateUntil ??= now()->endOfMonth()->format('d/m/Y');
    }

    public function updatedSelectedPeriod(): void
    {
        $this->refreshPeriodTable();
    }

    public function updatedDateFrom(?string $value): void
    {
        $this->normalizePeriod();
        $this->refreshPeriodTable();
    }

    public function updatedDateUntil(?string $value): void
    {
        $this->normalizePeriod();
        $this->refreshPeriodTable();
    }

    public function applyCustomPeriod(?string $from, ?string $until): void
    {
        $this->selectedPeriod = 'custom';
        $this->dateFrom = $from;
        $this->dateUntil = $until;
        $this->normalizePeriod();
        $this->refreshPeriodTable();
    }

    protected function applyPeriodFilter(Builder $query, string $dateColumn): Builder
    {
        if ($this->selectedPeriod === 'all') {
            return $query;
        }

        return $query
            ->whereDate($dateColumn, '>=', $this->periodFrom())
            ->whereDate($dateColumn, '<=', $this->periodUntil());
    }

    protected function applyAllocatedMonthFilter(Builder $query, string $monthColumn): Builder
    {
        if ($this->selectedPeriod === 'all') {
            return $query;
        }

        return $query
            ->whereDate($monthColumn, '>=', $this->periodFrom()->copy()->startOfMonth())
            ->whereDate($monthColumn, '<=', $this->periodUntil());
    }

    public function periodFrom(): Carbon
    {
        return match ($this->selectedPeriod) {
            'today' => now()->startOfDay(),
            'yesterday' => now()->subDay()->startOfDay(),
            'last_7_days' => now()->subDays(6)->startOfDay(),
            'last_14_days' => now()->subDays(13)->startOfDay(),
            'last_30_days' => now()->subDays(29)->startOfDay(),
            'last_month' => now()->startOfMonth()->subMonth(),
            'custom' => $this->parsePeriodDate($this->dateFrom, now()->startOfMonth())->startOfDay(),
            default => now()->startOfMonth(),
        };
    }

    public function periodUntil(): Carbon
    {
        return match ($this->selectedPeriod) {
            'today' => now()->endOfDay(),
            'yesterday' => now()->subDay()->endOfDay(),
            'last_7_days', 'last_14_days', 'last_30_days' => now()->endOfDay(),
            'last_month' => now()->startOfMonth()->subMonth()->endOfMonth(),
            'custom' => $this->parsePeriodDate($this->dateUntil, now()->endOfMonth())->endOfDay(),
            default => now()->endOfMonth(),
        };
    }

    private function refreshPeriodTable(): void
    {
        $this->bootedInteractsWithTable();
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    private function normalizePeriod(): void
    {
        $from = $this->periodFrom();
        $until = $this->periodUntil();

        if ($from->gt($until)) {
            [$from, $until] = [$until, $from];
        }

        $this->dateFrom = $from->format('d/m/Y');
        $this->dateUntil = $until->format('d/m/Y');
    }

    private function parsePeriodDate(?string $value, Carbon $fallback): Carbon
    {
        $value = trim((string) $value);

        if (! preg_match('/^\d{1,4}[-\/]\d{1,2}[-\/]\d{1,4}$/D', $value)) {
            return $fallback->copy();
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($parsed && $parsed->format($format) === $value) {
                return Carbon::instance($parsed);
            }
        }

        return $fallback->copy();
    }
}
