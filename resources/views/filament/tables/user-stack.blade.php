@php
    $users = is_callable($getState ?? null) ? $getState() : ($state ?? []);
    $users = is_array($users) ? array_values($users) : [];
    $showAvatars = \App\Support\TableUserDisplay::showAvatars();
    $visible = array_slice($users, 0, \App\Support\TableUserDisplay::MAX_AVATARS);
    $extra = array_slice($users, \App\Support\TableUserDisplay::MAX_AVATARS);
@endphp

@if ($users === [])
    <span class="aff-user-stack__empty">—</span>
@elseif (! $showAvatars)
    <span class="aff-user-stack__names" title="{{ collect($users)->pluck('name')->implode(', ') }}">
        {{ collect($users)->pluck('name')->implode(', ') }}
    </span>
@else
    <span class="aff-user-stack" role="list">
        @foreach ($visible as $user)
            <span class="aff-user-stack__item" role="listitem" title="{{ $user['name'] }}">
                @if (! empty($user['avatar_url']))
                    <img src="{{ $user['avatar_url'] }}" alt="{{ $user['name'] }}">
                @else
                    <span class="aff-user-stack__initials" aria-hidden="true">{{ $user['initials'] }}</span>
                @endif
            </span>
        @endforeach
        @if ($extra !== [])
            <span
                class="aff-user-stack__more"
                title="{{ collect($extra)->pluck('name')->implode(PHP_EOL) }}"
            >+{{ count($extra) }}</span>
        @endif
    </span>
@endif
