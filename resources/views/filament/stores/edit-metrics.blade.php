@php
    $grade = $evaluation->value;
@endphp

<span class="aff-store-metrics">
    <span class="aff-eval-badge aff-eval-{{ $grade }}">
        <span class="aff-eval-badge__letter">{{ $evaluation->icon() }}</span>
        <span class="aff-eval-badge__name">{{ str_replace($evaluation->icon().' – ', '', $evaluation->getLabel()) }}</span>
    </span>

    @foreach ($metrics as $metric)
        <span @class([
            'aff-metric',
            'aff-metric--up' => ($metric['tone'] ?? null) === 'up',
            'aff-metric--down' => ($metric['tone'] ?? null) === 'down',
            'aff-metric--warn' => ($metric['tone'] ?? null) === 'warn',
        ])>
            <span class="aff-metric__label">{{ $metric['label'] }}</span>
            <span class="aff-metric__value">{{ $metric['value'] }}</span>
        </span>
    @endforeach
</span>
