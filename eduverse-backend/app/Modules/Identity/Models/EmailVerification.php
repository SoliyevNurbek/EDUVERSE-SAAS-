<?php

namespace App\Modules\Identity\Models;

use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;

class EmailVerification extends Model
{
    use UsesUuidKey;

    public const PURPOSE_VERIFY = 'verify';

    public const PURPOSE_RESET = 'reset';

    protected $fillable = ['email', 'purpose', 'code_hash', 'ip_address', 'expires_at'];

    protected $hidden = ['id', 'code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
