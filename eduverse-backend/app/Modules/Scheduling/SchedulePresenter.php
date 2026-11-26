<?php

namespace App\Modules\Scheduling;

use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Scheduling\Models\ScheduleSession;
use App\Modules\Shared\Present;

/** API javoblari. Vaqtlar ISO-8601 (UTC), frontend foydalanuvchi vaqt zonasida ko'rsatadi. */
class SchedulePresenter
{
    public static function schedule(Schedule $schedule): array
    {
        return [
            'id' => $schedule->uuid,
            'title' => $schedule->title,
            'location' => $schedule->location,
            'timezone' => $schedule->timezone,
            'weekdays' => $schedule->weekdayList(),
            'start_time' => substr((string) $schedule->start_time, 0, 5),
            'end_time' => substr((string) $schedule->end_time, 0, 5),
            'starts_on' => $schedule->starts_on?->format('Y-m-d'),
            'ends_on' => $schedule->ends_on?->format('Y-m-d'),
            'status' => $schedule->status,
            'course' => $schedule->course ? ['id' => $schedule->course->uuid, 'title' => $schedule->course->title] : null,
            'teacher' => $schedule->teacher ? Present::user($schedule->teacher) : null,
            'tenant' => $schedule->relationLoaded('tenant') && $schedule->tenant ? Present::tenant($schedule->tenant) : null,
            'students_count' => $schedule->students_count ?? null,
        ];
    }

    public static function session(ScheduleSession $session, bool $withSchedule = false): array
    {
        $data = [
            'id' => $session->uuid,
            'starts_at' => $session->starts_at->toIso8601String(),
            'ends_at' => $session->ends_at->toIso8601String(),
            'location' => $session->location ?? ($session->relationLoaded('schedule') ? $session->schedule?->location : null),
            'topic' => $session->topic,
            'status' => $session->status,
            'is_manual' => $session->is_manual,
            'attendance_taken_at' => $session->attendance_taken_at?->toIso8601String(),
        ];

        if ($withSchedule && $session->schedule) {
            $data['schedule'] = [
                'id' => $session->schedule->uuid,
                'title' => $session->schedule->title,
                'tenant' => $session->schedule->tenant ? Present::tenant($session->schedule->tenant) : null,
                'teacher' => $session->schedule->teacher ? Present::user($session->schedule->teacher) : null,
                'course' => $session->schedule->course ? ['id' => $session->schedule->course->uuid, 'title' => $session->schedule->course->title] : null,
            ];
        }

        if ($session->relationLoaded('myAttendance')) {
            $record = $session->getRelation('myAttendance');
            $data['my_attendance'] = $record ? self::record($record) : null;
        }

        return $data;
    }

    public static function record(AttendanceRecord $record): array
    {
        return [
            'status' => $record->status,
            'note' => $record->note,
            'marked_at' => $record->marked_at?->toIso8601String(),
        ];
    }
}
