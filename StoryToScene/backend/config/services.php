<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
        'fallback_models' => array_values(array_filter(array_map(
            static fn (string $m): string => trim($m),
            explode(',', (string) env('GEMINI_FALLBACK_MODELS', 'gemini-3.1-flash-lite,gemini-3.5-flash-lite,gemini-3.6-flash'))
        ))),
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

    'image' => [
        'provider' => env('IMAGE_AI_PROVIDER', 'cloudflare'),
    ],

    'cloudflare' => [
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
        'image_model' => env('CLOUDFLARE_IMAGE_MODEL'),
    ],

    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        'tts_model' => env('ELEVENLABS_TTS_MODEL'),
        'output_format' => env('ELEVENLABS_OUTPUT_FORMAT'),
    ],

    'resona' => [
        'base_url' => env('RESONA_API_URL', 'https://resona.live'),
        'api_key' => env('RESONA_API_KEY'),
        'default_language' => env('RESONA_DEFAULT_LANGUAGE', 'vi'),
    ],

    'heygen' => [
        'api_key' => env('HEYGEN_API_KEY'),
        'base_url' => env('HEYGEN_BASE_URL', 'https://api.heygen.com'),
    ],
    'vietqr' => [
        'bank_id' => env('VIETQR_BANK_ID', 'MB'), // Mã ngân hàng NAPAS: MB
        'bank_name' => env('VIETQR_BANK_NAME', 'MB Bank'),
        'account_no' => env('VIETQR_ACCOUNT_NO'),
        'account_name' => env('VIETQR_ACCOUNT_NAME'),
        'template' => env('VIETQR_TEMPLATE', 'compact2'),
        'webhook_api_key' => env('VIETQR_WEBHOOK_API_KEY'),
        'webhook_hmac_secret' => env('VIETQR_WEBHOOK_HMAC_SECRET'),
        'webhook_allowed_ips' => env('VIETQR_WEBHOOK_ALLOWED_IPS', ''),
        'order_prefix' => env('VIETQR_ORDER_PREFIX', 'STS'),
        'order_ttl_minutes' => (int) env('VIETQR_ORDER_TTL_MINUTES', 15),
    ],
    'json2video' => [
        'key' => env('JSON2VIDEO_API_KEY'),
        'base_url' => env('JSON2VIDEO_BASE_URL', 'https://api.json2video.com/v2'),
    ],

    'huggingface' => [
        'api_token' => env('HUGGINGFACE_API_TOKEN', env('HF_TOKEN')),
        'wan_space_url' => env('HUGGINGFACE_WAN_SPACE_URL', 'https://saravutw-wan2-2-i2v-lightning-4-8step-custom.hf.space'),
        'wan_fallback_space_urls' => array_values(array_filter(array_map(
            static fn (string $url): string => rtrim(trim($url), '/'),
            explode(',', (string) env(
                'HUGGINGFACE_WAN_FALLBACK_SPACES',
                'https://ast-1320-wan-2-2-14b-image-to-video-lightning.hf.space,https://prashant-ai-ml-wan-2-2-pro-superb.hf.space'
            ))
        ))),
        'wan_inference_url' => env('HUGGINGFACE_WAN_INFERENCE_URL', 'https://router.huggingface.co/hf-inference/models/Wan-AI/Wan2.1-I2V-14B-480P'),
        'driver' => env('HUGGINGFACE_I2V_DRIVER', 'space'),
    ],

    'kie' => [
        'key' => env('KIE_API_KEY'),
        'base_url' => env('KIE_BASE_URL', 'https://api.kie.ai'),
        'upload_base_url' => env('KIE_UPLOAD_BASE_URL', 'https://kieai.redpandaai.co'),
        'image_model' => env('KIE_IMAGE_MODEL', 'nano-banana-3'),
        'image_resolution_standard' => env('KIE_IMAGE_RESOLUTION_STANDARD', '1K'),
        'image_resolution_premium' => env('KIE_IMAGE_RESOLUTION_PREMIUM', '2K'),
        'video_model' => env('KIE_VIDEO_MODEL', 'google/gemini-omni-flash-1-2'),
        'video_resolution' => env('KIE_VIDEO_RESOLUTION', '360p'),
    ],
];
