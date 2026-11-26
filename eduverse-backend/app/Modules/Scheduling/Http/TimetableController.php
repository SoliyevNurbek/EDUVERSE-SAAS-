<?php

namespace App\Modules\Scheduling\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Scheduling\SchedulePresenter;
use App\Modules\Scheduling\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** O'quvchi o'z jadvali/davomatini, ota-ona esa tasdiqlangan farzandinikini ko'radi. */
class TimetableController extends Controller
{
    private const TZ = 'Asia/Tashkent';

    public function __construct(private readonly AttendanceService $attendance) {}

    public function myTimetable(Request $request): JsonResponse
    {
        return $this->timetable($request, $request->user());
    }

    public function myAttendance(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->attendance->summary($request->user())]);
    }

    public function childTimetable(Request $request, ParentChildLink $link): JsonResponse
    {
        return $this->timetable($request, $this->child($request, $link));
    }

    public function childAttendance(Request $request, ParentChildLink $link): JsonResponse
    {
        return response()->json(['data' => $this->attendance->summary($this->child($request, $link))]);
    }

    private function timetable(Request $request, User $student): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'], self::TZ) : $today->startOfWeek();
        $to = (isset($data['to']) ? CarbonImmutable::parse($data['to'], self::TZ) : $from->addDays(13))->endOfDay();

        if ($from->diffInDays($to) > 62) {
            throw ValidationException::withMessages(['to' => 'Oraliq 2 oydan oshmasligi kerak.']);
        }

        $rows = $this->attendance->timetable($student, $from, $to)
            ->map(fn ($s) => SchedulePresenter::session($s, withSchedule: true))
            ->values();

        return response()->json(['data' => $rows, 'meta' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]]);
    }

    private function child(Request $request, ParentChildLink $link): User
    {
        abort_unless(
            $link->parent_user_id === $request->user()->id && $link->status === ParentChildLink::STATUS_ACTIVE,
            404,
            'Ma\'lumot topilmadi.',
        );

        return $link->child;
    }
}
