<?php

namespace App\Filament\Resources;

use App\Enums\EmailLogStatus;
use App\Enums\EmailProvider;
use App\Enums\EmailTrigger;
use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksDataManagement;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Pages\GmailConnection;
use App\Filament\Resources\EmailLogResource\Pages;
use App\Models\EmailLog;
use App\Services\PaymentReminderService;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Throwable;

class EmailLogResource extends Resource
{
    use ChecksDataManagement;
    use ChecksSidebarPermission;

    protected static ?string $permissionKey = 'email_logs';

    protected static ?string $model = EmailLog::class;

    protected static ?string $navigationLabel = 'Lịch sử email';

    protected static ?string $modelLabel = 'email';

    protected static ?string $pluralModelLabel = 'email';

    protected static ?string $navigationParentItem = 'Kết nối Gmail';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Automation;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                StoreNameDisplay::column(TextColumn::make('store.name')->label('Store')->placeholder('—')->searchable()),
                TextColumn::make('from_email')->label('Từ')->placeholder('—')->toggleable(),
                TextColumn::make('to_email')->label('Người nhận')->searchable(),
                TextColumn::make('subject')->label('Tiêu đề')->limit(40)->searchable(),
                TextColumn::make('provider')->label('Kênh')->badge(),
                TextColumn::make('trigger')->label('Nguồn')->badge(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('scheduled_for')->label('Lịch gửi')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('sent_at')->label('Đã gửi lúc')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('attempt_count')->label('Lần gửi')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('gmail_message_id')->label('Gmail ID')->limit(18)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('error_message')->label('Lỗi')->limit(30)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(EmailLogStatus::class),
                SelectFilter::make('provider')->label('Kênh')->options(EmailProvider::class),
                SelectFilter::make('trigger')->label('Nguồn')->options(EmailTrigger::class),
            ])
            ->recordActions([
                Action::make('detail')
                    ->label('Chi tiết')
                    ->icon(Heroicon::OutlinedEye)
                    ->fillForm(fn (EmailLog $record): array => [
                        'from_email' => $record->from_email,
                        'to_email' => $record->to_email,
                        'subject' => $record->subject,
                        'body' => $record->body,
                        'gmail_message_id' => $record->gmail_message_id,
                        'error_message' => $record->error_message,
                    ])
                    ->schema([
                        TextInput::make('from_email')->label('Từ')->disabled(),
                        TextInput::make('to_email')->label('Người nhận')->disabled(),
                        TextInput::make('subject')->label('Tiêu đề')->disabled(),
                        TextInput::make('gmail_message_id')->label('Gmail ID')->disabled(),
                        Textarea::make('body')->label('Nội dung')->rows(10)->disabled(),
                        Textarea::make('error_message')->label('Lỗi')->rows(3)->disabled(),
                    ])
                    ->modalSubmitAction(false),
                Action::make('sendNow')
                    ->label('Gửi ngay')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (EmailLog $record): bool => static::userCanManageData()
                        && in_array($record->status, [EmailLogStatus::Scheduled, EmailLogStatus::Failed], true))
                    ->requiresConfirmation()
                    ->action(function (EmailLog $record): void {
                        try {
                            app(PaymentReminderService::class)->deliver($record);
                            Notification::make()->title('Đã gửi email.')->success()->send();
                        } catch (Throwable $exception) {
                            if ($exception->getMessage() === PaymentReminderService::MISSING_CONNECTION_MESSAGE) {
                                GmailConnection::notifyNotConnected();

                                return;
                            }

                            Notification::make()->title('Gửi email thất bại')->body($exception->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailLogs::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
