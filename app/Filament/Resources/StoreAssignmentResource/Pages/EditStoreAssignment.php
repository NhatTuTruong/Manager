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
 * Sửa phân công = quản lý trọn bộ Store của 1 nhân viên trong 1 lần:
 * tick thêm Store để giao, bỏ tick để thu hồi.
 *
 * @property-read Schema $form
 */
class EditStoreAssignment extends Page
{
    protected static string $resource = StoreAssignmentResource::class;

    protected static ?string $title = 'Chỉnh sửa Phân Công';

    public ?array $data = [];

    public ?int $assigneeId = null;

    public function mount(int|string $record): void
    {
        abort_unless(StoreAssignmentResource::canEdit(StoreAssignment::query()->findOrFail($record)), 403);

        $assignment = StoreAssignment::query()->findOrFail($record);
        $this->assigneeId = (int) $assignment->assignee_user_id;

        $activeStoreIds = StoreAssignment::query()
            ->where('assignee_user_id', $this->assigneeId)
            ->where('is_active', true)
            ->pluck('store_id')
            ->all();

        $this->form->fill([
            'assignee_user_id' => $this->assigneeId,
            'store_ids' => $activeStoreIds,
            'assigned_at' => now()->toDateString(),
            'is_active' => true,
        ]);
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
                    ->disabled()
                    ->dehydrated(false),
                Select::make('store_ids')
                    ->label('Các Store đang phụ trách')
                    ->options(fn (): array => Store::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->multiple()
                    ->required()
                    ->helperText('Tick thêm Store để giao, bỏ tick Store để thu hồi trong 1 lần lưu.'),
                DatePicker::make('assigned_at')->label('Ngày giao (áp dụng cho Store mới giao)')->native(false)->displayFormat('d/m/Y'),
                Select::make('is_active')
                    ->label('Trạng thái (áp dụng cho Store mới giao)')
                    ->options([1 => 'Đang phụ trách', 0 => 'Đã bàn giao'])
                    ->default(1)
                    ->required(),
                Textarea::make('note')->label('Ghi chú (áp dụng cho Store mới giao)')->rows(3)->columnSpanFull(),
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
                            ->label('Lưu thay đổi')
                            ->submit('save'),
                        Action::make('cancel')
                            ->label('Hủy thao tác')
                            ->color('gray')
                            ->url(StoreAssignmentResource::getUrl('index')),
                    ])->alignment(Alignment::Start),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless($this->assigneeId !== null, 403);

        $record = StoreAssignment::query()
            ->where('assignee_user_id', $this->assigneeId)
            ->firstOrFail();

        abort_unless(StoreAssignmentResource::canEdit($record), 403);

        $wanted = collect($this->form->getState()['store_ids'] ?? [])->map(fn ($id): int => (int) $id)->all();
        $state = $this->form->getState();

        $current = StoreAssignment::query()
            ->where('assignee_user_id', $this->assigneeId)
            ->where('is_active', true)
            ->pluck('store_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $toAdd = array_diff($wanted, $current);
        $toRemove = array_diff($current, $wanted);

        foreach ($toAdd as $storeId) {
            StoreAssignment::query()->updateOrCreate(
                ['store_id' => $storeId, 'assignee_user_id' => $this->assigneeId],
                [
                    'assigned_at' => $state['assigned_at'] ?? now()->toDateString(),
                    'is_active' => (bool) ($state['is_active'] ?? true),
                    'handed_over_at' => ! empty($state['is_active']) ? null : now()->toDateString(),
                    'note' => $state['note'] ?? null,
                ],
            );
        }

        if ($toRemove !== []) {
            StoreAssignment::query()
                ->where('assignee_user_id', $this->assigneeId)
                ->whereIn('store_id', $toRemove)
                ->update(['is_active' => false, 'handed_over_at' => now()->toDateString()]);
        }

        Notification::make()
            ->title('Đã lưu phân công: +'.count($toAdd).' Store, −'.count($toRemove).' Store')
            ->success()
            ->send();

        $this->redirect(StoreAssignmentResource::getUrl('index'));
    }
}
