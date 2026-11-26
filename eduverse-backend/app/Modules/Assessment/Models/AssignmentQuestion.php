<?php

namespace App\Modules\Assessment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Test savoli. `correct_option` hech qachon o'quvchiga topshirishdan oldin yuborilmaydi. */
class AssignmentQuestion extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['tenant_id', 'assignment_id', 'correct_option'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_option' => 'integer',
            'points' => 'integer',
            'position' => 'integer',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }
}
