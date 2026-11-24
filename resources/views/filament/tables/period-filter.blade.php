<div class="aff-period-filter" wire:key="aff-period-filter">
    <label class="aff-period-filter__label">
        <span>Từ ngày</span>
        <input type="text" inputmode="numeric" placeholder="dd/mm/yyyy" wire:model.live.debounce.500ms="dateFrom" class="aff-period-filter__input">
    </label>
    <label class="aff-period-filter__label">
        <span>Đến ngày</span>
        <input type="text" inputmode="numeric" placeholder="dd/mm/yyyy" wire:model.live.debounce.500ms="dateUntil" class="aff-period-filter__input">
    </label>
</div>
