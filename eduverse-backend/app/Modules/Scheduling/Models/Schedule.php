<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Shared\UsesUuidKey;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Schedule extends Model
{
    use UsesUuidKey;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = ['title', 'location', 'timezone', 'weekdays', 'start_time', 'end_time', 'starts_on', 'ends_on', 'status'];

    protected $hidden = ['id', 'tenant_id', 'course_id', 'teacher_user_id'];

    /** DB standart qiymatlari yangi modelda ham mavjud bo'lishi uchun. */
    protected $attributes = ['timezone' => 'Asia/Tashkent', 'status' => self::STATUS_ACTIVE];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return list<int> ISO hafta kunlari (1 = dushanba … 7 = yakshanba) */
    public function weekdayList(): array
    {
        return array_values(array_map('intval', array_filter(explode(',', (string) $this->weekdays))));
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_user_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'schedule_students')->withPivot('tenant_id')->withTimestamps();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ScheduleSession::class);
    }
}
