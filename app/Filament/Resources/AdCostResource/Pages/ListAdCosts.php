<?php

namespace App\Filament\Resources\AdCostResource\Pages;

use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\AdCostResource;
use App\Services\AdCostArchiveService;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListAdCosts extends ListRecords
{
    use InteractsWithPeriodFilter;

    protected static string $resource = AdCostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('closeMonth')
                ->label('Chốt tháng')
                ->modalDescription('Lưu bản chốt của tất cả chi phí Ads trong tháng, không phụ thuộc bộ lọc đang dùng. Tháng đã chốt không nhận cập nhật chi phí cho đến khi mở lại.')
                ->schema([$this->monthInput()])
                ->action(function (array $data, AdCostArchiveService $archive): void {
                    try {
                        $count = $archive->close($data['month']);
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();

                        return;
                    }

                    Notification::make()->title("Đã chốt {$count} dòng chi phí")->success()->send();
                }),
            Action::make('reopenMonth')
                ->label('Mở lại tháng')
                ->modalDescription('Cho phép sửa và đồng bộ lại tháng đã chọn. Các bản chốt cũ vẫn được giữ.')
                ->schema([$this->monthInput()])
                ->action(function (array $data, AdCostArchiveService $archive): void {
                    try {
                        $archive->reopen($data['month']);
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();

                        return;
                    }

                    Notification::make()->title('Đã mở lại tháng')->success()->send();
                }),
            Action::make('downloadArchive')
                ->label('Tải bản lưu')
                ->modalDescription('Tải lịch sử đồng bộ và mọi phiên bản chốt của tháng dưới dạng JSONL.')
                ->schema([$this->monthInput()])
                ->action(function (array $data, AdCostArchiveService $archive): ?StreamedResponse {
                    try {
                        return $archive->download($data['month']);
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();

                        return null;
                    }
                }),
            ImportGoogleAdsCsvAction::make(),
            CreateAction::make(),
        ];
    }

    private function monthInput(): TextInput
    {
        return TextInput::make('month')
            ->label('Tháng')
            ->type('month')
            ->default(now()->startOfMonth()->subMonth()->format('Y-m'))
            ->rule('date_format:Y-m')
            ->required();
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->applyPeriodFilter($query, 'period_date'));
    }
}
