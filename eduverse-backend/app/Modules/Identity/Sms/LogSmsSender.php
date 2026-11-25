<?php

namespace App\Modules\Identity\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Lokal ishlab chiqish uchun: SMS yuborilmaydi, storage/logs/laravel.log ga yoziladi.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info('SMS (log drayveri)', ['phone' => $phone, 'message' => $message]);
    }
}
