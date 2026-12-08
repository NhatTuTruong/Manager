<div class="text-sm">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="padding: 0.35rem 0.75rem 0.35rem 0; text-align: left;">Thông tin</th>
                <th style="padding: 0.35rem 0; text-align: left;">Giá trị</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $label => $value)
                <tr>
                    <td style="padding: 0.3rem 0.75rem 0.3rem 0;">{{ $label }}</td>
                    <td style="padding: 0.3rem 0; font-weight: 600;">{{ $value }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if (filled($note))
        <p style="margin-top: 0.75rem;">{{ $note }}</p>
    @endif
</div>
