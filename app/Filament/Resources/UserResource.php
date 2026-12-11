<?php

namespace App\Filament\Resources;

use App\Enums\EmploymentStatus;
use App\Enums\NavGroup;
use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationLabel = 'Người dùng & Phân quyền';

    protected static ?string $modelLabel = 'người dùng';

    protected static ?string $pluralModelLabel = 'người dùng';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::System;

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ($user->canManageUsers() || $user->email === 'admin@affmanager.test');
    }

    private static function isCurrentUserAdmin(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess() && $record instanceof User && ! $record->is(Filament::auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin người dùng')->columns(2)->schema([
                TextInput::make('name')->label('Họ tên')->required()->maxLength(255),
                TextInput::make('email')->label('Email')->email()->required()->unique(ignoreRecord: true)->maxLength(255),
                FileUpload::make('avatar_path')
                    ->label('Ảnh đại diện')
                    ->disk('public')
                    ->directory('avatars')
                    ->visibility('public')
                    ->image()
                    ->avatar()
                    ->imageEditor()
                    ->circleCropper()
                    ->maxSize(2048)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->columnSpanFull(),
                TextInput::make('password')->label('Mật khẩu')->password()->revealable()->minLength(8)->required(fn (string $operation): bool => $operation === 'create')->dehydrated(fn (?string $state): bool => filled($state)),
                Select::make('role')->label('Vai trò')->options(UserRole::class)->required()->default(UserRole::Viewer),
                TextInput::make('phone')->label('Số điện thoại')->tel()->maxLength(32),
                DatePicker::make('started_at')->label('Ngày bắt đầu làm việc')->native(false)->displayFormat('d/m/Y'),
                Select::make('employment_status')->label('Trạng thái làm việc')->options(EmploymentStatus::class)->default(EmploymentStatus::Working),
                Checkbox::make('select_all_permissions')
                    ->label('Chọn tất cả quyền')
                    ->live()
                    ->dehydrated(false)
                    ->disabled(fn (): bool => ! static::isCurrentUserAdmin())
                    ->afterStateHydrated(function (Checkbox $component, ?Model $record): void {
                        $current = $record instanceof User ? (array) ($record->permissions ?? []) : [];
                        $all = array_keys(UserPermission::options());

                        $component->state(array_diff($all, $current) === []);
                    })
                    ->afterStateUpdated(function (?bool $state, Set $set): void {
                        $set('permissions', $state ? array_keys(UserPermission::options()) : []);
                    })
                    ->columnSpanFull(),
                CheckboxList::make('permissions')
                    ->label('Quyền hiển thị sidebar')
                    ->options(UserPermission::options())
                    ->columns(2)
                    ->live()
                    ->afterStateUpdated(function (?array $state, Set $set): void {
                        $all = array_keys(UserPermission::options());

                        $set('select_all_permissions', array_diff($all, $state ?? []) === []);
                    })
                    ->helperText('Chỉ Quản trị viên mới được phân quyền này.')
                    ->disabled(fn (): bool => ! static::isCurrentUserAdmin())
                    ->dehydrated(fn (): bool => static::isCurrentUserAdmin())
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar_path')
                    ->label('Ảnh')
                    ->disk('public')
                    ->circular(),
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable(),
                TextColumn::make('phone')->label('Số điện thoại')->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Vai trò')->badge(),
                TextColumn::make('started_at')->label('Ngày bắt đầu')->date('d/m/Y')->sortable()->placeholder('—')->toggleable(),
                TextColumn::make('employment_status')->label('Trạng thái')->badge()->toggleable(),
                TextColumn::make('created_at')->label('Ngày tạo')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->disabled(fn (User $record): bool => $record->is(Filament::auth()->user())),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteSelected')
                        ->label('Xóa đã chọn')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $currentUser = Filament::auth()->user();
                            $deletable = $records->reject(fn (User $record): bool => $record->is($currentUser));
                            $skipped = $records->count() - $deletable->count();

                            $deletable->each->delete();

                            Notification::make()
                                ->title($skipped > 0
                                    ? "Đã xóa {$deletable->count()} người dùng; bỏ qua tài khoản đang đăng nhập."
                                    : "Đã xóa {$deletable->count()} người dùng.")
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('test_account', false);
    }
}
