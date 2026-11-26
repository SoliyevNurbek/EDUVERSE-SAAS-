<?php

namespace App\Modules\Telegram\Services;

use RuntimeException;

/** Telegram Bot API xatosi: xato kodi va (429 bo'lsa) necha soniya kutish kerakligi. */
class TelegramApiException extends RuntimeException
{
    public function __construct(string $description, public readonly int $errorCode = 0, public readonly ?int $retryAfter = null)
    {
        parent::__construct('Telegram API xatosi: '.$description, $errorCode);
    }

    /** Juda ko'p so'rov — `retryAfter` soniyadan keyin qayta urinish kerak. */
    public function isRateLimited(): bool
    {
        return $this->errorCode === 429;
    }

    /**
     * Qayta urinish befoyda: foydalanuvchi botni bloklagan, chat topilmadi yoki hisob o'chirilgan.
     * Tarmoq xatolari va 5xx vaqtinchalik hisoblanadi.
     */
    public function isPermanent(): bool
    {
        if ($this->errorCode === 403) {
            return true;
        }

        $message = mb_strtolower($this->getMessage());

        return $this->errorCode === 400 && (str_contains($message, 'chat not found') || str_contains($message, 'user is deactivated'));
    }
}
