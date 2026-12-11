<?php

namespace App\Providers;

use App\Filament\EmployeeFilteredTable;
use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\StoreEvaluation;
use App\Filament\Resources\AdCostResource\Pages\ListAdCosts;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Filament\Resources\GoogleAdsCampaignResource\Pages\ListGoogleAdsCampaigns;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Filament\Resources\WorkScheduleResource\Pages\ListWorkSchedules;
use App\Services\AdsReportMailbox;
use App\Services\CurrencyConverter;
use App\Services\DataImportService;
use App\Services\GmailAdsReportMailbox;
use App\Support\Tenancy;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AdsReportMailbox::class, GmailAdsReportMailbox::class);
        $this->app->scoped(CurrencyConverter::class);
        $this->app->scoped(DataImportService::class);
        $this->app->bind(Table::class, EmployeeFilteredTable::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        date_default_timezone_set((string) config('app.timezone'));
        Carbon::setLocale(config('app.locale'));

        Event::listen('eloquent.creating: *', function (string $event, array $payload): void {
            $record = $payload[0] ?? null;

            if (! $record instanceof Model || ! Schema::connection($record->getConnectionName())->hasColumn($record->getTable(), 'created_by')) {
                return;
            }

            $record->setAttribute('created_by', Tenancy::id());
        });

        Event::listen('eloquent.updating: *', function (string $event, array $payload): void {
            $record = $payload[0] ?? null;

            if ($record instanceof Model && $record->isDirty('created_by')) {
                $record->setAttribute('created_by', $record->getRawOriginal('created_by'));
            }
        });

        Event::listen('eloquent.saving: *', function (string $event, array $payload): void {
            if (($payload[0] ?? null) instanceof Model) {
                app(DataImportService::class)->beforeSave($payload[0]);
            }
        });

        Event::listen('eloquent.saved: *', function (string $event, array $payload): void {
            if (($payload[0] ?? null) instanceof Model) {
                app(DataImportService::class)->afterSave($payload[0]);
            }
        });

        Table::configureUsing(function (Table $table): void {
            $onMobile = request()->cookie('aff_viewport') === 'mobile';

            $table
                ->paginationPageOptions($onMobile ? [20] : [10, 25, 50, 100])
                ->defaultPaginationPageOption($onMobile ? 20 : 50)
                ->deferFilters(false)
                ->stackedOnMobile();

            $table->modifyUngroupedRecordActionsUsing(function (Action $action): void {
                $action->iconButton()->tooltip(fn (Action $action) => $action->getLabel());
            });
        });

        Select::configureUsing(function (Select $component): void {
            $component->native(false);
        });

        SelectFilter::configureUsing(function (SelectFilter $filter): void {
            $filter->native(false);
        });

        DatePicker::configureUsing(function (DatePicker $component): void {
            $component
                ->native(false)
                ->displayFormat('d/m/Y')
                ->format('Y-m-d')
                ->placeholder('dd/mm/yyyy');
        });

        DateTimePicker::configureUsing(function (DateTimePicker $component): void {
            $component
                ->native(false)
                ->displayFormat('d/m/Y H:i')
                ->timezone((string) config('app.timezone'))
                ->placeholder('dd/mm/yyyy');
        });

        Lang::load('filament-tables', 'table', 'vi');
        Lang::addLines([
            'table.columns.icon.boolean.true' => 'Có',
            'table.columns.icon.boolean.false' => 'Không',
        ], 'vi', 'filament-tables');

        $locale = app()->getLocale();
        Lang::load('filament-tables', 'table', $locale);
        Lang::addLines([
            'table.summary.heading' => 'Tổng số',
            'table.summary.subheadings.page' => 'Trang này',
            'table.summary.subheadings.all' => 'Tất cả trang',
        ], $locale, 'filament-tables');

        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_SEARCH_BEFORE,
            fn (): View => view('filament.tables.period-filter'),
            scopes: [
                ProfitLoss::class,
                StoreEvaluation::class,
                ListAdCosts::class,
                ListCommissions::class,
                ListGoogleAdsCampaigns::class,
                ListPayments::class,
                ListWorkSchedules::class,
            ],
        );
    }
}
