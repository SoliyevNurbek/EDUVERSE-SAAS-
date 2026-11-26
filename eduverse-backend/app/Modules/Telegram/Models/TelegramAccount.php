<?php

namespace App\Modules\Telegram\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramAccount extends Model
{
    public const PLATFORM = 'platform';

    public static function keyFor(?int $tenantId): string
    {
        return $tenantId ? 'tenant:'.$tenantId : self::PLATFORM;
    }

    protected $fillable = ['user_id', 'bot_key', 'tenant_id', 'chat_id', 'username', 'linked_at', 'blocked_at'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime', 'blocked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
