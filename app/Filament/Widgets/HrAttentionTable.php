<?php

namespace App\Filament\Widgets;

use App\Filament\Columns\UserStackColumn;
use App\Filament\Resources\EmployeeTaskResource;
use App\Filament\Resources\WorkScheduleResource;
use App\Models\EmployeeTask;
use App\Models\User;
use App\Support\StoreNameDisplay;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

/**
 * Bảng Nhân sự cần chú ý trên Dashboard:
 * - Admin: việc quá hạn toàn đội + ca làm hôm nay.
 * - Nhân viên: việc quá hạn/tới hạn của chính mình + ca hôm nay của mình.
 */
class HrAttentionTable extends TableWidget
{
    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Nhân sự cần chú ý';

    public function table(Table $table): Table
    {
        $user = Auth::user();
        $isAdmin = $user instanceof User && $user->isAdmin();

        // AssigneeScope tự lọc theo nhân viên; admin thấy toàn đội.
        return $table
            ->query(
                EmployeeTask::query()->dueSoon()->with(['assignee', 'stores'])->oldest('due_at'),
            )
            ->columns([
                UserStackColumn::assignee()->visible(fn (): bool => $isAdmin),
                TextColumn::make('title')->label('Công việc')->searchable()->limit(60),
                StoreNameDisplay::column(
                    TextColumn::make('stores.name')->label('Store')
                        ->listWithLineBreaks()
                        ->limitList(2)
                        ->placeholder('—'),
                ),
                TextColumn::make('due_at')->label('Hạn')->dateTime('d/m/Y H:i')->sortable()->placeholder('—')
                    ->color(fn (EmployeeTask $record): ?string => $record->isOverdue() ? 'danger' : 'warning')
                    ->description(fn (EmployeeTask $record): ?string => $record->overdueLabel(), position: 'below'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->paginated(false)
            ->emptyStateHeading($isAdmin ? 'Không có việc quá hạn hay tới hạn' : 'Bạn không có việc quá hạn hay tới hạn')
            ->emptyStateDescription($isAdmin
                ? 'Toàn đội đang đúng tiến độ.'
                : 'Tuyệt vời, bạn đang đúng tiến độ.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && ($user->isAdmin() || WorkScheduleResource::canViewAny() || EmployeeTaskResource::canViewAny());
    }
}
