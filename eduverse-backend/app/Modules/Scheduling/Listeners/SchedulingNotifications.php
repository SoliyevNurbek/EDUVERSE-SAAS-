<?php

namespace App\Modules\Scheduling\Listeners;

use App\Models\User;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Scheduling\Events\AttendanceMarked;
use App\Modules\Scheduling\Events\SessionCancelled;
use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Scheduling\Models\ScheduleSession;

/**
 * Jadval/davomat hodisalari bo'yicha Telegram xabarlari. Controllerlar xabar yubormaydi —
 * faqat hodisa chiqaradi. Notifier idempotent: sayt ichida saqlaydi, Telegram yoki email orqali yuboradi.
 */
class SchedulingNotifications
{
    public function __construct(private readonly Notifier $notifier) {}

    public function attendanceMarked(AttendanceMarked $event): void
    {
        $record = $event->record->loadMissing('student.activeParents', 'session.schedule');

        if (! in_array($record->status, [AttendanceRecord::ABSENT, AttendanceRecord::LATE], true)) {
            return;
        }

        $session = $record->session;
        $when = self::localTime($session, 'd.m.Y H:i');
        $what = $record->status === AttendanceRecord::ABSENT ? 'darsga kelmadi' : 'darsga kechikib keldi';
        $text = "⚠️ Farzandingiz {$record->student->name} {$when} dagi «{$session->schedule->title}» {$what}.";

        if ($record->note) {
            $text .= "\nIzoh: {$record->note}";
        }

        foreach ($record->student->activeParents as $parent) {
            $this->notifier->notify($parent, $text, "attendance-{$record->uuid}-{$record->status}-parent-{$parent->uuid}", $session->schedule->tenant_id);
        }
    }

    public function sessionCancelled(SessionCancelled $event): void
    {
        $session = $event->session->loadMissing('schedule.students.activeParents');
        $text = '❌ '.self::localTime($session, 'd.m.Y H:i')." dagi «{$session->schedule->title}» darsi bekor qilindi.";

        foreach ($this->audience($session) as $user) {
            $this->notifier->notify($user, $text, "session-cancelled-{$session->uuid}-{$user->uuid}", $session->schedule->tenant_id);
        }
    }

    /** @return iterable<User> O'quvchilar va ularning tasdiqlangan ota-onalari (takrorlanmasdan). */
    public function audience(ScheduleSession $session): iterable
    {
        $users = [];

        foreach ($session->schedule->students as $student) {
            $users[$student->id] = $student;

            foreach ($student->activeParents as $parent) {
                $users[$parent->id] = $parent;
            }
        }

        return array_values($users);
    }

    public static function localTime(ScheduleSession $session, string $format): string
    {
        return $session->starts_at->copy()->setTimezone($session->schedule->timezone)->format($format);
    }
}
