<div>
    @if (filled($period ?? null))
        <p style="margin: 0 0 0.75rem; color: #64748b; font-size: 0.875rem;">
            CPC trung bình từng từ khóa từ {{ $period }}.
        </p>
    @endif

    @if (filled($message ?? null))
        <p style="margin: 0 0 0.75rem; font-size: 0.875rem;">{{ $message }}</p>
    @endif

    @if (($keywords ?? []) !== [])
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
                <thead>
                    <tr>
                        <th style="text-align: left; padding: 0.4rem 0.75rem 0.4rem 0; border-bottom: 1px solid #e2e8f0;">Từ khóa</th>
                        <th style="text-align: right; padding: 0.4rem 0.75rem 0.4rem 0; border-bottom: 1px solid #e2e8f0; white-space: nowrap;">Lượt hiển thị</th>
                        <th style="text-align: right; padding: 0.4rem 0.75rem 0.4rem 0; border-bottom: 1px solid #e2e8f0; white-space: nowrap;">Lượt nhấp</th>
                        <th style="text-align: right; padding: 0.4rem 0; border-bottom: 1px solid #e2e8f0; white-space: nowrap;">CPC trung bình</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($keywords as $keyword)
                        <tr>
                            <td style="padding: 0.5rem 0.75rem 0.5rem 0; border-bottom: 1px solid #f1f5f9; vertical-align: top;">
                                <div>{{ $keyword['text'] }}</div>
                                @if (filled($keyword['match_label']) || filled($keyword['ad_group']))
                                    <div style="color: #64748b; font-size: 0.75rem;">
                                        {{ collect([$keyword['match_label'], $keyword['ad_group']])->filter()->implode(' · ') }}
                                    </div>
                                @endif
                            </td>
                            <td style="padding: 0.5rem 0.75rem 0.5rem 0; border-bottom: 1px solid #f1f5f9; text-align: right; white-space: nowrap; vertical-align: top;">
                                {{ $keyword['impressions_label'] }}
                            </td>
                            <td style="padding: 0.5rem 0.75rem 0.5rem 0; border-bottom: 1px solid #f1f5f9; text-align: right; white-space: nowrap; vertical-align: top;">
                                {{ $keyword['clicks_label'] }}
                            </td>
                            <td style="padding: 0.5rem 0; border-bottom: 1px solid #f1f5f9; text-align: right; white-space: nowrap; vertical-align: top;">
                                {{ $keyword['cpc_label'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
