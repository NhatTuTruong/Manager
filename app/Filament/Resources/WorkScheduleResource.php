<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Enums\WorkShift;
use App\Filament\Columns\UserStackColumn;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\WorkScheduleResource\Pages;
use App\Models\Scopes\AssigneeScope;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Money;
use App\Support\Tenancy;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class WorkScheduleResource extends Resource
{
    use ChecksSidebarPermission;

    protected static ?string $model = WorkSchedule::class;

    protected static ?string $permissionKey = 'hr';

    protected static ?string $navigationLabel = 'Lịch làm việc';

    protected static ?string $modelLabel = 'lịch làm việc';

    protected static ?string $pluralModelLabel = 'lịch làm việc';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Hr;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Lịch làm việc')->columns(2)->schema([
                Select::make('assignee_user_id')
                    ->label('Nhân viên')
                    ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->default(fn (): ?int => Tenancy::id())
                    ->disabled(fn (): bool => ! static::manager()),
                DatePicker::make('work_date')
                    ->label('Ngày')
                    ->required()
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(now())
                    ->rule(function (Get $get, ?WorkSchedule $record): Closure {
                        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                            $assigneeId = $get('assignee_user_id') ?: Tenancy::id();
                            $ownerId = $record?->user_id ?: Tenancy::id();

                            if (blank($value) || blank($assigneeId) || blank($ownerId)) {
                                return;
                            }

                            $duplicate = WorkSchedule::query()
                                ->withoutGlobalScope(AssigneeScope::class)
                                ->where('user_id', $ownerId)
                                ->where('assignee_user_id', $assigneeId)
                                ->whereDate('work_date', Carbon::parse($value)->toDateString())
                                ->when($record !== null, fn ($query) => $query->whereKeyNot($record->getKey()))
                                ->exists();

                            if ($duplicate) {
                                $fail('Nhân viên này đã có lịch làm việc trong ngày đã chọn.');
                            }
                        };
                    }),
                Select::make('shift')->label('Ca làm')->options(WorkShift::class)->required()->default(WorkShift::FullDay)->live(),
                TimePicker::make('start_time')->label('Giờ bắt đầu')->native(false)->displayFormat('H:i')->seconds(false)
                    ->visible(fn ($get): bool => $get('shift') === WorkShift::Custom || $get('shift') === WorkShift::Custom->value)
                    ->required(fn ($get): bool => $get('shift') === WorkShift::Custom || $get('shift') === WorkShift::Custom->value),
                TimePicker::make('end_time')->label('Giờ kết thúc')->native(false)->displayFormat('H:i')->seconds(false)
                    ->visible(fn ($get): bool => $get('shift') === WorkShift::Custom || $get('shift') === WorkShift::Custom->value)
                    ->required(fn ($get): bool => $get('shift') === WorkShift::Custom || $get('shift') === WorkShift::Custom->value)
                    ->after('start_time'),
                TextInput::make('income_usd')
                    ->label('Thu nhập')
                    ->numeric()
                    ->minValue(0)
                    ->prefix('$')
                    ->helperText('Số tiền mặc định, đơn vị USD. Có thể để trống.'),
                Textarea::make('note')->label('Ghi chú')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('assignee'))
            ->columns([
                UserStackColumn::assignee(),
                TextColumn::make('work_date')->label('Ngày')->date('d/m/Y l')->sortable(),
                TextColumn::make('shift')->label('Ca làm')->badge(),
                TextColumn::make('start_time')->label('Khung giờ')
                    ->formatStateUsing(fn (WorkSchedule $record): string => $record->shift === WorkShift::Custom && $record->start_time && $record->end_time
                        ? $record->start_time->format('H:i').' – '.$record->end_time->format('H:i')
                        : '—')
                    ->placeholder('—'),
                TextColumn::make('income_usd')
                    ->label('Thu nhập')
                    ->formatStateUsing(Money::formatter())
                    ->placeholder('—')
                    ->summarize(Sum::make('total')->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('note')->label('Ghi chú')->limit(60)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('assignee_user_id')->label('Nhân viên')->relationship('assignee', 'name')->searchable()->preload(),
                SelectFilter::make('shift')->label('Ca làm')->options(WorkShift::class),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (WorkSchedule $record): bool => static::canManage($record)),
                DeleteAction::make()->visible(fn (WorkSchedule $record): bool => static::canManage($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn (): bool => static::manager()),
                ]),
            ])
            ->defaultSort('work_date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkSchedules::route('/'),
            'create' => Pages\CreateWorkSchedule::route('/create'),
            'edit' => Pages\EditWorkSchedule::route('/{record}/edit'),
        ];
    }

    private static function canManage(WorkSchedule $record): bool
    {
        return static::manager() || (int) $record->assignee_user_id === (int) Tenancy::id();
    }

    private static function manager(): bool
    {
        // Chỉ quản trị viên mới quản lý lịch làm việc; nhân viên chỉ xem/sửa dòng của mình.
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
        return $record instanceof WorkSchedule && static::canManage($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof WorkSchedule && static::canManage($record);
    }

    public static function canDeleteAny(): bool
    {
        return static::manager();
    }
}
