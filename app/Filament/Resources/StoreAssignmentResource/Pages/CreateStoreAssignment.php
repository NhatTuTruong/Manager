<?php

namespace App\Filament\Resources\StoreAssignmentResource\Pages;

use App\Filament\Resources\StoreAssignmentResource;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;

/**
 * @property-read Schema $form
 */
class CreateStoreAssignment extends Page
{
    protected static string $resource = StoreAssignmentResource::class;

    protected static ?string $title = 'Phân công Store';

    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(StoreAssignmentResource::canCreate(), 403);

        $this->form->fill(['assigned_at' => now()->toDateString(), 'is_active' => true]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('assignee_user_id')
                    ->label('Nhân viên')
                    ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                Select::make('store_ids')
                    ->label('Các Store')
                    ->searchable()
                    ->multiple()
                    ->required()
                    ->getSearchResultsUsing(fn (string $search): array => Store::query()
                        ->where('name', 'like', "%{$search}%")
                        ->orderBy('name')
                        ->limit(50)
                        ->pluck('name', 'id')
                        ->all())
                    ->getOptionLabelsUsing(fn (array $values): array => Store::query()->whereIn('id', $values)->pluck('name', 'id')->all())
                    ->helperText('Chọn nhiều Store để giao cùng lúc cho nhân viên.'),
                DatePicker::make('assigned_at')->label('Ngày giao')->native(false)->displayFormat('d/m/Y')->default(now()),
                Select::make('is_active')
                    ->label('Trạng thái')
                    ->options([1 => 'Đang phụ trách', 0 => 'Đã bàn giao'])
                    ->default(1)
                    ->required(),
                Textarea::make('note')->label('Ghi chú')->rows(3)->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Lưu phân công')
                            ->submit('save'),
                    ])->alignment(Alignment::Start),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(StoreAssignmentResource::canCreate(), 403);

        $data = $this->form->getState();
        $isActive = StoreAssignment::statusIsActive($data['is_active'] ?? true);
        $created = 0;
        $skipped = 0;

        foreach ((array) ($data['store_ids'] ?? []) as $storeId) {
            $assignment = StoreAssignment::query()->firstOrNew([
                'store_id' => (int) $storeId,
                'assignee_user_id' => (int) $data['assignee_user_id'],
            ]);

            if ($assignment->exists && (bool) $assignment->is_active && $isActive) {
                $skipped++;

                continue;
            }

            $assignment->fill([
                'assigned_at' => $data['assigned_at'] ?? now()->toDateString(),
                'is_active' => $isActive,
                'handed_over_at' => $isActive ? null : now()->toDateString(),
                'note' => $data['note'] ?? null,
            ])->save();
            $created++;
        }

        Notification::make()
            ->title("Đã phân công {$created} Store".($skipped > 0 ? ", bỏ qua {$skipped} Store đã phân công" : ''))
            ->success()
            ->send();

        $this->redirect(StoreAssignmentResource::getUrl('index'));
    }
}
