<div class="aff-period-filter flex-wrap" wire:key="aff-period-filter">
    <select aria-label="Khoảng thời gian" wire:model.live="selectedPeriod" class="aff-period-filter__input">
        <option value="today">Hôm nay</option>
        <option value="this_month">Tháng này</option>
        <option value="last_month">Tháng trước</option>
        <option value="all">Tất cả</option>
        <option value="custom">Tùy chỉnh</option>
    </select>

    @if ($this->selectedPeriod === 'custom')
        <label class="aff-period-filter__label">
            <span>Từ ngày</span>
            <input type="text" inputmode="numeric" placeholder="dd/mm/yyyy" wire:model.blur.live="dateFrom" class="aff-period-filter__input">
        </label>
        <label class="aff-period-filter__label">
            <span>Đến ngày</span>
            <input type="text" inputmode="numeric" placeholder="dd/mm/yyyy" wire:model.blur.live="dateUntil" class="aff-period-filter__input">
        </label>
    @endif
</div>
