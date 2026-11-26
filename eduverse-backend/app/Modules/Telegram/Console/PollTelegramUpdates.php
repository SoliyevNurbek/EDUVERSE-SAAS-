<?php

namespace App\Modules\Telegram\Console;

use App\Modules\Telegram\Models\TenantTelegramBot;
use App\Modules\Telegram\Services\TelegramBot;
use App\Modules\Telegram\Services\TelegramUpdateHandler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Lokal muhit uchun (HTTPS webhook yo'q): markaz botlariga kelgan /start xabarlarini getUpdates orqali oladi.
 * Ishlab chiqarishda APP_URL https bo'lsa botlar webhook rejimida ishlaydi va bu buyruq kerak emas.
 */
class PollTelegramUpdates extends Command
{
    protected $signature = 'telegram:poll {--once : Bir marta tekshirib chiqish} {--platform : Platforma botini ham tekshirish}';

    protected $description = 'Telegram botlariga kelgan xabarlarni polling orqali qayta ishlash (lokal)';

    public function handle(TelegramUpdateHandler $handler): int
    {
        $this->info('Telegram polling boshlandi'.($this->option('once') ? ' (bir marta)' : ' — to\'xtatish: Ctrl+C'));

        do {
            $count = 0;

            TenantTelegramBot::with('tenant')->where('delivery_mode', 'polling')->each(function (TenantTelegramBot $bot) use ($handler, &$count) {
                $client = TelegramBot::forTenant($bot);

                try {
                    foreach ($client->getUpdates($bot->update_offset + 1) as $update) {
                        $bot->update_offset = max($bot->update_offset, (int) $update['update_id']);
                        $handler->handle($update, $bot, $client);
                        $count++;
                    }
                    $bot->forceFill(['status' => TenantTelegramBot::STATUS_ACTIVE, 'last_error' => null])->save();
                } catch (Throwable $e) {
                    $bot->forceFill([
                        'status' => TenantTelegramBot::isRevokedTokenError($e) ? TenantTelegramBot::STATUS_ERROR : $bot->status,
                        'last_error' => mb_substr($e->getMessage(), 0, 500),
                    ])->save();
                    $this->warn("@{$bot->bot_username}: {$e->getMessage()}");
                }
            });

            if ($this->option('platform')) {
                $count += $this->pollPlatform($handler);
            }

            if ($count > 0) {
                $this->line(now()->format('H:i:s')." — {$count} ta xabar qayta ishlandi");
            }

            if (! $this->option('once')) {
                sleep(2);
            }
        } while (! $this->option('once'));

        return self::SUCCESS;
    }

    private function pollPlatform(TelegramUpdateHandler $handler): int
    {
        $client = app(TelegramBot::class);

        if (! $client->isConfigured()) {
            return 0;
        }

        $offset = (int) Cache::get('telegram:platform:offset', 0);
        $count = 0;

        try {
            foreach ($client->getUpdates($offset + 1) as $update) {
                $offset = max($offset, (int) $update['update_id']);
                $handler->handle($update, null, $client);
                $count++;
            }
            Cache::forever('telegram:platform:offset', $offset);
        } catch (Throwable $e) {
            $this->warn('Platforma boti: '.$e->getMessage());
        }

        return $count;
    }
}
