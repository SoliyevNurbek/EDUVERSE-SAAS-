<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'auth' => [
        // Telefon/SMS orqali kirish (eski usul). Asosiy usul — email+parol va Google.
        'phone_otp_enabled' => (bool) env('AUTH_PHONE_OTP', false),
        'code_ttl_minutes' => (int) env('AUTH_CODE_TTL_MINUTES', 15),
        'max_attempts' => (int) env('AUTH_CODE_MAX_ATTEMPTS', 5),
        // Kodni API javobida ko'rsatish — FAQAT lokal ishlab chiqish uchun (MAIL_MAILER=log).
        'expose_codes' => (bool) env('AUTH_EXPOSE_CODES', env('OTP_EXPOSE_CODE', false)) && env('APP_ENV') !== 'production',
    ],

    'passkeys' => [
        // RP ID — passkey bog'lanadigan domen. Bo'sh bo'lsa FRONTEND_URL hosti (masalan eduverse.uz).
        // Diqqat: keyin o'zgartirilsa, avval yaratilgan passkeylar ishlamay qoladi.
        'rp_id' => env('PASSKEY_RP_ID'),
        // FRONTEND_URL dan tashqari ruxsat etilgan originlar (vergul bilan), masalan staging.
        'extra_origins' => array_filter(explode(',', (string) env('PASSKEY_ORIGINS', ''))),
        'challenge_ttl' => (int) env('PASSKEY_CHALLENGE_TTL', 300),
        'timeout_seconds' => 120,
        'max_per_user' => 10,
    ],

    'notifications' => [
        // Telegramga ulanmagan, emaili tasdiqlangan foydalanuvchiga xabar email orqali ham boradi.
        'email_fallback' => (bool) env('NOTIFY_EMAIL_FALLBACK', true),
        // Bitta bot orqali sekundiga yuboriladigan xabarlar (Telegram limiti ~30).
        'telegram_per_second' => (int) env('TELEGRAM_PER_SECOND', 25),
        // Ota-onaga haftalik hisobot (yakshanba kechqurun, Toshkent vaqti).
        'weekly_reports' => (bool) env('WEEKLY_REPORTS_ENABLED', true),
        'weekly_report_time' => env('WEEKLY_REPORT_TIME', '19:00'),
        'report_timezone' => env('REPORT_TIMEZONE', 'Asia/Tashkent'),
    ],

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

    'video' => [
        // Shaxsiy video (HLS). ffmpeg/ffprobe PATH'da bo'lmasa to'liq yo'l bering.
        'ffmpeg' => env('VIDEO_FFMPEG_BIN', 'ffmpeg'),
        'ffprobe' => env('VIDEO_FFPROBE_BIN', 'ffprobe'),
        'disk' => env('VIDEO_DISK', 'local'), // storage/app/private — ommaga ochiq emas
        'max_upload_mb' => (int) env('VIDEO_MAX_UPLOAD_MB', 2048),
        'max_duration_minutes' => (int) env('VIDEO_MAX_DURATION_MINUTES', 240),
        // Bo'lak hajmi nginx client_max_body_size (8m) dan kichik bo'lishi shart.
        'chunk_mb' => 5,
        'extensions' => ['mp4', 'mov', 'm4v', 'mkv', 'webm', 'avi'],
        // [balandlik, video bitreyt (kbit/s), audio bitreyt]. Manbadan balandi tashlab yuboriladi (eng kichigi doim bor).
        'renditions' => [
            ['height' => 360, 'video_kbps' => 800, 'audio_kbps' => 96],
            ['height' => 720, 'video_kbps' => 2500, 'audio_kbps' => 128],
        ],
        'segment_seconds' => 6,
        'preset' => env('VIDEO_X264_PRESET', 'veryfast'),
        // Bitta sifat (rendition) uchun ffmpeg vaqt chegarasi; job jami 120 daqiqa.
        'transcode_timeout_minutes' => (int) env('VIDEO_TRANSCODE_TIMEOUT_MINUTES', 55),
        'keep_source' => (bool) env('VIDEO_KEEP_SOURCE', false),
        // Ko'rish sessiyasi (playlist/segment/kalit URL'laridagi token) muddati.
        'session_ttl_minutes' => (int) env('VIDEO_SESSION_TTL_MINUTES', 240),
        // Bir foydalanuvchining bir vaqtdagi faol sessiyalari (hisobni ulashishga qarshi).
        'max_sessions_per_user' => (int) env('VIDEO_MAX_SESSIONS_PER_USER', 3),
        // Production: nginx internal location prefiksi (masalan /_protected_video) — segmentlarni nginx o'zi beradi.
        'x_accel_prefix' => env('VIDEO_X_ACCEL_PREFIX'),
    ],

    'youtube' => [
        'oembed_enabled' => (bool) env('YOUTUBE_OEMBED_ENABLED', true),
    ],

    'scheduling' => [
        // Darslar necha hafta oldinga yaratiladi (har kuni `eduverse:schedules-extend` uzaytiradi).
        'horizon_weeks' => (int) env('SCHEDULE_HORIZON_WEEKS', 8),
        // Telegram eslatma dars boshlanishidan necha daqiqa oldin yuboriladi.
        'reminder_minutes_before' => (int) env('LESSON_REMINDER_MINUTES', 60),
        // Davomatni dars boshlanishidan necha daqiqa oldin belgilash mumkin.
        'attendance_opens_minutes_before' => (int) env('ATTENDANCE_OPENS_MINUTES', 30),
    ],

    'payments' => [
        // Hozircha to'lov CHEK orqali tekshiriladi: o'quvchi chekni yuklaydi, markaz admini tasdiqlaydi.
        // Click/Payme kodi tayyor, lekin shartnoma va kalitlar olingach yoqiladi.
        // Markaz o'z rekvizitlarini (Markaz admin → Sozlamalar) yozmagan bo'lsa, shu matn ko'rsatiladi.
        'manual_instructions' => env(
            'PAYMENT_MANUAL_INSTRUCTIONS',
            "To'lovni o'quv markazining kartasiga yoki kassasiga amalga oshiring va to'lov chekini (skrinshot yoki PDF) shu yerga yuklang. Markaz chekni tekshirib tasdiqlagach, kurs avtomatik ochiladi.",
        ),
        // true — admin chek yuklanmagan to'lovni tasdiqlay olmaydi.
        'require_receipt' => (bool) env('PAYMENT_REQUIRE_RECEIPT', true),
        'receipt_disk' => env('PAYMENT_RECEIPT_DISK', 'local'), // storage/app/private — ommaga ochiq emas
        'receipt_max_kb' => (int) env('PAYMENT_RECEIPT_MAX_KB', 5120),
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
            // Payme kabinetida "hisob" maydoni nomi shunday sozlanishi kerak.
            'account_field' => env('PAYME_ACCOUNT_FIELD', 'order_id'),
        ],
    ],
];
