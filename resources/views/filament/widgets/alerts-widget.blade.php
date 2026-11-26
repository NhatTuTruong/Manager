<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Cần xử lý ngay</x-slot>
        <x-slot name="description">Cảnh báo vận hành không phụ thuộc bộ lọc thời gian: chi Ads tích lũy, Store đang lỗ, chưa có đơn hoặc chậm thanh toán.</x-slot>

        @if (count($alerts) === 0)
            <p class="text-sm text-slate-500">Không có cảnh báo.</p>
        @else
            <div class="aff-alert-grid">
                @foreach ($alerts as $alert)
                    <div class="aff-alert-item">
                        <div>
                            <span @class([
                                'mr-2 rounded-full px-2 py-0.5 text-xs font-semibold',
                                'bg-red-100 text-red-700' => $alert['color'] === 'danger',
                                'bg-amber-100 text-amber-800' => $alert['color'] === 'warning',
                                'bg-sky-100 text-sky-700' => $alert['color'] === 'info',
                            ])>{{ $alert['store']->name }}</span>
                            @if ($alert['type'] === 'ads_spend_threshold')
                                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="inline-block size-4 align-text-bottom" />
                            @endif
                            <span class="text-sm text-slate-700">{{ $alert['title'] }}</span>
                        </div>
                        @if ($alert['type'] === 'ads_spend_threshold' && \App\Filament\Resources\GoogleAdsCampaignResource::canViewAny())
                            <a href="{{ \App\Filament\Resources\GoogleAdsCampaignResource::getUrl('index', [
                                'filters' => ['store_id' => ['value' => $alert['store']->getKey()]],
                            ]) }}">
                                Kiểm tra campaign
                            </a>
                        @else
                            <a href="{{ \App\Filament\Resources\StoreResource::getUrl('edit', ['record' => $alert['store']]) }}">
                                Mở Store
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
