<?php

namespace App\Modules\Scheduling\Events;

use App\Modules\Scheduling\Models\ScheduleSession;
use Illuminate\Foundation\Events\Dispatchable;

/** Dars bekor qilindi — guruh o'quvchilari va ota-onalariga xabar beriladi. */
class SessionCancelled
{
    use Dispatchable;

    public function __construct(public readonly ScheduleSession $session) {}
}
