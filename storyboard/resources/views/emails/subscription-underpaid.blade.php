<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Thông báo chuyển khoản thiếu tiền — StoryToScene') }}</title>
</head>
<body style="margin: 0; padding: 30px 15px; background-color: #f4f6f8; font-family: Arial, sans-serif; color: #1e293b;">
    <div style="max-width: 560px; margin: 0 auto; padding: 32px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0;">
        <h2 style="margin: 0 0 16px; text-align: center; color: #dc2626;">StoryToScene AI</h2>
        <p style="margin: 0 0 12px;">{{ __('Xin chào :name,', ['name' => $recipientName]) }}</p>
        <p style="margin: 0 0 16px; line-height: 1.6;">
            {{ __('Hệ thống đã nhận được giao dịch cho đơn hàng :code (gói :plan), tuy nhiên số tiền nhận được chưa đủ nên gói chưa thể kích hoạt tự động.', ['code' => $orderCode, 'plan' => $planName]) }}
        </p>

        <div style="padding: 16px 20px; background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; margin-bottom: 20px;">
            <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Số tiền cần thanh toán') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold;">{{ number_format($expectedAmount, 0, ',', '.') }} đ</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Số tiền đã nhận') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold;">{{ number_format($receivedAmount, 0, ',', '.') }} đ</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #b91c1c;">{{ __('Số tiền còn thiếu') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold; color: #b91c1c;">{{ number_format($shortfallAmount, 0, ',', '.') }} đ</td>
                </tr>
            </table>
        </div>

        <p style="margin: 0 0 12px; font-size: 13px; color: #475569; line-height: 1.6;">
            {{ __('Vui lòng liên hệ bộ phận hỗ trợ kèm mã đơn hàng :code và ảnh chụp biên lai chuyển khoản để được đối soát kích hoạt hoặc hoàn tiền.', ['code' => $orderCode]) }}
        </p>
        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;">
        <p style="margin: 0; text-align: center; font-size: 12px; color: #94a3b8;">© StoryToScene AI</p>
    </div>
</body>
</html>
