<?php

namespace App\Modules\Scheduling\Services;

use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Scheduling\Models\ScheduleSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Haftalik qoidadan (kunlar + vaqt) aniq dars sanalarini yaratadi.
 * Oldinga faqat `horizon_weeks` hafta yaratiladi; har kuni ishlaydigan buyruq muddatni uzaytiradi.
 * O'tgan darslar, qo'lda qo'shilgan/ko'chirilgan darslar va davomati bor darslar hech qachon o'chirilmaydi.
 */
class SessionGenerator
{
    public function sync(Schedule $schedule, ?CarbonImmutable $now = null): void
    {
        $now = ($now ?? CarbonImmutable::now())->utc();

        DB::transaction(function () use ($schedule, $now) {
            $desired = $schedule->isActive() ? $this->desiredStarts($schedule, $now) : [];

            // Kelajakdagi, avtomatik yaratilgan va hali tegilmagan darslar — qoidaga mos kelmasa o'chiriladi.
            $schedule->sessions()
                ->where('starts_at', '>=', $now)
                ->where('is_manual', false)
                ->whereNull('attendance_taken_at')
                ->whereDoesntHave('attendance')
                ->get()
                ->each(function (ScheduleSession $session) use (&$desired) {
                    $key = $session->starts_at->utc()->format('Y-m-d H:i:s');

                    if (isset($desired[$key])) {
                        // Vaqt o'zgarmagan bo'lsa ham davomiylik o'zgargan bo'lishi mumkin.
                        $session->forceFill(['ends_at' => $desired[$key]])->save();
                        unset($desired[$key]);
                    } else {
                        $session->delete();
                    }
                });

            if ($desired === []) {
                return;
            }

            $existing = $schedule->sessions()
                ->whereIn('starts_at', array_keys($desired))
                ->pluck('starts_at')
                ->map(fn ($at) => $at->utc()->format('Y-m-d H:i:s'))
                ->all();

            foreach (array_diff_key($desired, array_flip($existing)) as $start => $end) {
                $session = new ScheduleSession(['starts_at' => $start, 'ends_at' => $end]);
                $session->tenant_id = $schedule->tenant_id;
                $session->schedule_id = $schedule->id;
                $session->save();
            }
        });
    }

    /** @return array<string, CarbonImmutable> UTC boshlanish ("Y-m-d H:i:s") => UTC tugash */
    private function desiredStarts(Schedule $schedule, CarbonImmutable $now): array
    {
        $tz = $schedule->timezone;
        $today = $now->setTimezone($tz)->startOfDay();
        $from = CarbonImmutable::parse($schedule->starts_on->format('Y-m-d'), $tz);
        $from = $from->greaterThan($today) ? $from : $today;
        $to = $today->addWeeks((int) config('eduverse.scheduling.horizon_weeks'));

        if ($schedule->ends_on) {
            $end = CarbonImmutable::parse($schedule->ends_on->format('Y-m-d'), $tz);
            $to = $end->lessThan($to) ? $end : $to;
        }

        $weekdays = $schedule->weekdayList();
        $startTime = substr((string) $schedule->start_time, 0, 5);
        $endTime = substr((string) $schedule->end_time, 0, 5);
        $result = [];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            if (! in_array($day->isoWeekday(), $weekdays, true)) {
                continue;
            }

            $start = CarbonImmutable::parse($day->format('Y-m-d').' '.$startTime, $tz)->utc();

            if ($start->lessThan($now)) {
                continue;
            }

            $result[$start->format('Y-m-d H:i:s')] = CarbonImmutable::parse($day->format('Y-m-d').' '.$endTime, $tz)->utc();
        }

        return $result;
    }
}
