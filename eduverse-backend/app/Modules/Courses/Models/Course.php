<?php

namespace App\Modules\Courses\Models;

use App\Models\User;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Shared\UsesUuidKey;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
    use SoftDeletes, UsesUuidKey;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    protected $fillable = [
        'category_id', 'title', 'slug', 'summary', 'description', 'thumbnail_url',
        'price', 'currency', 'level', 'language',
    ];

    protected $hidden = ['id', 'tenant_id', 'instructor_user_id', 'category_id'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('position')->orderBy('id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function isFree(): bool
    {
        return (float) $this->price === 0.0;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /** Narx tiyinda (butun son): "250000.00" -> 25000000. */
    public function priceMinor(): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $this->price), 2, '0');

        return ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /**
     * Ommaviy katalogda faqat faol tenantlarning nashr qilingan kurslari.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereHas('tenant', fn (Builder $q) => $q->where('status', Tenant::STATUS_ACTIVE));
    }
}
