<?php

namespace App\Modules\Parents\Services;

use App\Models\User;
use App\Modules\Assessment\Models\Assignment;
use App\Modules\Assessment\Models\AssignmentSubmission;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ota-onaga haftalik hisobot: har bir farzand va har bir o'quv markazi bo'yicha alohida xabar
 * (markaz o'z botini ulagan bo'lsa — shu bot orqali). Hafta — dushanbadan yakshanbagacha (hisobot vaqt zonasida).
 * Xabarda: davomat, baholangan topshiriqlar, keyingi hafta oxirigacha muddati bor topshirilmagan vazifalar, o'tilgan video darslar.
 * Faoliyat bo'lmagan markaz uchun xabar yuborilmaydi. Idempotency kaliti hafta raqami bilan — qayta ishga tushirish xavfsiz.
 */
class WeeklyReports
{
    private const STATUS_LABELS = [
        AttendanceRecord::PRESENT => 'keldi',
        AttendanceRecord::LATE => 'kechikdi',
        AttendanceRecord::ABSENT => 'kelmadi',
        AttendanceRecord::EXCUSED => 'sababli',
    ];

    public function __construct(private readonly Notifier $notifier) {}

    /** @return int Yuborilgan hisobotlar soni */
    public function send(?CarbonImmutable $reference = null): int
    {
        $tz = (string) config('eduverse.notifications.report_timezone', 'Asia/Tashkent');
        $reference = ($reference ?? CarbonImmutable::now())->setTimezone($tz);
        $from = $reference->startOfWeek(CarbonImmutable::MONDAY);
        $to = $from->addWeek();
        $weekKey = $from->format('o-\WW');
        $sent = 0;

        ParentChildLink::query()
            ->where('status', ParentChildLink::STATUS_ACTIVE)
            ->with(['parent', 'child'])
            ->chunkById(200, function ($links) use ($from, $to, $weekKey, &$sent) {
                foreach ($links as $link) {
                    if (! $link->parent || ! $link->child) {
                        continue;
                    }

                    foreach ($this->tenantIdsFor($link->child) as $tenantId) {
                        $text = $this->compose($link->child, $tenantId, $from, $to);

                        if ($text === null) {
                            continue;
                        }

                        $this->notifier->notify($link->parent, $text, "weekly-report-{$link->uuid}-{$tenantId}-{$weekKey}", $tenantId);
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /** Hisobot matni; shu haftada markazda hech qanday faoliyat bo'lmasa null. */
    public function compose(User $child, int $tenantId, CarbonImmutable $from, CarbonImmutable $to): ?string
    {
        $fromUtc = $from->utc();
        $toUtc = $to->utc();

        $attendance = AttendanceRecord::query()
            ->where('attendance_records.tenant_id', $tenantId)
            ->where('student_user_id', $child->id)
            ->whereHas('session', fn ($q) => $q->where('starts_at', '>=', $fromUtc)->where('starts_at', '<', $toUtc))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $graded = AssignmentSubmission::query()
            ->where('tenant_id', $tenantId)
            ->where('student_user_id', $child->id)
            ->where('status', AssignmentSubmission::STATUS_GRADED)
            ->where('graded_at', '>=', $fromUtc)
            ->where('graded_at', '<', $toUtc)
            ->with('assignment:id,title,max_score')
            ->orderBy('graded_at')
            ->get();

        $scheduleIds = DB::table('schedule_students')->where('tenant_id', $tenantId)->where('user_id', $child->id)->pluck('schedule_id');
        // Kutilayotgan vazifalar: hozirdan (yoki hafta boshidan) keyingi haftaning oxirigacha muddati bor, topshirilmagan.
        $pendingFrom = now()->max($fromUtc);
        $pendingTo = $toUtc->addWeek();
        $pending = $scheduleIds->isEmpty() ? collect() : Assignment::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('schedule_id', $scheduleIds)
            ->where('status', Assignment::STATUS_PUBLISHED)
            ->whereBetween('due_at', [$pendingFrom, $pendingTo])
            ->whereNotExists(fn ($q) => $q->from('assignment_submissions')
                ->whereColumn('assignment_submissions.assignment_id', 'assignments.id')
                ->where('assignment_submissions.student_user_id', $child->id))
            ->orderBy('due_at')
            ->get(['id', 'title', 'due_at']);

        $lessons = LessonProgress::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $child->id)
            ->where('completed_at', '>=', $fromUtc)
            ->where('completed_at', '<', $toUtc)
            ->count();

        if ($attendance->isEmpty() && $graded->isEmpty() && $pending->isEmpty() && $lessons === 0) {
            return null;
        }

        $tz = $from->getTimezone();
        $center = Tenant::whereKey($tenantId)->value('name') ?? 'O\'quv markazi';
        $lines = [
            "📊 Haftalik hisobot: {$child->name}",
            $center.' · '.$from->format('d.m').'–'.$to->subDay()->format('d.m.Y'),
        ];

        if ($attendance->isNotEmpty()) {
            $total = $attendance->sum();
            $attended = ($attendance[AttendanceRecord::PRESENT] ?? 0) + ($attendance[AttendanceRecord::LATE] ?? 0);
            $parts = [];
            foreach (self::STATUS_LABELS as $status => $label) {
                if ($count = $attendance[$status] ?? 0) {
                    $parts[] = "{$label} {$count}";
                }
            }
            $lines[] = '';
            $lines[] = "🗓 Davomat: {$attended}/{$total} dars (".implode(', ', $parts).')';
        }

        if ($graded->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '📝 Baholar:';
            foreach ($graded as $submission) {
                $lines[] = "• {$submission->assignment?->title}: {$submission->score}/{$submission->assignment?->max_score}";
            }
        }

        if ($pending->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '⏳ Topshirilishi kerak:';
            foreach ($pending as $assignment) {
                $lines[] = "• {$assignment->title} — muddat ".$assignment->due_at->copy()->setTimezone($tz)->format('d.m H:i');
            }
        }

        if ($lessons > 0) {
            $lines[] = '';
            $lines[] = "🎬 Video darslar: {$lessons} ta yakunlandi";
        }

        return implode("\n", $lines);
    }

    /** Farzand o'qiydigan markazlar: guruhlar va faol kurslar bo'yicha. @return list<int> */
    private function tenantIdsFor(User $child): array
    {
        return DB::table('schedule_students')->where('user_id', $child->id)->pluck('tenant_id')
            ->merge(Enrollment::where('user_id', $child->id)->where('status', 'active')->pluck('tenant_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
