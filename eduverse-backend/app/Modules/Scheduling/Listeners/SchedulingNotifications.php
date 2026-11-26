<?php

namespace App\Modules\Scheduling\Listeners;

use App\Models\User;
use App\Modules\Scheduling\Events\AttendanceMarked;
use App\Modules\Scheduling\Events\SessionCancelled;
use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Scheduling\Models\ScheduleSession;
use App\Modules\Telegram\Services\TelegramNotifier;

/**
 * Jadval/davomat hodisalari bo'yicha Telegram xabarlari. Controllerlar xabar yubormaydi —
 * faqat hodisa chiqaradi. TelegramNotifier idempotent va navbat orqali yuboradi.
 */
class SchedulingNotifications
{
    public function __construct(private readonly TelegramNotifier $telegram) {}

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
            $this->telegram->notify($parent, $text, "attendance-{$record->uuid}-{$record->status}-parent-{$parent->uuid}", $session->schedule->tenant_id);
        }
    }

    public function sessionCancelled(SessionCancelled $event): void
    {
        $session = $event->session->loadMissing('schedule.students.activeParents');
        $text = '❌ '.self::localTime($session, 'd.m.Y H:i')." dagi «{$session->schedule->title}» darsi bekor qilindi.";

        foreach ($this->audience($session) as $user) {
            $this->telegram->notify($user, $text, "session-cancelled-{$session->uuid}-{$user->uuid}", $session->schedule->tenant_id);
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
