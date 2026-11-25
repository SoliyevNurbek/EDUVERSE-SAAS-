<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'otp' => [
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        // Kodni API javobida ko'rsatish — FAQAT lokal ishlab chiqish uchun (SMS_DRIVER=log).
        'expose_code' => env('OTP_EXPOSE_CODE', false) && env('APP_ENV') !== 'production',
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'), // log | eskiz
        'eskiz' => [
            'base_url' => env('ESKIZ_BASE_URL', 'https://notify.eskiz.uz'),
            'email' => env('ESKIZ_EMAIL'),
            'password' => env('ESKIZ_PASSWORD'),
            'from' => env('ESKIZ_FROM', '4546'),
        ],
    ],

    'youtube' => [
        'oembed_enabled' => (bool) env('YOUTUBE_OEMBED_ENABLED', true),
    ],

    'payments' => [
        // Hozircha qo'lda tasdiqlash ishlaydi. Click/Payme uchun shartnoma va kalitlar kerak.
        'manual_instructions' => env(
            'PAYMENT_MANUAL_INSTRUCTIONS',
            "To'lovni o'quv markazining kartasiga yoki kassasiga amalga oshiring va izohda chek raqamini yozing. Markaz to'lovni tasdiqlagach, kurs avtomatik ochiladi.",
        ),
        'click' => [
            'enabled' => (bool) env('CLICK_ENABLED', false),
            'service_id' => env('CLICK_SERVICE_ID'),
            'merchant_id' => env('CLICK_MERCHANT_ID'),
            'merchant_user_id' => env('CLICK_MERCHANT_USER_ID'),
            'secret_key' => env('CLICK_SECRET_KEY'),
        ],
        'payme' => [
            'enabled' => (bool) env('PAYME_ENABLED', false),
            'merchant_id' => env('PAYME_MERCHANT_ID'),
            'key' => env('PAYME_KEY'),
            'test_mode' => (bool) env('PAYME_TEST_MODE', true),
        ],
    ],
];
