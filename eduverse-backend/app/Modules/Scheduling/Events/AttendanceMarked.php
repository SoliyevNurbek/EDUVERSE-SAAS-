<?php

namespace App\Modules\Scheduling\Events;

use App\Modules\Scheduling\Models\AttendanceRecord;
use Illuminate\Foundation\Events\Dispatchable;

/** O'quvchining davomat holati yangi belgilandi yoki o'zgardi. */
class AttendanceMarked
{
    use Dispatchable;

    public function __construct(
        public readonly AttendanceRecord $record,
        public readonly ?string $previousStatus,
    ) {}
}
