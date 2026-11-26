<?php

namespace App\Modules\Notifications\Models;

use App\Models\User;
use App\Modules\Shared\UsesUuidKey;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    use UsesUuidKey;

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
