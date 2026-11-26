<?php

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use SoftDeletes, UsesUuidKey;

    public const STATUS_ACTIVE = 'active';

    public const STATUSES = ['active', 'pending', 'suspended'];

    public const TYPES = ['center', 'independent'];

    protected $fillable = [
        'name', 'slug', 'type', 'status', 'description', 'city', 'phone',
        'telegram_url', 'website_url', 'payment_instructions', 'owner_user_id',
    ];

    protected $hidden = ['id', 'owner_user_id'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_tenant_roles')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
