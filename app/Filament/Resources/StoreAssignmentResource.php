<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\StoreAssignmentResource\Pages;
use App\Models\StoreAssignment;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class StoreAssignmentResource extends Resource
{
    use ChecksSidebarPermission;

    protected static ?string $model = StoreAssignment::class;

    protected static ?string $permissionKey = 'hr';

    public static function canAccess(): bool
    {
        // Chỉ quản trị viên mới thấy tab Phân công Store.
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    protected static ?string $navigationLabel = 'Phân công Store';

    protected static ?string $modelLabel = 'phân công';

    protected static ?string $pluralModelLabel = 'phân công';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Hr;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Phân công Store')->columns(2)->schema([
                Select::make('assignee_user_id')
                    ->label('Nhân viên')
                    ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                Select::make('store_id')
                    ->label('Store')
                    ->relationship('store', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                DatePicker::make('assigned_at')->label('Ngày giao')->native(false)->displayFormat('d/m/Y')->default(now()),
                DatePicker::make('handed_over_at')->label('Ngày bàn giao')->native(false)->displayFormat('d/m/Y'),
                Toggle::make('is_active')->label('Đang phụ trách')->default(true),
                Textarea::make('note')->label('Ghi chú')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('assignee.name')->label('Nhân viên')->searchable()->sortable(),
                TextColumn::make('store.name')->label('Store')->searchable()->sortable(),
                IconColumn::make('is_active')->boolean()->label('Đang phụ trách'),
                TextColumn::make('assigned_at')->label('Ngày giao')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('handed_over_at')->label('Ngày bàn giao')->date('d/m/Y')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('assignee_user_id')->label('Nhân viên')->relationship('assignee', 'name')->searchable()->preload(),
                SelectFilter::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => static::manager()),
                DeleteAction::make()->visible(fn (): bool => static::manager()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('transfer')
                        ->label('Chuyển giao nhân viên khác')
                        ->icon(Heroicon::OutlinedArrowsRightLeft)
                        ->visible(fn (): bool => static::manager())
                        ->schema([
                            Select::make('assignee_user_id')
                                ->label('Nhân viên nhận bàn giao')
                                ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            foreach ($records as $record) {
                                $record->update(['is_active' => false, 'handed_over_at' => now()->toDateString()]);
                                StoreAssignment::query()->updateOrCreate(
                                    [
                                        'user_id' => $record->user_id,
                                        'store_id' => $record->store_id,
                                        'assignee_user_id' => $data['assignee_user_id'],
                                    ],
                                    ['assigned_at' => now()->toDateString(), 'is_active' => true],
                                );
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->visible(fn (): bool => static::manager()),
                ]),
            ])
            ->defaultSort('assigned_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStoreAssignments::route('/'),
            'create' => Pages\CreateStoreAssignment::route('/create'),
            'edit' => Pages\EditStoreAssignment::route('/{record}/edit'),
        ];
    }

    private static function manager(): bool
    {
        // Chỉ quản trị viên mới phân công Store.
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function canCreate(): bool
    {
        return static::manager();
    }

    public static function canEdit(Model $record): bool
    {
        return static::manager();
    }

    public static function canDelete(Model $record): bool
    {
        return static::manager();
    }

    public static function canDeleteAny(): bool
    {
        return static::manager();
    }
}
