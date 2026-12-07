<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Services\StoreEvaluator;
use App\Services\StoreMetricsService;
use App\Support\Money;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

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

    public function getHeading(): string|Htmlable
    {
        return $this->getRecord()->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $metrics = app(StoreMetricsService::class)->forStore($this->getRecord());
        $evaluation = app(StoreEvaluator::class)->refresh($this->getRecord());
        $profit = (float) $metrics['recognized_profit'];
        $unpaid = (float) $metrics['unpaid_usd'];
        $ratio = $metrics['commission_ads_ratio'];

        $ratioLabel = match (true) {
            $ratio === null => 'Chưa đủ dữ liệu',
            is_infinite((float) $ratio) => '≥ 3 lần',
            default => rtrim(rtrim(number_format((float) $ratio, 2, ',', '.'), '0'), ',').' lần',
        };

        return new HtmlString(view('filament.stores.edit-metrics', [
            'evaluation' => $evaluation,
            'metrics' => [
                ['label' => 'Hoa hồng / Ads', 'value' => $ratioLabel],
                ['label' => 'Hoa hồng', 'value' => Money::usd($metrics['commissions_usd'])],
                ['label' => 'Đã nhận', 'value' => Money::usd($metrics['payments_usd'])],
                [
                    'label' => 'Còn lại',
                    'value' => Money::usd($unpaid),
                    'tone' => $unpaid > 0 ? 'warn' : null,
                ],
                ['label' => 'Chi phí Ads', 'value' => Money::usd($metrics['ads_usd'])],
                [
                    'label' => 'LN tạm tính',
                    'value' => Money::usd($profit),
                    'tone' => $profit > 0 ? 'up' : ($profit < 0 ? 'down' : null),
                ],
            ],
        ])->render());
    }
}
