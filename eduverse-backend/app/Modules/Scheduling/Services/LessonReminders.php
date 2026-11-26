<?php

namespace App\Modules\Scheduling\Services;

use App\Modules\Notifications\Services\Notifier;
use App\Modules\Scheduling\Listeners\SchedulingNotifications;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Scheduling\Models\ScheduleSession;
use Illuminate\Support\Facades\DB;

/**
 * Yaqinlashayotgan darslar haqida eslatma. Har 5 daqiqada ishga tushadi;
 * `reminded_at` ustuni va idempotency kaliti tufayli bir dars uchun bir marta yuboriladi.
 */
class LessonReminders
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly SchedulingNotifications $notifications,
    ) {}

    public function send(): int
    {
        $lead = (int) config('eduverse.scheduling.reminder_minutes_before');
        $sent = 0;

        $ids = ScheduleSession::query()
            ->where('status', ScheduleSession::STATUS_SCHEDULED)
            ->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes($lead)])
            ->whereHas('schedule', fn ($q) => $q->where('status', Schedule::STATUS_ACTIVE))
            ->pluck('id');

        foreach ($ids as $id) {
            $session = DB::transaction(function () use ($id) {
                $session = ScheduleSession::lockForUpdate()->find($id);

                if (! $session || $session->reminded_at) {
                    return null; // boshqa worker allaqachon yuborgan
                }

                $session->forceFill(['reminded_at' => now()])->save();

                return $session;
            });

            if (! $session) {
                continue;
            }

            $session->load('schedule.students.activeParents');
            $location = $session->location ?? $session->schedule->location;
            $text = '⏰ Eslatma: bugun '.SchedulingNotifications::localTime($session, 'H:i')
                ." da «{$session->schedule->title}» darsi".($location ? " ({$location})" : '').'.';

            if ($session->topic) {
                $text .= "\nMavzu: {$session->topic}";
            }

            foreach ($this->notifications->audience($session) as $user) {
                $this->notifier->notify($user, $text, "lesson-reminder-{$session->uuid}-{$user->uuid}", $session->schedule->tenant_id, emailFallback: false);
                $sent++;
            }
        }

        return $sent;
    }
}
