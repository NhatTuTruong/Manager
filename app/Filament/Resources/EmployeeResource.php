<?php

namespace App\Filament\Resources;

use App\Enums\EmploymentStatus;
use App\Enums\NavGroup;
use App\Enums\UserRole;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\EmployeeResource\Pages;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EmployeeResource extends Resource
{
    use ChecksSidebarPermission;

    protected static ?string $model = User::class;

    protected static ?string $permissionKey = 'hr';

    public static function canAccess(): bool
    {
        // Chỉ quản trị viên mới thấy tab Nhân viên.
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    protected static ?string $navigationLabel = 'Nhân viên';

    protected static ?string $modelLabel = 'nhân viên';

    protected static ?string $pluralModelLabel = 'nhân viên';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Hr;

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin nhân viên')->columns(2)->schema([
                TextInput::make('name')->label('Họ tên')->required()->maxLength(255),
                TextInput::make('phone')->label('Số điện thoại')->tel()->maxLength(32),
                TextInput::make('email')->label('Email')->email()->required()->unique(ignoreRecord: true)->maxLength(255),
                DatePicker::make('started_at')->label('Ngày bắt đầu làm việc')->native(false)->displayFormat('d/m/Y'),
                Select::make('employment_status')->label('Trạng thái làm việc')->options(EmploymentStatus::class)->required()->default(EmploymentStatus::Working),
                Select::make('role')->label('Vai trò')->options(UserRole::class)->required()->disabled(! static::isAdmin()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->where('role', '!=', UserRole::Admin))
            ->columns([
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable(),
                TextColumn::make('phone')->label('Số điện thoại')->searchable()->placeholder('—'),
                TextColumn::make('email')->label('Email')->searchable()->copyable(),
                TextColumn::make('started_at')->label('Ngày bắt đầu')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('employment_status')->label('Trạng thái')->badge(),
                TextColumn::make('assignments_count')->counts(['assignments' => fn ($query) => $query->where('is_active', true)])->label('Store phụ trách'),
            ])
            ->filters([
                SelectFilter::make('employment_status')->label('Trạng thái')->options(EmploymentStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }

    private static function isAdmin(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }
}
