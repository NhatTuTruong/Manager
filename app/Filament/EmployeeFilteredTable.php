<?php

namespace App\Filament;

use App\Models\StoreAssignment;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class EmployeeFilteredTable extends Table
{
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

    public function columns(array $components): static
    {
        if ($this->viewerIsAdmin()) {
            $components = array_values(array_filter($components, fn ($component): bool => ! ($component instanceof \Filament\Tables\Columns\Column && $component->getName() === 'assignee.name')));
        }

        parent::columns($components);

        return $this->pushColumns([
            \Filament\Tables\Columns\TextColumn::make('record_creator_name')
                ->label('Người tạo')
                ->state(function (\Illuminate\Database\Eloquent\Model $record): ?string {
                    $id = $record->getAttribute('created_by');

                    return $id === null ? null : User::query()->whereKey($id)->value('name');
                })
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
            \Filament\Tables\Columns\TextColumn::make('workspace_employee_names')
                ->label('Nhân viên')
                ->visible(fn (): bool => $this->viewerIsAdmin())
                ->state(function (\Illuminate\Database\Eloquent\Model $record): array {
                    $names = $this->employeeNamesQuery($record);
                    $names->crossJoin($record->getTable())
                        ->where($record->qualifyColumn($record->getKeyName()), $record->getKey());

                    return $names->distinct()->orderBy('employee_names.name')->pluck('employee_names.name')->all();
                })
                ->listWithLineBreaks()
                ->placeholder('—')
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    $names = $this->employeeNamesQuery($query->getModel())
                        ->selectRaw('MIN(employee_names.name)');

                    return $query->orderBy($names, $direction);
                }),
        ]);
    }

    /**
     * Correlated employee-name query shared by display and alphabetical sorting.
     */
    private function employeeNamesQuery(\Illuminate\Database\Eloquent\Model $model): \Illuminate\Database\Query\Builder
    {
        $table = $model->getTable();
        $columns = Schema::connection($model->getConnectionName())->getColumnListing($table);
        $query = $model->getConnection()->table('users as employee_names');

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

        if (in_array('assignee_user_id', $columns, true)) {
            return $query->where($model->qualifyColumn('assignee_user_id'), $employeeId);
        }

        if ($table === 'users') {
            return $query->whereKey($employeeId);
        }

        $assignedStoreIds = StoreAssignment::query()->withoutGlobalScopes()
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
