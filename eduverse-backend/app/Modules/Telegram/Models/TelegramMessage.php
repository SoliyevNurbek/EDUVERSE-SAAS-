<?php

namespace App\Modules\Telegram\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramMessage extends Model
{
    protected $fillable = ['user_id', 'tenant_id', 'bot_key', 'chat_id', 'idempotency_key', 'text', 'status', 'attempts', 'last_attempt_at', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'last_attempt_at' => 'datetime', 'attempts' => 'integer'];
    }
}
