<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Passkey extends Model
{
    use UsesUuidKey;

    protected $fillable = ['name'];

    protected $hidden = ['id', 'user_id', 'credential_id', 'record'];

    protected function casts(): array
    {
        return [
            'transports' => 'array',
            'backed_up' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function present(): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'synced' => $this->backed_up,
            'created_at' => $this->created_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }
}
