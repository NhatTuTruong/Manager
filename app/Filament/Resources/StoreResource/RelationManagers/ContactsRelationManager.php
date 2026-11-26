<?php

namespace App\Filament\Resources\StoreResource\RelationManagers;

use App\Enums\ContactType;
use App\Filament\Concerns\ChecksDataManagement;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContactsRelationManager extends RelationManager
{
    use ChecksDataManagement;

    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Gmail đối tác';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('type')->label('Loại')->options(ContactType::class)->required(),
            TextInput::make('name')->label('Tên')->maxLength(255),
            TextInput::make('email')->label('Email')->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('type')->label('Loại')->badge(),
                TextColumn::make('name')->label('Tên'),
                TextColumn::make('email')->label('Email')->copyable(),
            ])
            ->headerActions([CreateAction::make()->visible(fn (): bool => static::userCanManageData())])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => static::userCanManageData()),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData()),
            ]);
    }
}
