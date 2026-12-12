<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Concerns\ClosesFinanceMonths;
use App\Models\AffiliateNetwork;
use App\Models\AppSetting;
use App\Models\Store;
use App\Services\FinanceMonthService;
use App\Services\StoreMetricsService;
use App\Support\CsvDownload;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Reports extends Page
{
    use ChecksSidebarPermission;
    use ClosesFinanceMonths;

    protected static ?string $permissionKey = 'reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Báo cáo';

    protected static ?string $title = 'Báo cáo tổng hợp';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.reports';

    #[Url(except: '')]
    public ?string $storeId = null;

    #[Url(except: '')]
    public ?string $networkId = null;

    #[Url(except: 1)]
    public int $storePage = 1;

    public function updatedStoreId(): void
    {
        $this->storePage = 1;
    }

    public function updatedNetworkId(): void
    {
        $this->storePage = 1;

        if (blank($this->storeId)) {
            return;
        }

        $belongs = Store::query()
            ->whereKey($this->storeId)
            ->when(filled($this->networkId), fn ($query) => $query->where('affiliate_network_id', $this->networkId))
            ->exists();

        if (! $belongs) {
            $this->storeId = null;
        }
    }

    public function gotoStorePage(int $page): void
    {
        $this->storePage = max(1, $page);
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->financeMonthActions(),
            Action::make('export')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->downloadCsv()),
        ];
    }

    private function downloadCsv(): StreamedResponse
    {
        $data = $this->getViewData();
        $totals = $data['totals'];

        return CsvDownload::streamSections('bao-cao.csv', [
            [
                'title' => 'Tổng quan',
                'headers' => ['Tổng hoa hồng', 'Đã thanh toán', 'Chưa thanh toán', 'Chi phí Ads'],
                'rows' => [[
                    Money::usd($totals['commissions']),
                    Money::usd($totals['paid']),
                    Money::usd($totals['unpaid']),
                    Money::usd($totals['ads']),
                ]],
            ],
            [
                'title' => 'Theo tháng',
                'headers' => ['Tháng', 'Hoa hồng', 'Chi phí Ads', 'Đã nhận', 'LN tạm tính'],
                'rows' => collect($data['monthly'])->map(fn (array $row, string $month): array => [
                    $month,
                    Money::usd($row['commissions']),
                    Money::usd($row['ads']),
                    Money::usd($row['payments']),
                    Money::usd($row['profit']),
                ])->values()->push([
                    'Tổng',
                    Money::usd($data['monthlyTotals']['commissions']),
                    Money::usd($data['monthlyTotals']['ads']),
                    Money::usd($data['monthlyTotals']['payments']),
                    Money::usd($data['monthlyTotals']['profit']),
                ])->all(),
            ],
            [
                'title' => 'Chi tiết theo Store',
                'headers' => ['Store', 'Hoa hồng', 'Đã nhận', 'Còn lại', 'Chi phí Ads', 'LN tạm tính', 'ROI'],
                'rows' => collect($data['stores'])->map(fn (array $row): array => [
                    $row['store']->name,
                    Money::usd($row['commissions_usd']),
                    Money::usd($row['payments_usd']),
                    Money::usd($row['unpaid_usd']),
                    Money::usd($row['ads_usd']),
                    Money::usd($row['estimated_profit']),
                    $row['estimated_roi'] === null ? '—' : $row['estimated_roi'].'%',
                ])->push([
                    'Tổng',
                    Money::usd($data['storeTotals']['commissions_usd']),
                    Money::usd($data['storeTotals']['payments_usd']),
                    Money::usd($data['storeTotals']['unpaid_usd']),
                    Money::usd($data['storeTotals']['ads_usd']),
                    Money::usd($data['storeTotals']['estimated_profit']),
                    $data['storeTotals']['estimated_roi'] === null ? '—' : $data['storeTotals']['estimated_roi'].'%',
                ])->all(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $metrics = app(StoreMetricsService::class);
        $storeIds = $this->filteredStoreIds();
        $monthly = $metrics->monthlyTrend(8, $storeIds);
        $stores = $metrics->forAllStores(storeIds: $storeIds)
            ->map(function (array $row): array {
                $row['estimated_profit'] = $row['recognized_profit'];
                $row['estimated_roi'] = $row['recognized_roi'];

                return $row;
            })
            ->sortByDesc('estimated_profit')
            ->values();
        $storeAds = (float) $stores->sum('ads_usd');
        $storeProfit = (float) $stores->sum('estimated_profit');
        $storeDetail = $this->storeDetailPage($stores);

        return [
            'storeOptions' => Store::query()
                ->when(filled($this->networkId), fn ($query) => $query->where('affiliate_network_id', $this->networkId))
                ->orderBy('name')
                ->pluck('name', 'id'),
            'networkOptions' => AffiliateNetwork::query()->orderBy('name')->pluck('name', 'id'),
            'totals' => $metrics->dashboardTotals(storeIds: $storeIds),
            'monthly' => $monthly,
            'monthlyTotals' => [
                'commissions' => round((float) collect($monthly)->sum('commissions'), 2),
                'ads' => round((float) collect($monthly)->sum('ads'), 2),
                'payments' => round((float) collect($monthly)->sum('payments'), 2),
                'profit' => round((float) collect($monthly)->sum('profit'), 2),
            ],
            'stores' => $stores,
            'storeRows' => $storeDetail['rows'],
            'storePage' => $storeDetail['page'],
            'storeLastPage' => $storeDetail['lastPage'],
            'storePageNumbers' => $storeDetail['numbers'],
            'storeTotals' => [
                'commissions_usd' => round((float) $stores->sum('commissions_usd'), 2),
                'payments_usd' => round((float) $stores->sum('payments_usd'), 2),
                'unpaid_usd' => round((float) $stores->sum('unpaid_usd'), 2),
                'ads_usd' => round($storeAds, 2),
                'estimated_profit' => round($storeProfit, 2),
                'estimated_roi' => $storeAds > 0 ? round(($storeProfit / $storeAds) * 100, 2) : null,
            ],
            'closedMonths' => app(FinanceMonthService::class)->closedMonthList(),
        ];
    }

    /**
     * @return list<int>|null
     */
    private function filteredStoreIds(): ?array
    {
        if (blank($this->storeId) && blank($this->networkId)) {
            return null;
        }

        return Store::query()
            ->when(filled($this->storeId), fn ($query) => $query->whereKey($this->storeId))
            ->when(filled($this->networkId), fn ($query) => $query->where('affiliate_network_id', $this->networkId))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $stores
     * @return array{rows: Collection<int, array<string, mixed>>, page: int, lastPage: int, numbers: list<int>}
     */
    private function storeDetailPage(Collection $stores): array
    {
        $perPage = request()->cookie('aff_viewport') === 'mobile'
            ? 20
            : AppSetting::tableRecordsPerPage();
        $lastPage = max(1, (int) ceil($stores->count() / $perPage));
        $page = min(max(1, $this->storePage), $lastPage);
        $start = max(1, $page - 2);
        $end = min($lastPage, $start + 4);
        $start = max(1, $end - 4);

        return [
            'rows' => $stores->forPage($page, $perPage)->values(),
            'page' => $page,
            'lastPage' => $lastPage,
            'numbers' => $lastPage > 1 ? range($start, $end) : [],
        ];
    }
}
