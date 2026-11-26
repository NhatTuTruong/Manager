<?php

namespace App\Filament\Concerns;

use DateTimeImmutable;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Carbon;

trait InteractsWithDashboardPeriod
{
    use InteractsWithPageFilters;

    /** @return array{Carbon, Carbon}|array{null, null} */
    protected function dashboardPeriod(): array
    {
        if (($this->pageFilters['period'] ?? null) === 'all') {
            return [null, null];
        }

        $today = now();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();
        $lastMonth = $monthStart->copy()->subMonth();

        [$from, $until] = match ($this->pageFilters['period'] ?? 'this_month') {
            'today' => [$today, $today],
            'last_month' => [$lastMonth, $lastMonth->copy()->endOfMonth()],
            'custom' => [
                $this->parseDashboardDate($this->pageFilters['from'] ?? null) ?? $monthStart,
                $this->parseDashboardDate($this->pageFilters['until'] ?? null) ?? $monthEnd,
            ],
            default => [$monthStart, $monthEnd],
        };

        if ($from->toDateString() > $until->toDateString()) {
            [$from, $until] = [$until, $from];
        }

        return [$from->copy()->startOfDay(), $until->copy()->endOfDay()];
    }

    private function parseDashboardDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? Carbon::instance($date) : null;
    }
}
