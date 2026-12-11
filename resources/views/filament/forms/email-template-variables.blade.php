@php
    $variables = [
        ['{{store_name}}', 'Tên Store.'],
        ['{{total_commission}}', 'Tổng hoa hồng của Store, không tính hoa hồng bị từ chối. Đơn vị USD.'],
        ['{{paid_amount}}', 'Tổng số tiền đã nhận của Store. Đơn vị USD.'],
        ['{{unpaid_amount}}', 'Số tiền còn chưa nhận, bằng tổng hoa hồng trừ số tiền đã nhận. Đơn vị USD.'],
        ['{{next_payment_date}}', 'Ngày thanh toán dự kiến, dạng ngày/tháng/năm. Store chưa có ngày này thì hiện N/A.'],
        ['{{payment_term_days}}', 'Số ngày Net, tức kỳ hạn thanh toán. Store chưa khai thì dùng 30.'],
        ['{{email_account}}', 'Email đăng nhập của Store. Chưa có thì hiện N/A.'],
        ['{{name_account}}', 'Tài khoản đăng nhập của Store. Chưa có thì hiện N/A.'],
    ];
@endphp

<dl class="text-sm" style="display: grid; gap: 0.85rem; margin: 0;">
    @foreach ($variables as [$token, $meaning])
        <div>
            <dt style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700;">{{ $token }}</dt>
            <dd style="margin: 0.15rem 0 0; color: #64748b;">{{ $meaning }}</dd>
        </div>
    @endforeach
</dl>
