<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksDataManagement;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\DataImportResource\Pages\ListDataImports;
use App\Models\DataImport;
use App\Services\DataImportService;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DataImportResource extends Resource
{
    use ChecksDataManagement;
    use ChecksSidebarPermission;

    protected static ?string $permissionKey = 'data_imports';

    protected static ?string $model = DataImport::class;

    protected static ?string $navigationLabel = 'Nhập dữ liệu';

    protected static ?string $pluralModelLabel = 'Nhập dữ liệu';

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::System;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Thời điểm nhập')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('type')->label('Loại dữ liệu')->formatStateUsing(fn (string $state): string => DataImport::TYPES[$state] ?? $state),
                TextColumn::make('filename')->label('Tên tệp')->searchable(),
                TextColumn::make('user.name')->label('Người nhập')->placeholder('—'),
                TextColumn::make('affected_records')->label('Số bản ghi thay đổi')->numeric(),
                TextColumn::make('errors')
                    ->label('Số lỗi')
                    ->state(fn (DataImport $record): int => count($record->errors ?? []))
                    ->badge()
                    ->color(fn (DataImport $record): string => count($record->errors ?? []) > 0 ? 'danger' : 'gray'),
                TextColumn::make('restored_at')->label('Đã khôi phục lúc')->dateTime('d/m/Y H:i:s')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Loại dữ liệu')->options(DataImport::TYPES),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('errors')
                    ->label('Xem lỗi')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('danger')
                    ->visible(fn (DataImport $record): bool => count($record->errors ?? []) > 0)
                    ->modalHeading('Danh sách lỗi nhập dữ liệu')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Đóng')
                    ->modalContent(function (DataImport $record) {
                        $lines = collect($record->errors ?? [])
                            ->map(function (array $error): string {
                                $line = $error['line'] ?? null;
                                $prefix = $line ? "Dòng {$line}: " : '';

                                return $prefix.($error['message'] ?? '');
                            })
                            ->filter()
                            ->values();

                        return view('filament.data-imports.errors', ['errors' => $lines]);
                    }),
                Action::make('revertImport')
                    ->label('Khôi phục')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('warning')
                    ->visible(fn (DataImport $record): bool => static::userCanManageData()
                        && $record->restored_at === null
                        && $record->affected_records > 0)
                    ->requiresConfirmation()
                    ->modalDescription('Khôi phục giá trị cũ và xóa các bản ghi chỉ do lượt nhập này tạo. Nếu phát hiện dữ liệu đã thay đổi, bị khóa hoặc đang được bản ghi khác sử dụng, thao tác sẽ dừng toàn bộ.')
                    ->action(function (DataImport $record, DataImportService $history): void {
                        try {
                            $history->restore($record);
                        } catch (DomainException $exception) {
                            Notification::make()->title('Không thể khôi phục')->body($exception->getMessage())->warning()->send();

                            return;
                        }

                        Notification::make()->title('Đã khôi phục dữ liệu trước khi nhập')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDataImports::route('/')];
    }
}
