<?php

namespace App\Modules\Parents\Models;

use App\Models\User;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentChildLink extends Model
{
    use UsesUuidKey;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const RELATIONSHIPS = ['ota', 'ona', 'vasiy'];

    protected $fillable = ['parent_user_id', 'child_user_id', 'relationship', 'status'];

    protected $hidden = ['id', 'parent_user_id', 'child_user_id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(User::class, 'child_user_id');
    }
}
