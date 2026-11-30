@php
    try {
        $snapshot = app(\App\Services\HeaderNotificationService::class)->snapshot();
    } catch (\Throwable $exception) {
        report($exception);
        $snapshot = ['total' => 0, 'groups' => []];
    }
@endphp

<x-filament::dropdown placement="bottom-end" width="md" max-height="28rem" teleport="true">
    <x-slot name="trigger">
        <button
            type="button"
            class="aff-notif__button"
            title="Thông báo"
            aria-label="Thông báo ({{ $snapshot['total'] }})"
        >
            <x-filament::icon icon="heroicon-o-bell" class="aff-notif__icon" />
            @if ($snapshot['total'] > 0)
                <span class="aff-notif__badge">{{ $snapshot['total'] > 99 ? '99+' : $snapshot['total'] }}</span>
            @endif
        </button>
    </x-slot>

    <div class="aff-notif__header">
        <strong>Thông báo</strong>
        <span>{{ $snapshot['total'] }} cảnh báo</span>
    </div>

    @if (count($snapshot['groups']) === 0)
        <p class="aff-notif__empty">Không có cảnh báo nào.</p>
    @else
        <ul class="aff-notif__list">
            @foreach ($snapshot['groups'] as $group)
                <li class="aff-notif__group aff-notif__group--{{ $group['severity'] }}">
                    <div class="aff-notif__group-head">
                        <span class="aff-notif__condition">{{ $group['condition'] }}</span>
                        <span class="aff-notif__count">{{ $group['count'] }}</span>
                    </div>
                    <p class="aff-notif__message">{{ $group['message'] }}</p>
                    @foreach ($group['items'] as $item)
                        <div class="aff-notif__item">
                            <div class="aff-notif__item-body">
                                <strong>{{ $item['label'] }}</strong>
                                <span class="aff-notif__item-detail">{{ $item['detail'] }}</span>
                                @if (! empty($item['time']))
                                    <span class="aff-notif__item-time">{{ $item['time'] }}</span>
                                @endif
                            </div>
                            @if ($item['url'])
                                <a href="{{ $item['url'] }}">Mở</a>
                            @endif
                        </div>
                    @endforeach
                    @if ($group['url'])
                        <a class="aff-notif__more" href="{{ $group['url'] }}">Xem tất cả</a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::dropdown>
