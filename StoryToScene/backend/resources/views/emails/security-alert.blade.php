<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Thông báo bảo mật') }}</title>
</head>
<body>
    <p>{{ __('Xin chào,') }}</p>
    <p>{{ $alertMessage }}</p>
    <p>{{ __('Nếu bạn không thực hiện thao tác này, hãy đổi mật khẩu và liên hệ bộ phận hỗ trợ.') }}</p>
</body>
</html>
