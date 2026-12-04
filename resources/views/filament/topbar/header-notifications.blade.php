@php
    try {
        $snapshot = app(\App\Services\HeaderNotificationService::class)->snapshot();
    } catch (\Throwable $exception) {
        report($exception);
        $snapshot = ['total' => 0, 'unread' => 0, 'groups' => []];
    }
@endphp

<x-filament::dropdown placement="bottom-end" width="md" max-height="min(28rem, calc(100dvh - 5rem))" teleport="true" shift="true">
    <x-slot name="trigger">
        <button
            type="button"
            class="aff-notif__button"
            title="Thông báo"
            aria-label="Thông báo ({{ $snapshot['unread'] }} chưa đọc)"
        >
            <x-filament::icon icon="heroicon-o-bell" class="aff-notif__icon" />
            @if ($snapshot['unread'] > 0)
                <span class="aff-notif__badge">{{ $snapshot['unread'] > 99 ? '99+' : $snapshot['unread'] }}</span>
            @endif
        </button>
    </x-slot>

    <div class="aff-notif__header">
        <div>
            <strong>Thông báo</strong>
            <span>{{ $snapshot['unread'] }} chưa đọc</span>
        </div>
        @if ($snapshot['unread'] > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="aff-notif__mark-all">Đánh dấu tất cả đã đọc</button>
            </form>
        @endif
    </div>

    @if (count($snapshot['groups']) === 0)
        <p class="aff-notif__empty">Không có cảnh báo nào.</p>
    @else
        <ul class="aff-notif__list">
            @foreach ($snapshot['groups'] as $group)
                <li class="aff-notif__group aff-notif__group--{{ $group['severity'] }}">
                    <div class="aff-notif__group-head">
                        <span class="aff-notif__condition">{{ $group['condition'] }}</span>
                        <span class="aff-notif__count">{{ $group['unread'] ?? $group['count'] }}</span>
                    </div>
                    <p class="aff-notif__message">{{ $group['message'] }}</p>
                    @foreach ($group['items'] as $item)
                        <div class="aff-notif__item @if (! empty($item['read'])) aff-notif__item--read @endif">
                            <div class="aff-notif__item-body">
                                <strong>{{ $item['label'] }}</strong>
                                <span class="aff-notif__item-detail">{{ $item['detail'] }}</span>
                                @if (! empty($item['time']))
                                    <span class="aff-notif__item-time">{{ $item['time'] }}</span>
                                @endif
                            </div>
                            <div class="aff-notif__item-actions">
                                @if (! empty($item['read']))
                                    <span class="aff-notif__read-label">Đã đọc</span>
                                @else
                                    <form method="POST" action="{{ route('notifications.read') }}">
                                        @csrf
                                        <input type="hidden" name="fingerprint" value="{{ $item['id'] }}">
                                        <button type="submit" class="aff-notif__read">Đánh dấu đã đọc</button>
                                    </form>
                                @endif
                                @if ($item['url'])
                                    <a href="{{ $item['url'] }}">Mở</a>
                                @endif
                            </div>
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
