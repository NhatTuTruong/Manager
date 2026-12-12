<x-filament-panels::page>
    <div class="aff-period-filter">
        <select aria-label="Store" wire:model.live="storeId" class="aff-period-filter__input">
            <option value="">Tất cả Store</option>
            @foreach ($storeOptions as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
        <select aria-label="Network" wire:model.live="networkId" class="aff-period-filter__input">
            <option value="">Tất cả Network</option>
            @foreach ($networkOptions as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </div>

    <div class="aff-report-grid">
        @foreach ([
            ['Tổng hoa hồng', $totals['commissions']],
            ['Đã thanh toán', $totals['paid']],
            ['Chưa thanh toán', $totals['unpaid']],
            ['Chi phí Ads', $totals['ads']],
        ] as [$label, $value])
            <div class="aff-report-card">
                <span>{{ $label }}</span>
                <strong>{{ \App\Support\Money::usd($value) }}</strong>
            </div>
        @endforeach
    </div>

    <div class="aff-report-table">
        <h3>Theo tháng</h3>
        <table>
            <thead>
                <tr>
                    <th>Tháng</th>
                    <th>Hoa hồng</th>
                    <th>Chi phí Ads</th>
                    <th>Đã nhận</th>
                    <th>LN tạm tính</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($monthly as $month => $row)
                    <tr>
                        <td data-label="Tháng">
                            {{ $month }}
                            @if (in_array($month, $closedMonths ?? [], true))
                                <span>Đã chốt</span>
                            @endif
                        </td>
                        <td data-label="Hoa hồng">{{ \App\Support\Money::usd($row['commissions']) }}</td>
                        <td data-label="Chi phí Ads">{{ \App\Support\Money::usd($row['ads']) }}</td>
                        <td data-label="Đã nhận">{{ \App\Support\Money::usd($row['payments']) }}</td>
                        <td data-label="LN tạm tính">{{ \App\Support\Money::usd($row['profit']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th data-label="Tháng">Tổng</th>
                    <th data-label="Hoa hồng">{{ \App\Support\Money::usd($monthlyTotals['commissions']) }}</th>
                    <th data-label="Chi phí Ads">{{ \App\Support\Money::usd($monthlyTotals['ads']) }}</th>
                    <th data-label="Đã nhận">{{ \App\Support\Money::usd($monthlyTotals['payments']) }}</th>
                    <th data-label="LN tạm tính">{{ \App\Support\Money::usd($monthlyTotals['profit']) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="aff-report-table">
        <h3>Chi tiết theo Store</h3>
        <table>
            <thead>
                <tr>
                    <th>Store</th>
                    <th>Hoa hồng</th>
                    <th>Đã nhận</th>
                    <th>Còn lại</th>
                    <th>Chi phí Ads</th>
                    <th>LN tạm tính</th>
                    <th>ROI</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($storeRows as $row)
                    <tr data-store-id="{{ $row['store']->id }}">
                        <td data-label="Store" @if (mb_strlen($row['store']->name) > 25) title="{{ $row['store']->name }}" @endif>{{ \App\Support\StoreNameDisplay::shorten($row['store']->name) }}</td>
                        <td data-label="Hoa hồng">{{ \App\Support\Money::usd($row['commissions_usd']) }}</td>
                        <td data-label="Đã nhận">{{ \App\Support\Money::usd($row['payments_usd']) }}</td>
                        <td data-label="Còn lại">{{ \App\Support\Money::usd($row['unpaid_usd']) }}</td>
                        <td data-label="Chi phí Ads">{{ \App\Support\Money::usd($row['ads_usd']) }}</td>
                        <td data-label="LN tạm tính">{{ \App\Support\Money::usd($row['estimated_profit']) }}</td>
                        <td data-label="ROI">{{ $row['estimated_roi'] === null ? '—' : $row['estimated_roi'].'%' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th data-label="Store">Tổng</th>
                    <th data-label="Hoa hồng">{{ \App\Support\Money::usd($storeTotals['commissions_usd']) }}</th>
                    <th data-label="Đã nhận">{{ \App\Support\Money::usd($storeTotals['payments_usd']) }}</th>
                    <th data-label="Còn lại">{{ \App\Support\Money::usd($storeTotals['unpaid_usd']) }}</th>
                    <th data-label="Chi phí Ads">{{ \App\Support\Money::usd($storeTotals['ads_usd']) }}</th>
                    <th data-label="LN tạm tính">{{ \App\Support\Money::usd($storeTotals['estimated_profit']) }}</th>
                    <th data-label="ROI">{{ $storeTotals['estimated_roi'] === null ? '—' : $storeTotals['estimated_roi'].'%' }}</th>
                </tr>
            </tfoot>
        </table>
        @if ($storeLastPage > 1)
            <div class="aff-report-pager">
                <button type="button" wire:click="gotoStorePage({{ max(1, $storePage - 1) }})" @disabled($storePage === 1)>Trước</button>
                @foreach ($storePageNumbers as $number)
                    <button type="button" wire:click="gotoStorePage({{ $number }})" @class(['is-current' => $number === $storePage])>{{ $number }}</button>
                @endforeach
                <button type="button" wire:click="gotoStorePage({{ min($storeLastPage, $storePage + 1) }})" @disabled($storePage === $storeLastPage)>Sau</button>
            </div>
        @endif
    </div>
</x-filament-panels::page>
