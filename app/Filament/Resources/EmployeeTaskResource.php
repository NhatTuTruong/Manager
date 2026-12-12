<?php

namespace App\Filament\Resources;

use App\Enums\EmployeeTaskStatus;
use App\Enums\NavGroup;
use App\Filament\Columns\UserStackColumn;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\EmployeeTaskResource\Pages;
use App\Models\EmployeeTask;
use App\Models\Store;
use App\Models\User;
use App\Support\StoreNameDisplay;
use App\Support\Tenancy;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class EmployeeTaskResource extends Resource
{
    use ChecksSidebarPermission;

    protected static ?string $model = EmployeeTask::class;

    protected static ?string $permissionKey = 'hr';

    protected static ?string $navigationLabel = 'Quản lý công việc';

    protected static ?string $modelLabel = 'công việc';

    protected static ?string $pluralModelLabel = 'công việc';

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Hr;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Giao việc')->columns(2)->schema([
                Select::make('assignee_user_id')
                    ->label('Nhân viên thực hiện')
                    ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->default(fn (): ?int => Tenancy::id())
                    ->disabled(fn (): bool => ! static::manager()),
                Select::make('store_ids')
                    ->label('Store liên quan')
                    ->searchable()
                    ->multiple()
                    ->getSearchResultsUsing(function (string $search, Get $get): array {
                        $assignee = $get('assignee_user_id');
                        $ids = filled($assignee)
                            ? Tenancy::assignedStoreIds((int) $assignee)
                            : Tenancy::assignedStoreIds();

                        return Store::query()
                            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids === [] ? [-1] : $ids))
                            ->where('name', 'like', "%{$search}%")
                            ->orderBy('name')
                            ->limit(50)
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->getOptionLabelsUsing(fn (array $values): array => Store::query()->whereIn('id', $values)->pluck('name', 'id')->all())
                    ->helperText('Chọn nhiều Store cho 1 công việc.')
                    ->afterStateHydrated(function (Select $component, $state, ?EmployeeTask $record): void {
                        if ($record?->exists) {
                            $component->state($record->stores()->pluck('stores.id')->all());
                        }
                    })
                    ->dehydrated(fn ($state): bool => $state !== null),
                TextInput::make('title')->label('Nội dung công việc')->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('description')->label('Mô tả chi tiết')->rows(3)->columnSpanFull(),
                Select::make('status')->label('Trạng thái')->options(EmployeeTaskStatus::class)->required()->default(EmployeeTaskStatus::Todo),
                DateTimePicker::make('due_at')->label('Hạn hoàn thành')->native(false)->displayFormat('d/m/Y H:i')->seconds(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['assignee', 'stores']))
            ->columns([
                UserStackColumn::assignee(),
                TextColumn::make('title')->label('Công việc')->searchable()->limit(60),
                StoreNameDisplay::column(
                    TextColumn::make('stores.name')->label('Store')
                        ->listWithLineBreaks()
                        ->limitList(3)
                        ->placeholder('—'),
                ),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('due_at')->label('Hạn')->dateTime('d/m/Y H:i')->sortable()->placeholder('—')
                    ->color(fn (EmployeeTask $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (EmployeeTask $record): ?string => $record->overdueLabel(), position: 'below'),
                TextColumn::make('completed_at')->label('Hoàn thành lúc')->dateTime('d/m/Y H:i')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('assignee_user_id')->label('Nhân viên')->relationship('assignee', 'name')->searchable()->preload(),
                SelectFilter::make('status')->label('Trạng thái')->options(EmployeeTaskStatus::class),
                SelectFilter::make('deadline')
                    ->label('Hạn hoàn thành')
                    ->options([
                        'overdue' => 'Quá hạn',
                        'due_soon' => 'Tới hạn 3 ngày',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'overdue' => $query->overdue(),
                            'due_soon' => $query->dueSoon(),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (EmployeeTask $record): bool => static::canManage($record)),
                DeleteAction::make()->visible(fn (): bool => static::manager()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markDoing')
                        ->label('Chuyển Đang làm')
                        ->icon(Heroicon::OutlinedPlay)
                        ->visible(fn (): bool => static::manager())
                        ->action(fn (Collection $records): mixed => $records->each->update(['status' => EmployeeTaskStatus::Doing]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('markDone')
                        ->label('Chuyển Hoàn thành')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(fn (Collection $records): mixed => $records->each->update(['status' => EmployeeTaskStatus::Done]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->visible(fn (): bool => static::manager()),
                ]),
            ])
            ->defaultSort('due_at');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployeeTasks::route('/'),
            'create' => Pages\CreateEmployeeTask::route('/create'),
            'edit' => Pages\EditEmployeeTask::route('/{record}/edit'),
        ];
    }

    private static function canManage(EmployeeTask $record): bool
    {
        return static::manager() || (int) $record->assignee_user_id === (int) Tenancy::id();
    }

    private static function manager(): bool
    {
        // Chỉ quản trị viên mới giao việc; nhân viên chỉ cập nhật việc của mình.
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
        return $record instanceof EmployeeTask && static::canManage($record);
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
