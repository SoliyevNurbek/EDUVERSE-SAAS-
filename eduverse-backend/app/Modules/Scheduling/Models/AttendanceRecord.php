<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    use UsesUuidKey;

    public const PRESENT = 'present';

    public const ABSENT = 'absent';

    public const LATE = 'late';

    public const EXCUSED = 'excused';

    public const STATUSES = [self::PRESENT, self::ABSENT, self::LATE, self::EXCUSED];

    protected $fillable = ['status', 'note'];

    protected $hidden = ['id', 'tenant_id', 'schedule_session_id', 'student_user_id', 'marked_by_user_id'];

    protected function casts(): array
    {
        return ['marked_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ScheduleSession::class, 'schedule_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');
    }
}
