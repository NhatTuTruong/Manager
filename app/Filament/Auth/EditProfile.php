<?php

namespace App\Filament\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use SensitiveParameter;

class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Callout::make('Thông tin cá nhân do Quản trị viên quản lý.')
                    ->description('Tài khoản Quản lý không thể tự thay đổi họ tên, email hoặc mật khẩu. Ảnh đại diện vẫn có thể cập nhật.')
                    ->warning()
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->visible(fn (): bool => $this->profileIsLocked())
                    ->columnSpanFull(),
                Tabs::make('Hồ sơ')
                    ->contained(false)
                    ->tabs([
                        Tab::make('Hồ sơ')
                            ->icon(Heroicon::OutlinedUser)
                            ->schema([
                                $this->personalField($this->getNameFormComponent()),
                                $this->personalField($this->getEmailFormComponent()),
                                $this->personalField($this->getPasswordFormComponent()),
                                $this->personalField($this->getPasswordConfirmationFormComponent()),
                                $this->personalField($this->getCurrentPasswordFormComponent()),
                            ]),
                        Tab::make('Ảnh đại diện')
                            ->icon(Heroicon::OutlinedCamera)
                            ->schema([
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
                                    ->helperText('JPG, PNG hoặc WEBP. Tối đa 2MB.')
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(#[SensitiveParameter] array $data): array
    {
        if ($this->profileIsLocked()) {
            unset($data['name'], $data['email'], $data['password']);
        }

        return $data;
    }

    private function profileIsLocked(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->role === UserRole::Manager;
    }

    private function personalField(Component $component): Component
    {
        return $component
            ->disabled(fn (): bool => $this->profileIsLocked())
            ->dehydrated(fn (): bool => ! $this->profileIsLocked());
    }
}
