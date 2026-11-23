<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Cần xử lý ngay</x-slot>
        <x-slot name="description">Các Store đang lỗ Ads, chưa có đơn hoặc brand chậm thanh toán.</x-slot>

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
                            <span class="text-sm text-slate-700">{{ $alert['title'] }}</span>
                        </div>
                        <a href="{{ \App\Filament\Resources\StoreResource::getUrl('edit', ['record' => $alert['store']]) }}">
                            Mở Store
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
