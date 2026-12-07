<?php

namespace App\Filament;

use App\Filament\Columns\UserStackColumn;
use App\Models\Scopes\AssigneeScope;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Support\TableUserDisplay;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\Column;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class EmployeeFilteredTable extends Table
{
    private bool $softDeleteActionsReady = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pushFilters([$this->employeeFilter()]);
    }

    public function filters(array $filters, FiltersLayout|string|\Closure|null $layout = null): static
    {
        parent::filters($filters, $layout);

        return $this->pushFilters([$this->employeeFilter()]);
    }

    public function getFilters(bool $withHidden = false): array
    {
        $this->ensureSoftDeleteControls();

        return parent::getFilters($withHidden);
    }

    public function getRecordActions(): array
    {
        $this->ensureSoftDeleteControls();

        return parent::getRecordActions();
    }

    public function getToolbarActions(): array
    {
        $this->ensureSoftDeleteControls();

        return parent::getToolbarActions();
    }

    public function getRecordUrl(Model|array $record): ?string
    {
        if ($record instanceof Model && method_exists($record, 'trashed') && $record->trashed()) {
            return null;
        }

        return parent::getRecordUrl($record);
    }

    private function ensureSoftDeleteControls(): void
    {
        $model = $this->softDeletableModel();

        if ($model === null) {
            return;
        }

        if (! isset($this->filters['trashed'])) {
            $this->pushFilters([$this->trashedFilter()]);
        }

        if ($this->softDeleteActionsReady) {
            return;
        }

        $this->softDeleteActionsReady = true;

        foreach ($this->recordActions as $action) {
            if ($action instanceof DeleteAction || $action instanceof EditAction || $action instanceof ViewAction) {
                $action->hidden(fn (?Model $record): bool => $record !== null
                    && method_exists($record, 'trashed')
                    && $record->trashed());
            }
        }

        $this->pushRecordActions([
            RestoreAction::make()
                ->label('Khôi phục')
                ->modalHeading('Khôi phục bản ghi')
                ->modalDescription('Bản ghi và dữ liệu đi kèm sẽ hiện lại trên các bảng.')
                ->modalSubmitActionLabel('Khôi phục')
                ->successNotificationTitle('Đã khôi phục')
                ->visible(fn (?Model $record): bool => $this->canManageTrashedRecord($record)),
            ForceDeleteAction::make()
                ->label('Xóa cứng')
                ->modalHeading('Xóa cứng bản ghi')
                ->modalDescription('Bản ghi sẽ bị xóa khỏi hệ thống và không thể khôi phục.')
                ->modalSubmitActionLabel('Xóa cứng')
                ->successNotificationTitle('Đã xóa cứng')
                ->visible(fn (?Model $record): bool => $this->viewerIsAdmin() && $this->canManageTrashedRecord($record))
                ->authorize(fn (): bool => $this->viewerIsAdmin()),
        ]);

        $this->pushToolbarActions([
            BulkActionGroup::make([
                RestoreBulkAction::make()
                    ->label('Khôi phục')
                    ->modalHeading('Khôi phục các bản ghi đã chọn')
                    ->modalSubmitActionLabel('Khôi phục')
                    ->successNotificationTitle('Đã khôi phục')
                    ->visible(fn (): bool => $this->viewerCanRestore()),
                ForceDeleteBulkAction::make()
                    ->label('Xóa cứng')
                    ->modalHeading('Xóa cứng các bản ghi đã chọn')
                    ->modalDescription('Các bản ghi sẽ bị xóa khỏi hệ thống và không thể khôi phục.')
                    ->modalSubmitActionLabel('Xóa cứng')
                    ->successNotificationTitle('Đã xóa cứng')
                    ->visible(fn (): bool => $this->viewerIsAdmin())
                    ->authorize(fn (): bool => $this->viewerIsAdmin()),
            ]),
        ]);
    }

    private function trashedFilter(): TrashedFilter
    {
        return TrashedFilter::make()
            ->label('Bản ghi đã xoá')
            ->placeholder('Không bao gồm bản ghi đã xóa')
            ->trueLabel('Bao gồm bản ghi đã xóa')
            ->falseLabel('Chỉ bản ghi đã xoá');
    }

    /**
     * @return class-string<Model>|null
     */
    private function softDeletableModel(): ?string
    {
        if ($this->query === null && $this->getRelationshipUsing === null) {
            return null;
        }

        $model = $this->getModel();

        if ($model === null || ! in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            return null;
        }

        return $model;
    }

    private function canManageTrashedRecord(?Model $record): bool
    {
        if ($record === null || ! method_exists($record, 'trashed') || ! $record->trashed()) {
            return false;
        }

        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->canManageData()) {
            return true;
        }

        return (int) ($record->getAttribute('assignee_user_id') ?? 0) === (int) $user->getKey();
    }

    private function viewerCanRestore(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canManageData();
    }

    public function columns(array $components): static
    {
        if ($this->viewerIsAdmin()) {
            $components = array_values(array_filter($components, fn ($component): bool => ! ($component instanceof Column && $component->getName() === 'assignee.name')));
        }

        parent::columns($components);

        return $this->pushColumns([
            UserStackColumn::make('record_creator_name', 'Người tạo')
                ->state(fn (Model $record): array => $this->creatorPayloads($record))
                ->placeholder('Chưa xác định')
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    $model = $query->getModel();

                    if (! Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), 'created_by')) {
                        return $query;
                    }

                    $names = $model->getConnection()->table('users as record_creators')
                        ->select('record_creators.name')
                        ->whereColumn('record_creators.id', $model->qualifyColumn('created_by'));

                    return $query->orderBy($names, $direction);
                }),
            UserStackColumn::make('workspace_employee_names', 'Nhân viên')
                ->visible(fn (): bool => $this->viewerIsAdmin())
                ->state(fn (Model $record): array => $this->employeePayloads($record))
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    $names = $this->employeeNamesQuery($query->getModel())
                        ->selectRaw('MIN(employee_names.name)');

                    return $query->orderBy($names, $direction);
                }),
        ]);
    }

    /**
     * @return list<array{id: int, name: string, avatar_url: string|null, initials: string}>
     */
    private function creatorPayloads(Model $record): array
    {
        $id = $record->getAttribute('created_by');

        if ($id === null) {
            return [];
        }

        $user = User::query()->whereKey($id)->first();
        $payload = TableUserDisplay::payload($user);

        return $payload === null ? [] : [$payload];
    }

    /**
     * @return list<array{id: int, name: string, avatar_url: string|null, initials: string}>
     */
    private function employeePayloads(Model $record): array
    {
        $rows = $this->employeeNamesQuery($record)
            ->crossJoin($record->getTable())
            ->where($record->qualifyColumn($record->getKeyName()), $record->getKey())
            ->select('employee_names.id', 'employee_names.name', 'employee_names.avatar_path')
            ->distinct()
            ->orderBy('employee_names.name')
            ->get();

        return $rows->map(fn ($row): array => TableUserDisplay::fromAttributes(
            (int) $row->id,
            (string) $row->name,
            $row->avatar_path,
        ))->values()->all();
    }

    /**
     * Correlated employee-name query shared by display and alphabetical sorting.
     */
    private function employeeNamesQuery(Model $model): \Illuminate\Database\Query\Builder
    {
        $table = $model->getTable();
        $columns = Schema::connection($model->getConnectionName())->getColumnListing($table);
        $query = $model->getConnection()->table('users as employee_names');

        if ($table === 'store_assignments') {
            return $query->whereExists(function (\Illuminate\Database\Query\Builder $exists): void {
                $exists->selectRaw('1')
                    ->from('store_assignments as employee_siblings')
                    ->whereColumn('employee_siblings.store_id', 'store_assignments.store_id')
                    ->whereColumn('employee_siblings.assignee_user_id', 'employee_names.id')
                    ->where(function (\Illuminate\Database\Query\Builder $status): void {
                        $status->where('employee_siblings.is_active', true)
                            ->orWhereNotExists(function (\Illuminate\Database\Query\Builder $active): void {
                                $active->selectRaw('1')
                                    ->from('store_assignments as employee_active')
                                    ->whereColumn('employee_active.store_id', 'store_assignments.store_id')
                                    ->where('employee_active.is_active', true);
                            });
                    });
            });
        }

        if (in_array('assignee_user_id', $columns, true)) {
            return $query->whereColumn('employee_names.id', $table.'.assignee_user_id');
        }

        if ($table === 'users') {
            return $query->whereColumn('employee_names.id', 'users.id');
        }

        if ($table === 'google_ads_accounts') {
            return $query->whereColumn('employee_names.id', $table.'.user_id');
        }

        if ($table === 'google_ads_campaigns') {
            return $query->join('google_ads_accounts as employee_accounts', 'employee_accounts.user_id', '=', 'employee_names.id')
                ->whereColumn('employee_accounts.id', $table.'.google_ads_account_id');
        }

        if ($table === 'ad_costs') {
            return $query->where(function (\Illuminate\Database\Query\Builder $names): void {
                $names->whereExists(function (\Illuminate\Database\Query\Builder $accounts): void {
                    $accounts->selectRaw('1')->from('google_ads_campaigns as employee_campaigns')
                        ->join('google_ads_accounts as employee_accounts', 'employee_accounts.id', '=', 'employee_campaigns.google_ads_account_id')
                        ->whereColumn('employee_campaigns.id', 'ad_costs.google_ads_campaign_id')
                        ->whereColumn('employee_accounts.user_id', 'employee_names.id');
                })->orWhere(function (\Illuminate\Database\Query\Builder $manual): void {
                    $manual->whereNull('ad_costs.google_ads_campaign_id')->whereColumn('employee_names.id', 'ad_costs.user_id');
                });
            });
        }

        if ($table === 'stores' || in_array('store_id', $columns, true) || $table === 'affiliate_networks') {
            $query->join('store_assignments as employee_assignments', 'employee_assignments.assignee_user_id', '=', 'employee_names.id')
                ->where('employee_assignments.is_active', true);

            if ($table === 'affiliate_networks') {
                return $query->join('stores as employee_stores', 'employee_stores.id', '=', 'employee_assignments.store_id')
                    ->whereColumn('employee_stores.affiliate_network_id', 'affiliate_networks.id');
            }

            return $query->whereColumn('employee_assignments.store_id', $table.($table === 'stores' ? '.id' : '.store_id'));
        }

        return in_array('user_id', $columns, true)
            ? $query->whereColumn('employee_names.id', $table.'.user_id')
            : $query->whereRaw('1 = 0');
    }

    private function employeeFilter(): SelectFilter
    {
        return SelectFilter::make('workspace_employee')
            ->label('Nhân viên')
            ->options(fn (): array => User::query()
                ->where('role', '!=', 'admin')
                ->orderBy('name')
                ->pluck('name', 'id')->all())
            ->searchable()
            ->visible(fn (): bool => $this->viewerIsAdmin())
            ->query(function (Builder $query, array $data): Builder {
                if (! $this->viewerIsAdmin() || blank($data['value'] ?? null)) {
                    return $query;
                }

                return $this->filterByEmployee($query, (int) $data['value']);
            });
    }

    private function viewerIsAdmin(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    private function filterByEmployee(Builder $query, int $employeeId): Builder
    {
        $model = $query->getModel();
        $table = $model->getTable();
        $columns = Schema::connection($model->getConnectionName())->getColumnListing($table);

        if ($table === 'store_assignments') {
            return $query->whereIn(
                $model->qualifyColumn('store_id'),
                StoreAssignment::query()->withoutGlobalScope(AssigneeScope::class)
                    ->where('assignee_user_id', $employeeId)
                    ->where('is_active', true)
                    ->select('store_id'),
            );
        }

        if (in_array('assignee_user_id', $columns, true)) {
            return $query->where($model->qualifyColumn('assignee_user_id'), $employeeId);
        }

        if ($table === 'users') {
            return $query->whereKey($employeeId);
        }

        $assignedStoreIds = StoreAssignment::query()->withoutGlobalScope(AssigneeScope::class)
            ->where('assignee_user_id', $employeeId)
            ->where('is_active', true)
            ->select('store_id');

        if ($table === 'stores') {
            return $query->whereIn($model->qualifyColumn('id'), $assignedStoreIds);
        }

        if ($table === 'google_ads_accounts') {
            return $query->where('google_ads_accounts.user_id', $employeeId);
        }

        if ($table === 'google_ads_campaigns') {
            return $query->whereHas('account', fn (Builder $accounts): Builder => $accounts->where('google_ads_accounts.user_id', $employeeId));
        }

        if ($table === 'ad_costs') {
            return $query->where(function (Builder $costs) use ($employeeId): void {
                $costs->whereHas('campaign.account', fn (Builder $accounts): Builder => $accounts->where('google_ads_accounts.user_id', $employeeId))
                    ->orWhere(fn (Builder $manual): Builder => $manual->whereNull('google_ads_campaign_id')->where('ad_costs.user_id', $employeeId));
            });
        }

        if (in_array('store_id', $columns, true)) {
            return $query->whereIn($model->qualifyColumn('store_id'), $assignedStoreIds);
        }

        if ($table === 'affiliate_networks') {
            return $query->whereHas('stores', fn (Builder $stores): Builder => $stores
                ->whereIn('stores.id', $assignedStoreIds));
        }

        /** Records without a Store relationship are filtered by their creator. */
        if (in_array('user_id', $columns, true)) {
            return $query->where($model->qualifyColumn('user_id'), $employeeId);
        }

        return $query->whereRaw('1 = 0');
    }
}
