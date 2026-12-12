<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Mã xác minh') }}</title>
</head>
<body>
    <p>{{ __('Xin chào,') }}</p>
    <p>{{ __('Mã này dùng để') }} <strong>{{ $purposeLabel }}</strong>:</p>
    <p style="font-size: 28px; font-weight: bold; letter-spacing: 6px">{{ $otp }}</p>
    <p>{{ __('Mã có hiệu lực đến :time.', ['time' => $expiresAt]) }}</p>
    <p>{{ __('Nếu bạn không thực hiện, hãy bỏ qua và đổi mật khẩu.') }}</p>
</body>
</html>
