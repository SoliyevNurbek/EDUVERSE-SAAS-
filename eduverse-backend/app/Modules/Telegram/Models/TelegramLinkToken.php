<?php

namespace App\Modules\Telegram\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramLinkToken extends Model
{
    protected $fillable = ['user_id', 'tenant_id', 'token_hash', 'expires_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
