<?php

namespace App\Providers;

use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\StoreEvaluation;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Services\AdsReportMailbox;
use App\Services\GmailAdsReportMailbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AdsReportMailbox::class, GmailAdsReportMailbox::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));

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
                ->placeholder('dd/mm/yyyy');
        });

        Lang::addLines([
            'table.columns.icon.boolean.true' => 'Có',
            'table.columns.icon.boolean.false' => 'Không',
        ], 'vi', 'filament-tables');

        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_SEARCH_BEFORE,
            fn (): View => view('filament.tables.period-filter'),
            scopes: [
                ProfitLoss::class,
                StoreEvaluation::class,
                ListCommissions::class,
            ],
        );
    }
}
