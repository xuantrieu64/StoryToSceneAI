<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Xác minh tài khoản StoryToScene') }}</title>
</head>

<body style="
    margin: 0;
    padding: 30px 15px;
    background-color: #f4f4f7;
    font-family: Arial, sans-serif;
    color: #333333;
">

    <div style="
        max-width: 520px;
        margin: 0 auto;
        padding: 32px;
        background-color: #ffffff;
        border-radius: 12px;
    ">

        <h2 style="text-align: center; color: #7c3aed;">
            StoryToScene
        </h2>

        <h3>{{ __('Xin chào!') }}</h3>

        <p>
            {{ __('Bạn đang thực hiện thao tác') }}
            <strong>{{ $purposeLabel }}</strong>
            {{ __('trên hệ thống StoryToScene.') }}
        </p>

        <p>{{ __('Mã xác minh OTP của bạn:') }}</p>

        <div style="
            margin: 25px 0;
            padding: 20px;
            text-align: center;
            background-color: #f5f3ff;
            border-radius: 8px;
        ">
            <span style="
                font-size: 32px;
                font-weight: bold;
                letter-spacing: 10px;
                color: #7c3aed;
            ">
                {{ $otp }}
            </span>
        </div>

        <p>
            <strong>{{ __('Thời hạn:') }}</strong>
            {{ $expiresAt }}
        </p>

        <p>
            {{ __('Không chia sẻ mã OTP này với bất kỳ ai, kể cả nhân viên hỗ trợ.') }}
        </p>

        <p>
            {{ __('Nếu bạn không thực hiện thao tác này, vui lòng bỏ qua email.') }}
        </p>

        <hr style="border: 0; border-top: 1px solid #eeeeee;">

        <p style="
            text-align: center;
            font-size: 12px;
            color: #888888;
        ">
            © StoryToScene. All rights reserved.
        </p>

    </div>

</body>
</html>
