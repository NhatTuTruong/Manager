<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Hồ sơ')
                    ->contained(false)
                    ->tabs([
                        Tab::make('Hồ sơ')
                            ->icon(Heroicon::OutlinedUser)
                            ->schema([
                                $this->getNameFormComponent(),
                                $this->getEmailFormComponent(),
                                $this->getPasswordFormComponent(),
                                $this->getPasswordConfirmationFormComponent(),
                                $this->getCurrentPasswordFormComponent(),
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
}
