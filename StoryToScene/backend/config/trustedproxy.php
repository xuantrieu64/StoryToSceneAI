<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Danh sách IP/CIDR của reverse proxy đáng tin cậy (phân tách bằng dấu phẩy).
    | Mặc định chỉ tin '127.0.0.1' để tránh giả mạo header X-Forwarded-For từ
    | bên ngoài khi kiểm tra IP allowlist cho Webhook thanh toán.
    |
    */
    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1'),
];
