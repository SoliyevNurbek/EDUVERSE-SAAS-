<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentIntent extends Model
{
    use UsesUuidKey;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'tenant_id', 'user_id', 'course_id', 'enrollment_id', 'provider',
        'amount_minor', 'currency', 'status', 'payer_note',
    ];

    protected $hidden = ['id', 'tenant_id', 'user_id', 'course_id', 'enrollment_id', 'reviewed_by_user_id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** Pulni float emas, aniq satr ko'rinishida qaytaradi: "250000.00". */
    public function amountDecimal(): string
    {
        return intdiv($this->amount_minor, 100).'.'.str_pad((string) ($this->amount_minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
