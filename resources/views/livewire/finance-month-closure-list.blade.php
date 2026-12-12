<div>
    @if ($total === 0)
        <p style="margin: 0; color: #64748b;">Chưa có tháng nào đang chốt.</p>
    @else
        <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.875rem;">
            <thead>
                <tr>
                    <th style="padding: 0.5rem 0.75rem; border-bottom: 1px solid #e2e8f0;">Tháng</th>
                    <th style="padding: 0.5rem 0.75rem; border-bottom: 1px solid #e2e8f0;">Ngày chốt</th>
                    <th style="padding: 0.5rem 0.75rem; border-bottom: 1px solid #e2e8f0;">Người chốt</th>
                    <th style="padding: 0.5rem 0.75rem; border-bottom: 1px solid #e2e8f0;"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $closure)
                    <tr wire:key="finance-closure-{{ $closure['month'] }}">
                        <td style="padding: 0.65rem 0.75rem; border-bottom: 1px solid #e2e8f0;">{{ $closure['month_label'] }}</td>
                        <td style="padding: 0.65rem 0.75rem; border-bottom: 1px solid #e2e8f0;">{{ $closure['closed_at_label'] }}</td>
                        <td style="padding: 0.65rem 0.75rem; border-bottom: 1px solid #e2e8f0;">{{ $closure['closed_by_name'] }}</td>
                        <td style="padding: 0.65rem 0.75rem; border-bottom: 1px solid #e2e8f0; text-align: right;">
                            <button
                                type="button"
                                wire:click="reopen('{{ $closure['month'] }}')"
                                style="border: 1px solid #dc2626; background: transparent; color: #dc2626; border-radius: 0.5rem; padding: 0.3rem 0.7rem; font-size: 0.8125rem; cursor: pointer;"
                            >
                                Mở chốt
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($lastPage > 1)
            <div style="display: flex; flex-wrap: wrap; gap: 0.35rem; align-items: center; justify-content: flex-end; margin-top: 0.85rem;">
                <button type="button" wire:click="gotoPage({{ max(1, $page - 1) }})" @disabled($page === 1) style="border: 1px solid #cbd5e1; background: #fff; border-radius: 0.4rem; padding: 0.25rem 0.55rem; cursor: pointer;">Trước</button>
                @foreach ($pageNumbers as $number)
                    <button
                        type="button"
                        wire:click="gotoPage({{ $number }})"
                        style="border: 1px solid {{ $number === $page ? '#4f46e5' : '#cbd5e1' }}; background: {{ $number === $page ? '#eef2ff' : '#fff' }}; border-radius: 0.4rem; min-width: 2rem; padding: 0.25rem 0.45rem; cursor: pointer;"
                    >
                        {{ $number }}
                    </button>
                @endforeach
                <button type="button" wire:click="gotoPage({{ min($lastPage, $page + 1) }})" @disabled($page === $lastPage) style="border: 1px solid #cbd5e1; background: #fff; border-radius: 0.4rem; padding: 0.25rem 0.55rem; cursor: pointer;">Sau</button>
            </div>
        @endif
    @endif
</div>
