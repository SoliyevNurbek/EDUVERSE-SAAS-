<?php

namespace App\Modules\Learning\Models;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrollment extends Model
{
    use UsesUuidKey;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'course_enrollments';

    protected $fillable = ['tenant_id', 'course_id', 'user_id', 'status', 'enrolled_at'];

    protected $hidden = ['id', 'tenant_id', 'course_id', 'user_id'];

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'completed_at' => 'datetime',
            'progress_percent' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
