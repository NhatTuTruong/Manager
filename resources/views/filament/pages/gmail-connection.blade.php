<x-filament-panels::page>
    @if ($accounts->isEmpty())
        <div class="aff-mailbox-empty">
            <div class="aff-mailbox-empty__icon">@</div>
            <h3>Chưa có hộp thư Gmail</h3>
            <p>Thêm hộp thư để gửi email nhắc thanh toán từ Gmail của bạn.</p>
        </div>
    @else
        <div class="aff-mailbox-list">
            @foreach ($accounts as $account)
                <article class="aff-mailbox-card">
                    <div class="aff-mailbox-card__avatar">{{ strtoupper(substr($account->email, 0, 1)) }}</div>
                    <div class="aff-mailbox-card__body">
                        <div class="aff-mailbox-card__title">
                            <strong>{{ $account->email }}</strong>
                            @if ($account->is_default)
                                <span class="aff-mailbox-pill aff-mailbox-pill--default">Mặc định</span>
                            @endif
                            @if ($account->is_active && filled($account->app_password))
                                <span class="aff-mailbox-pill aff-mailbox-pill--ok">Sẵn sàng</span>
                            @else
                                <span class="aff-mailbox-pill aff-mailbox-pill--warn">Thiếu mật khẩu</span>
                            @endif
                        </div>
                        <div class="aff-mailbox-card__meta">
                            <span>{{ $account->name ?: '—' }}</span>
                            <span>Lưu {{ optional($account->connected_at)?->format('d/m/Y H:i') ?? '—' }}</span>
                            <span>Gửi gần nhất {{ optional($account->last_used_at)?->format('d/m/Y H:i') ?? '—' }}</span>
                        </div>
                        @if ($account->last_error)
                            <p class="aff-mailbox-card__error">{{ $account->last_error }}</p>
                        @endif
                    </div>
                    <div class="aff-mailbox-card__actions">
                        @unless ($account->is_default)
                            <x-filament::button size="sm" color="gray" wire:click="makeDefault({{ $account->id }})">
                                Đặt mặc định
                            </x-filament::button>
                        @endunless
                        <x-filament::button size="sm" color="danger" outlined wire:click="disconnect({{ $account->id }})" wire:confirm="Xóa hộp thư Gmail này?">
                            Xóa
                        </x-filament::button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
