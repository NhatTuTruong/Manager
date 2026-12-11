<div class="aff-pay-comm">
    @if (! $ready)
        <p class="aff-pay-comm__empty">
            {{ $reason === 'month'
                ? 'Chọn tháng thanh toán để xem hoa hồng đã duyệt.'
                : 'Chọn Store để xem hoa hồng đã duyệt.' }}
        </p>
    @elseif ($payableCount === 0)
        <p class="aff-pay-comm__empty">Không có hoa hồng đã duyệt trong các tháng đã chọn.</p>
    @else
        <div class="aff-pay-comm__bar">
            <p>Đã chọn {{ $selectedCount }}/{{ $payableCount }} · Tổng {{ $selectedTotal }}</p>
            <div class="aff-pay-comm__actions">
                <button type="button" wire:click="selectAllPaymentCommissions" wire:loading.attr="disabled">Chọn tất cả</button>
                <button type="button" wire:click="clearPaymentCommissions" wire:loading.attr="disabled" @disabled($selectedCount === 0)>Bỏ chọn</button>
            </div>
        </div>

        <ul class="aff-pay-comm__list">
            @foreach ($commissions as $commission)
                @php
                    $checked = in_array((int) $commission->id, $selectedIds, true);
                    $codes = \App\Models\Commission::normalizeOrderReferences($commission->order_reference);
                @endphp
                <li wire:key="payment-commission-{{ $commission->id }}">
                    <label class="aff-pay-comm__row">
                        <input
                            type="checkbox"
                            wire:key="payment-commission-checkbox-{{ $commission->id }}-{{ $checked ? 'selected' : 'unselected' }}"
                            wire:loading.attr="disabled"
                            @checked($checked)
                            wire:click="togglePaymentCommission({{ $commission->id }})"
                        >
                        <span class="aff-pay-comm__main">
                            <span class="aff-pay-comm__date">{{ $commission->occurred_on?->format('d/m/Y') }}</span>
                            <span class="aff-pay-comm__meta">
                                Tháng {{ $commission->occurred_on?->format('m/Y') }}
                                @if ($commission->order_count)
                                    · {{ $commission->order_count }} đơn
                                @endif
                                @if ($codes !== [])
                                    · {{ implode(', ', $codes) }}
                                @endif
                            </span>
                        </span>
                        <span class="aff-pay-comm__side">
                            <span class="aff-pay-comm__amount">{{ number_format((float) $commission->amount, 2) }} {{ $commission->currency }}</span>
                            <span class="aff-pay-comm__status">{{ $commission->status?->getLabel() }}</span>
                        </span>
                    </label>
                </li>
            @endforeach
        </ul>

        @if ($lastPage > 1)
            <div class="aff-pay-comm__pager">
                <button type="button" wire:click="setPaymentCommissionPage({{ $page - 1 }})" @disabled($page <= 1)>Trước</button>
                <span>Trang {{ $page }}/{{ $lastPage }}</span>
                <button type="button" wire:click="setPaymentCommissionPage({{ $page + 1 }})" @disabled($page >= $lastPage)>Sau</button>
            </div>
        @endif
    @endif
</div>
