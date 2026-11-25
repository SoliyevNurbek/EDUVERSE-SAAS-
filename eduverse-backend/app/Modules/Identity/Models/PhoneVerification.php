<?php

namespace App\Modules\Identity\Models;

use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;

class PhoneVerification extends Model
{
    use UsesUuidKey;

    protected $fillable = ['phone', 'code_hash', 'ip_address', 'expires_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
