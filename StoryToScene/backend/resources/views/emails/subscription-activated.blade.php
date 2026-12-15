<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Xác nhận kích hoạt gói StoryToScene') }}</title>
</head>
<body style="margin: 0; padding: 30px 15px; background-color: #f4f6f8; font-family: Arial, sans-serif; color: #1e293b;">
    <div style="max-width: 560px; margin: 0 auto; padding: 32px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0;">
        <h2 style="margin: 0 0 16px; text-align: center; color: #059669;">StoryToScene AI</h2>
        <p style="margin: 0 0 12px;">{{ __('Xin chào :name,', ['name' => $recipientName]) }}</p>
        <p style="margin: 0 0 20px; line-height: 1.6;">
            {{ $isRenewal
                ? __('Đơn hàng :code của bạn đã được thanh toán và gia hạn gói :plan thành công.', ['code' => $orderCode, 'plan' => $planName])
                : __('Đơn hàng :code của bạn đã được thanh toán và kích hoạt gói :plan thành công.', ['code' => $orderCode, 'plan' => $planName]) }}
        </p>

        <div style="padding: 16px 20px; background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px; margin-bottom: 20px;">
            <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Mã đơn hàng') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold;">{{ $orderCode }}</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Gói dịch vụ') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold;">{{ $planName }}</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Số tiền đã nhận') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold;">{{ number_format($receivedAmount, 0, ',', '.') }} đ</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Điểm tạo video được cộng') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold; color: #059669;">+{{ number_format($creditsAdded, 0, ',', '.') }} ({{ __('Tổng điểm gói: :total', ['total' => number_format($totalPlanCredits, 0, ',', '.')]) }})</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #475569;">{{ __('Hiệu lực gói') }}</td>
                    <td style="padding: 6px 0; text-align: right; font-weight: bold;">{{ $startDate }} — {{ $endDate }}</td>
                </tr>
            </table>
        </div>

        <p style="margin: 0 0 12px; font-size: 13px; color: #64748b; line-height: 1.5;">
            {{ __('Cảm ơn bạn đã tin tưởng StoryToScene AI. Chúc bạn sáng tạo thật nhiều video ấn tượng!') }}
        </p>
        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;">
        <p style="margin: 0; text-align: center; font-size: 12px; color: #94a3b8;">© StoryToScene AI</p>
    </div>
</body>
</html>
