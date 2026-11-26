<?php

namespace App\Modules\Scheduling\Models;

use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduleSession extends Model
{
    use UsesUuidKey;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['starts_at', 'ends_at', 'location', 'topic', 'status', 'is_manual'];

    protected $hidden = ['id', 'tenant_id', 'schedule_id', 'attendance_taken_by_user_id'];

    protected $attributes = ['status' => self::STATUS_SCHEDULED, 'is_manual' => false];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_manual' => 'boolean',
            'attendance_taken_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
