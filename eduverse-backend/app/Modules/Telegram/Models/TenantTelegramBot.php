<?php

namespace App\Modules\Telegram\Models;

use App\Modules\Shared\UsesUuidKey;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O'quv markazining o'z Telegram boti. Token APP_KEY bilan shifrlangan holda saqlanadi
 * va hech qachon API javobida qaytarilmaydi.
 */
class TenantTelegramBot extends Model
{
    use UsesUuidKey;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ERROR = 'error';

    protected $guarded = ['id', 'uuid'];

    protected $hidden = ['id', 'bot_token', 'webhook_secret', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'connected_at' => 'datetime',
            'bot_telegram_id' => 'integer',
            'update_offset' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function botKey(): string
    {
        return TelegramAccount::keyFor($this->tenant_id);
    }

    /** Telegram 401 Unauthorized — token @BotFather da bekor qilingan, bot ishlamaydi. */
    public static function isRevokedTokenError(\Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'Unauthorized');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
