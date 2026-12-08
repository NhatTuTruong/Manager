@php
    $livewire ??= null;
@endphp

<x-filament-panels::layout.base :livewire="$livewire">
    <div class="aff-login">
        <aside class="aff-login__hero">
            <div class="aff-login__kicker">{{ config('app.name') }}</div>
            <h2>Hệ thống quản trị Affiliate all-in-one</h2>
            <p>Theo dõi Store nào đang kiếm tiền, Store nào đang lỗ Ads, và brand nào chưa thanh toán hoa hồng.</p>
            <div class="aff-login__metrics">
                <div class="aff-login__metric">
                    <span>Store</span>
                    <strong>Tập trung</strong>
                </div>
                <div class="aff-login__metric">
                    <span>Tài chính</span>
                    <strong>Hoa hồng</strong>
                </div>
                <div class="aff-login__metric">
                    <span>Ads</span>
                    <strong>Doanh thu</strong>
                </div>
            </div>
        </aside>
        <section class="aff-login__panel">
            {{ $slot }}
        </section>
    </div>
</x-filament-panels::layout.base>
