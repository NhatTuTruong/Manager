<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Services\StoreEvaluator;
use App\Services\StoreMetricsService;
use App\Support\Money;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStore extends EditRecord
{
    protected static string $resource = StoreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StoreResource::remindAction()->visible(fn (): bool => StoreResource::canEdit($this->getRecord())),
            DeleteAction::make()->visible(fn (): bool => StoreResource::canDelete($this->getRecord())),
        ];
    }

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return $this->getRecord()->name;
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        $metrics = app(StoreMetricsService::class)->forStore($this->getRecord());
        $evaluation = app(StoreEvaluator::class)->refresh($this->getRecord());

        return $evaluation->icon().' '.$evaluation->getLabel()
            .' · Hoa hồng '.Money::usd($metrics['commissions_usd'])
            .' · Đã nhận '.Money::usd($metrics['payments_usd'])
            .' · Còn lại '.Money::usd($metrics['unpaid_usd'])
            .' · Chi phí Ads '.Money::usd($metrics['ads_usd'])
            .' · LN tạm tính '.Money::usd($metrics['estimated_profit']);
    }
}
