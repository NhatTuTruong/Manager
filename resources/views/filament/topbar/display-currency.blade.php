<form method="POST" action="{{ route('display-currency.update') }}" class="aff-topbar-currency">
    @csrf
    <select
        name="currency"
        aria-label="Đơn vị tiền tệ"
        title="Đơn vị tiền tệ"
        class="aff-period-filter__input"
        onchange="this.form.submit()"
    >
        @foreach (\App\Support\DisplayCurrency::OPTIONS as $code => $label)
            <option value="{{ $code }}" @selected(\App\Support\DisplayCurrency::current() === $code)>{{ $label }}</option>
        @endforeach
    </select>
</form>
