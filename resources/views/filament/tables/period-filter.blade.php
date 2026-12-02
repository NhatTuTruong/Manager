<div class="aff-period-filter flex-wrap" wire:key="aff-period-filter-{{ $this->selectedPeriod }}">
    <select aria-label="Khoảng thời gian" wire:model.live="selectedPeriod" class="aff-period-filter__input">
        <option value="today">Hôm nay</option>
        <option value="yesterday">Hôm qua</option>
        <option value="last_7_days">7 ngày</option>
        <option value="last_14_days">14 ngày</option>
        <option value="last_30_days">30 ngày</option>
        <option value="this_month">Tháng này</option>
        <option value="last_month">Tháng trước</option>
        <option value="all">Tất cả</option>
        <option value="custom">Tùy chỉnh</option>
    </select>

    @if ($this->selectedPeriod === 'custom')
        <div class="aff-period-filter__range" data-aff-period-range wire:ignore>
            <label class="aff-period-filter__label">
                <span>Từ ngày</span>
                <span class="aff-period-filter__date">
                    <input
                        type="text"
                        readonly
                        data-aff-range-from
                        value="{{ $this->dateFrom }}"
                        class="aff-period-filter__input aff-period-filter__input--date"
                        placeholder="dd/mm/yyyy"
                        aria-label="Từ ngày"
                    >
                    <svg class="aff-period-filter__calendar-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M6 2a1 1 0 0 1 1 1v1h6V3a1 1 0 1 1 2 0v1h1a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h1V3a1 1 0 0 1 1-1Zm-3 7v7h14V9H3Z" clip-rule="evenodd"/>
                    </svg>
                </span>
            </label>
            <label class="aff-period-filter__label">
                <span>Đến ngày</span>
                <span class="aff-period-filter__date">
                    <input
                        type="text"
                        readonly
                        data-aff-range-until
                        value="{{ $this->dateUntil }}"
                        class="aff-period-filter__input aff-period-filter__input--date"
                        placeholder="dd/mm/yyyy"
                        aria-label="Đến ngày"
                    >
                    <svg class="aff-period-filter__calendar-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M6 2a1 1 0 0 1 1 1v1h6V3a1 1 0 1 1 2 0v1h1a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h1V3a1 1 0 0 1 1-1Zm-3 7v7h14V9H3Z" clip-rule="evenodd"/>
                    </svg>
                </span>
            </label>
        </div>
    @endif
</div>
