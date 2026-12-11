<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\EmailTemplateResource\Pages;
use App\Models\EmailTemplate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailTemplateResource extends Resource
{
    use RestrictsDataManagement;

    protected static ?string $model = EmailTemplate::class;

    protected static ?string $permissionKey = 'email_templates';

    protected static ?string $navigationLabel = 'Mẫu email';

    protected static ?string $navigationParentItem = 'Kết nối Gmail';

    protected static ?string $modelLabel = 'mẫu email';

    protected static ?string $pluralModelLabel = 'mẫu email';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Automation;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                Section::make('Mẫu email')
                    ->description('Đặt biến trong tiêu đề hoặc nội dung. Khi gửi, hệ thống thay bằng số liệu của Store.')
                    ->schema([
                        TextInput::make('name')->label('Tên mẫu')->required(),
                        Select::make('type')->label('Loại')->options([
                            'payment_reminder' => 'Nhắc thanh toán',
                            'follow_up' => 'Theo dõi',
                            'other' => 'Khác',
                        ])->default('payment_reminder')->required(),
                        TextInput::make('subject')->label('Tiêu đề')->required(),
                        Textarea::make('body')->label('Nội dung')->rows(14)->required(),
                        Toggle::make('is_default')->label('Mẫu mặc định'),
                    ]),
                Section::make('Ý nghĩa các biến')
                    ->schema([
                        View::make('filament.forms.email-template-variables'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên mẫu')->searchable(),
                TextColumn::make('type')->label('Loại')->badge()->formatStateUsing(fn (?string $state): string => match ($state) {
                    'payment_reminder' => 'Nhắc thanh toán',
                    'follow_up' => 'Theo dõi',
                    'other' => 'Khác',
                    default => $state ?? '—',
                }),
                TextColumn::make('subject')->label('Tiêu đề')->limit(50),
                IconColumn::make('is_default')->boolean()->label('Mẫu mặc định'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailTemplates::route('/'),
            'create' => Pages\CreateEmailTemplate::route('/create'),
            'edit' => Pages\EditEmailTemplate::route('/{record}/edit'),
        ];
    }
}
