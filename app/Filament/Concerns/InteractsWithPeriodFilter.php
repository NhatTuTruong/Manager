<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Carbon;

trait InteractsWithPeriodFilter
{
    public ?string $dateFrom = null;

    public ?string $dateUntil = null;

    public function mountInteractsWithPeriodFilter(): void
    {
        $this->dateFrom ??= now()->startOfMonth()->format('d/m/Y');
        $this->dateUntil ??= now()->endOfMonth()->format('d/m/Y');
    }

    public function updatedDateFrom(?string $value): void
    {
        $this->normalizePeriod();
        $this->resetTable();
    }

    public function updatedDateUntil(?string $value): void
    {
        $this->normalizePeriod();
        $this->resetTable();
    }

    public function periodFrom(): Carbon
    {
        return $this->parsePeriodDate($this->dateFrom, now()->startOfMonth())->startOfDay();
    }

    public function periodUntil(): Carbon
    {
        return $this->parsePeriodDate($this->dateUntil, now()->endOfMonth())->endOfDay();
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

        if ($value === '') {
            return $fallback->copy();
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $parsed = Carbon::createFromFormat('!'.$format, $value);

            if ($parsed !== false) {
                return $parsed;
            }
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
