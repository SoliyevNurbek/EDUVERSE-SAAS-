<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssignmentSubmission extends Model
{
    use UsesUuidKey;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_GRADED = 'graded';

    protected $guarded = ['id', 'uuid'];

    protected $hidden = ['id', 'tenant_id', 'assignment_id', 'student_user_id', 'graded_by_user_id'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'score' => 'integer',
            'is_late' => 'boolean',
            'submitted_at' => 'datetime',
            'graded_at' => 'datetime',
        ];
    }

    public function isGraded(): bool
    {
        return $this->status === self::STATUS_GRADED;
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');
    }
}
