<?php

namespace App\Modules\Scheduling\Services;

use App\Models\User;
use App\Modules\Scheduling\Events\AttendanceMarked;
use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Scheduling\Models\ScheduleSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    /**
     * Davomatni saqlaydi. Holati o'zgargan har bir yozuv uchun AttendanceMarked hodisasi
     * tranzaksiya tugagach yuboriladi (ota-onaga xabar shu hodisa orqali ketadi).
     *
     * @param  list<array{student_id: string, status: string, note?: ?string}>  $rows
     */
    public function mark(ScheduleSession $session, User $actor, array $rows): void
    {
        if ($session->isCancelled()) {
            throw ValidationException::withMessages(['records' => 'Bekor qilingan dars uchun davomat olinmaydi.']);
        }

        $opensAt = $session->starts_at->copy()->subMinutes((int) config('eduverse.scheduling.attendance_opens_minutes_before'));

        if (now()->lessThan($opensAt)) {
            throw ValidationException::withMessages(['records' => 'Davomatni dars boshlanishiga yaqin qolganda belgilash mumkin.']);
        }

        $roster = $session->schedule->students()->pluck('users.id', 'users.uuid');
        $changed = [];

        DB::transaction(function () use ($session, $actor, $rows, $roster, &$changed) {
            foreach ($rows as $row) {
                $studentId = $roster[$row['student_id']] ?? null;

                if (! $studentId) {
                    throw ValidationException::withMessages(['records' => 'O\'quvchi bu guruhda emas.']);
                }

                $record = AttendanceRecord::lockForUpdate()
                    ->where('schedule_session_id', $session->id)
                    ->where('student_user_id', $studentId)
                    ->first() ?? new AttendanceRecord;
                $previous = $record->exists ? $record->status : null;

                $record->schedule_session_id = $session->id;
                $record->student_user_id = $studentId;
                $record->tenant_id = $session->tenant_id;
                $record->status = $row['status'];
                $record->note = $row['note'] ?? null;

                if ($record->isDirty(['status', 'note']) || ! $record->exists) {
                    $record->marked_by_user_id = $actor->id;
                    $record->marked_at = now();
                    $record->save();
                }

                if ($previous !== $record->status) {
                    $changed[] = [$record, $previous];
                }
            }

            $session->forceFill([
                'attendance_taken_at' => $session->attendance_taken_at ?? now(),
                'attendance_taken_by_user_id' => $actor->id,
            ])->save();
        });

        foreach ($changed as [$record, $previous]) {
            AttendanceMarked::dispatch($record, $previous);
        }
    }

    /**
     * O'quvchining jadvali: u a'zo bo'lgan faol guruhlardagi darslar.
     *
     * @return Collection<int, ScheduleSession>
     */
    public function timetable(User $student, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $sessions = ScheduleSession::query()
            ->whereHas('schedule', fn ($q) => $q
                ->where('status', Schedule::STATUS_ACTIVE)
                ->whereHas('students', fn ($s) => $s->where('users.id', $student->id))
                ->whereHas('tenant', fn ($t) => $t->where('status', 'active')))
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['schedule.tenant', 'schedule.teacher', 'schedule.course'])
            ->orderBy('starts_at')
            ->limit(500)
            ->get();

        $records = AttendanceRecord::where('student_user_id', $student->id)
            ->whereIn('schedule_session_id', $sessions->pluck('id'))
            ->get()
            ->keyBy('schedule_session_id');

        return $sessions->each(fn (ScheduleSession $s) => $s->setRelation('myAttendance', $records[$s->id] ?? null));
    }

    /**
     * Guruhlar bo'yicha davomat statistikasi.
     *
     * @return list<array<string, mixed>>
     */
    public function summary(User $student): array
    {
        $counts = AttendanceRecord::query()
            ->join('schedule_sessions', 'schedule_sessions.id', '=', 'attendance_records.schedule_session_id')
            ->where('attendance_records.student_user_id', $student->id)
            ->groupBy('schedule_sessions.schedule_id', 'attendance_records.status')
            ->selectRaw('schedule_sessions.schedule_id, attendance_records.status, count(*) as total')
            ->get()
            ->groupBy('schedule_id');

        return Schedule::whereIn('id', $counts->keys())
            ->orWhereHas('students', fn ($q) => $q->where('users.id', $student->id))
            ->with('tenant')
            ->get()
            ->map(function (Schedule $schedule) use ($counts) {
                $by = collect($counts[$schedule->id] ?? [])->pluck('total', 'status')->map(fn ($v) => (int) $v);

                return [
                    'schedule' => ['id' => $schedule->uuid, 'title' => $schedule->title, 'tenant' => $schedule->tenant?->name],
                ] + self::stats($by->all());
            })
            ->values()
            ->all();
    }

    /** @param array<string, int> $by */
    public static function stats(array $by): array
    {
        $present = $by[AttendanceRecord::PRESENT] ?? 0;
        $late = $by[AttendanceRecord::LATE] ?? 0;
        $absent = $by[AttendanceRecord::ABSENT] ?? 0;
        $excused = $by[AttendanceRecord::EXCUSED] ?? 0;
        $counted = $present + $late + $absent; // sababli kelmaganlar foizga ta'sir qilmaydi

        return [
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'total' => $counted + $excused,
            'attendance_rate' => $counted > 0 ? (int) round(($present + $late) * 100 / $counted) : null,
        ];
    }
}
