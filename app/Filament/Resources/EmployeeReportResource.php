<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\EmployeeReportResource\Pages;
use App\Models\EmployeeReport;
use App\Models\User;
use App\Support\Tenancy;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class EmployeeReportResource extends Resource
{
    use ChecksSidebarPermission;

    protected static ?string $model = EmployeeReport::class;

    protected static ?string $permissionKey = 'hr';

    protected static ?string $navigationLabel = 'Báo cáo';

    protected static ?string $modelLabel = 'Báo cáo';

    protected static ?string $pluralModelLabel = 'Báo cáo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Hr;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Báo cáo')->columns(2)->schema([
                Select::make('assignee_user_id')
                    ->label('Nhân viên')
                    ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->live()
                    ->default(fn (): ?int => Tenancy::id())
                    ->disabled(fn (): bool => ! static::manager()),
                TextInput::make('period_month')
                    ->label('Tháng (YYYY-MM)')
                    ->required()
                    ->regex('/^\d{4}-(0[1-9]|1[0-2])$/')
                    ->default(now()->format('Y-m'))
                    ->helperText('Ví dụ: 2026-11'),
                TextInput::make('stores_assigned')->label('Số Store được giao')->numeric()->integer()->minValue(0)->default(0),
                TextInput::make('stores_checked')->label('Số Store đã kiểm tra')->numeric()->integer()->minValue(0)->default(0),
                TextInput::make('commissions_updated')->label('Số Store đã cập nhật hoa hồng')->numeric()->integer()->minValue(0)->default(0),
                TextInput::make('commissions_missing')->label('Số Store chưa cập nhật')->numeric()->integer()->minValue(0)->default(0),
                TextInput::make('issues_found')->label('Số lỗi phát hiện')->numeric()->integer()->minValue(0)->default(0),
                TextInput::make('issues_resolved')->label('Số lỗi đã xử lý')->numeric()->integer()->minValue(0)->default(0),
                Textarea::make('note')->label('Ghi chú')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('assignee'))
            ->columns([
                TextColumn::make('assignee.name')->label('Nhân viên')->searchable()->sortable(),
                TextColumn::make('period_month')->label('Tháng')->sortable(),
                TextColumn::make('stores_assigned')->label('Store giao')->alignCenter(),
                TextColumn::make('stores_checked')->label('Đã kiểm tra')->alignCenter(),
                TextColumn::make('commissions_updated')->label('Đã cập nhật HH')->alignCenter(),
                TextColumn::make('commissions_missing')->label('Chưa cập nhật')->alignCenter(),
                TextColumn::make('issues_found')->label('Lỗi phát hiện')->alignCenter(),
                TextColumn::make('issues_resolved')->label('Lỗi đã xử lý')->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('assignee_user_id')->label('Nhân viên')->relationship('assignee', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => static::manager()),
                DeleteAction::make()->visible(fn (): bool => static::manager()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn (): bool => static::manager()),
                ]),
            ])
            ->defaultSort('period_month', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployeeReports::route('/'),
            'create' => Pages\CreateEmployeeReport::route('/create'),
            'edit' => Pages\EditEmployeeReport::route('/{record}/edit'),
        ];
    }

    private static function canManage(EmployeeReport $record): bool
    {
        return static::manager() || (int) $record->assignee_user_id === (int) Tenancy::id();
    }

    private static function manager(): bool
    {
        // Chỉ quản trị viên mới quản lý báo cáo của người khác; nhân viên tự tạo/sửa báo cáo của mình.
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function canCreate(): bool
    {
        // Admin và nhân viên (có quyền hr) đều được tạo; nhân viên tạo luôn gắn cho chính mình.
        return Filament::auth()->user() instanceof User;
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof EmployeeReport && static::canManage($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof EmployeeReport && static::canManage($record);
    }

    public static function canDeleteAny(): bool
    {
        return static::manager();
    }
}
