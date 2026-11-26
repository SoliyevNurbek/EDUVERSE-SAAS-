<?php

namespace App\Modules\Telegram\Services;

use App\Modules\Telegram\Jobs\SendTelegramMessage;
use App\Modules\Telegram\Models\TelegramMessage;

/**
 * Yetib bormagan Telegram xabarlarini qayta navbatga qo'yadi:
 *  - `failed` — barcha urinishlar tugagan (masalan, Telegram uzoq vaqt ishlamagan);
 *  - `queued` / `retrying` — lekin uzoq vaqt o'zgarmagan (navbat yo'qolgan, worker o'chgan).
 * `undeliverable` (bot bloklangan) va `skipped` qayta yuborilmaydi.
 * Juda eski xabarlar (masalan, kechagi dars eslatmasi) ma'nosiz bo'lgani uchun `maxAgeHours` dan eskisi olinmaydi.
 */
class TelegramRetrier
{
    public function retry(int $maxAgeHours = 24, int $staleMinutes = 30, int $maxAttempts = 15): int
    {
        $count = 0;

        TelegramMessage::query()
            ->where('created_at', '>=', now()->subHours($maxAgeHours))
            ->where('attempts', '<', $maxAttempts)
            ->where(fn ($q) => $q->where('status', 'failed')
                ->orWhere(fn ($q) => $q->whereIn('status', ['queued', 'retrying'])->where('updated_at', '<', now()->subMinutes($staleMinutes))))
            ->orderBy('id')
            ->chunkById(200, function ($messages) use (&$count) {
                foreach ($messages as $message) {
                    // Holatni shartli yangilaymiz: parallel ishga tushsa ham bitta job qo'yiladi.
                    $claimed = TelegramMessage::whereKey($message->id)
                        ->where('status', $message->status)
                        ->where('updated_at', $message->updated_at)
                        ->update(['status' => 'queued', 'updated_at' => now()]);

                    if ($claimed) {
                        SendTelegramMessage::dispatch($message->id);
                        $count++;
                    }
                }
            });

        return $count;
    }
}
