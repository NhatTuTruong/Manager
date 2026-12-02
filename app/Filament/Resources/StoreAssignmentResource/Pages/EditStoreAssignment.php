<?php

namespace App\Filament\Resources\StoreAssignmentResource\Pages;

use App\Filament\Resources\StoreAssignmentResource;
use App\Models\StoreAssignment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;

/**
 * Sửa phân công theo Store: chọn nhân viên đang phụ trách store đó.
 *
 * @property-read Schema $form
 */
class EditStoreAssignment extends Page
{
    protected static string $resource = StoreAssignmentResource::class;

    protected static ?string $title = 'Chỉnh sửa Phân Công';

    public ?array $data = [];

    public ?int $storeId = null;

    public function mount(int|string $record): void
    {
        abort_unless(StoreAssignmentResource::canEdit(StoreAssignment::query()->findOrFail($record)), 403);

        $assignment = StoreAssignment::query()->with('store')->findOrFail($record);
        $this->storeId = (int) $assignment->store_id;

        $activeIds = StoreAssignment::query()
            ->where('store_id', $this->storeId)
            ->where('is_active', true)
            ->pluck('assignee_user_id')
            ->all();

        $assigneeIds = $activeIds !== []
            ? $activeIds
            : StoreAssignment::query()
                ->where('store_id', $this->storeId)
                ->pluck('assignee_user_id')
                ->all();

        $this->form->fill([
            'store_name' => $assignment->store?->name,
            'assignee_user_ids' => $assigneeIds,
            'assigned_at' => now()->toDateString(),
            'is_active' => $activeIds !== [],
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
                TextInput::make('store_name')
                    ->label('Store')
                    ->disabled()
                    ->dehydrated(false),
                Select::make('assignee_user_ids')
                    ->label('Nhân viên phụ trách')
                    ->options(fn (): array => User::query()->where('role', '!=', 'admin')->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->multiple()
                    ->required()
                    ->helperText('Chọn các nhân viên được phân công Store này. Bỏ chọn để thu hồi.'),
                DatePicker::make('assigned_at')->label('Ngày giao (áp dụng cho nhân viên mới)')->native(false)->displayFormat('d/m/Y'),
                Select::make('is_active')
                    ->label('Trạng thái')
                    ->options([1 => 'Đang phụ trách', 0 => 'Đã bàn giao'])
                    ->default(1)
                    ->required()
                    ->helperText('Đã bàn giao: nhân viên không còn thấy store, dòng vẫn giữ trên bảng. Muốn mất hẳn lịch sử thì dùng Xóa.'),
                Textarea::make('note')->label('Ghi chú (áp dụng cho nhân viên mới)')->rows(3)->columnSpanFull(),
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
        abort_unless($this->storeId !== null, 403);

        $record = StoreAssignment::query()
            ->where('store_id', $this->storeId)
            ->firstOrFail();

        abort_unless(StoreAssignmentResource::canEdit($record), 403);

        $wanted = collect($this->form->getState()['assignee_user_ids'] ?? [])->map(fn ($id): int => (int) $id)->all();
        $state = $this->form->getState();
        $isActive = StoreAssignment::statusIsActive($state['is_active'] ?? true);

        $current = StoreAssignment::query()
            ->where('store_id', $this->storeId)
            ->where('is_active', true)
            ->pluck('assignee_user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $toAdd = array_diff($wanted, $current);
        $toRemove = array_diff($current, $wanted);

        foreach ($toAdd as $assigneeId) {
            StoreAssignment::query()->updateOrCreate(
                ['store_id' => $this->storeId, 'assignee_user_id' => $assigneeId],
                [
                    'assigned_at' => $state['assigned_at'] ?? now()->toDateString(),
                    'is_active' => $isActive,
                    'handed_over_at' => $isActive ? null : now()->toDateString(),
                    'note' => $state['note'] ?? null,
                ],
            );
        }

        if ($toRemove !== []) {
            StoreAssignment::query()
                ->where('store_id', $this->storeId)
                ->whereIn('assignee_user_id', $toRemove)
                ->update(['is_active' => false, 'handed_over_at' => now()->toDateString()]);
        }

        if ($wanted !== []) {
            StoreAssignment::query()
                ->where('store_id', $this->storeId)
                ->whereIn('assignee_user_id', $wanted)
                ->update([
                    'is_active' => $isActive,
                    'handed_over_at' => $isActive ? null : now()->toDateString(),
                ]);
        }

        Notification::make()
            ->title($isActive
                ? 'Đã lưu phân công: +'.count($toAdd).' nhân viên, −'.count($toRemove).' nhân viên'
                : 'Đã bàn giao Store: thu hồi '.count($wanted).' nhân viên')
            ->success()
            ->send();

        $this->redirect(StoreAssignmentResource::getUrl('index'));
    }
}
