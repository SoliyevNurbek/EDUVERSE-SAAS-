<?php

namespace App\Modules\Scheduling\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Scheduling\Events\SessionCancelled;
use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Scheduling\Models\ScheduleSession;
use App\Modules\Scheduling\SchedulePresenter;
use App\Modules\Scheduling\Services\AttendanceService;
use App\Modules\Scheduling\Services\SessionGenerator;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Guruhlar, dars jadvali va davomat (markaz admini — hamma guruhlar, o'qituvchi — faqat o'z guruhlari).
 */
class ScheduleController extends Controller
{
    public function __construct(
        private readonly SessionGenerator $generator,
        private readonly AttendanceService $attendance,
    ) {}

    public function index(Request $request, Tenant $tenant): JsonResponse
    {
        $user = $request->user();
        TenantAccess::requireStaff($user, $tenant);

        $status = $request->validate(['status' => ['nullable', 'in:active,archived']])['status'] ?? Schedule::STATUS_ACTIVE;

        $rows = Schedule::where('tenant_id', $tenant->id)
            ->where('status', $status)
            ->when(! $this->isAdmin($user, $tenant), fn ($q) => $q->where('teacher_user_id', $user->id))
            ->with(['course', 'teacher'])
            ->withCount('students')
            ->orderBy('title')
            ->get();

        $next = ScheduleSession::whereIn('schedule_id', $rows->pluck('id'))
            ->where('status', ScheduleSession::STATUS_SCHEDULED)
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->get()
            ->unique('schedule_id')
            ->keyBy('schedule_id');

        return response()->json(['data' => $rows->map(fn (Schedule $s) => SchedulePresenter::schedule($s) + [
            'next_session' => isset($next[$s->id]) ? SchedulePresenter::session($next[$s->id]) : null,
        ])->values()]);
    }

    public function store(Request $request, Tenant $tenant): JsonResponse
    {
        $user = $request->user();
        TenantAccess::requireStaff($user, $tenant);

        $data = $this->validated($request, $tenant);
        $schedule = new Schedule($data['attributes']);
        $schedule->tenant_id = $tenant->id;
        $schedule->course_id = $data['course_id'];
        // O'qituvchi faqat o'ziga guruh ochadi; admin istalgan o'qituvchini tayinlaydi.
        $schedule->teacher_user_id = $this->isAdmin($user, $tenant) ? $data['teacher_user_id'] : $user->id;
        $schedule->save();

        $this->generator->sync($schedule);

        return response()->json(['data' => $this->detail($schedule), 'message' => 'Guruh yaratildi, darslar jadvalga qo\'shildi.'], 201);
    }

    public function show(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);

        return response()->json(['data' => $this->detail($schedule)]);
    }

    public function update(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $user = $request->user();
        $this->authorizeSchedule($user, $tenant, $schedule);

        $data = $this->validated($request, $tenant, $schedule);
        $schedule->fill($data['attributes']);

        if (array_key_exists('course_id', $data['present'])) {
            $schedule->course_id = $data['course_id'];
        }

        if (array_key_exists('teacher_user_id', $data['present']) && $this->isAdmin($user, $tenant)) {
            $schedule->teacher_user_id = $data['teacher_user_id'];
        }

        $schedule->save();
        $this->generator->sync($schedule);

        return response()->json(['data' => $this->detail($schedule), 'message' => 'Guruh yangilandi.']);
    }

    public function destroy(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);

        $hasAttendance = AttendanceRecord::whereIn('schedule_session_id', $schedule->sessions()->select('id'))->exists();

        if ($hasAttendance) {
            throw ValidationException::withMessages(['schedule' => 'Guruhda davomat tarixi bor. O\'chirish o\'rniga arxivlang.']);
        }

        $schedule->delete();

        return response()->json(['message' => 'Guruh o\'chirildi.']);
    }

    /** O'quvchi qo'shish: telefon raqami bo'yicha yoki kursga yozilganlarning hammasini. */
    public function addStudents(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);

        $data = $request->validate([
            'phone' => ['required_without:from_course', 'nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'from_course' => ['nullable', 'boolean'],
        ]);

        $ids = [];

        if (! empty($data['from_course'])) {
            if (! $schedule->course_id) {
                throw ValidationException::withMessages(['from_course' => 'Guruh kursga bog\'lanmagan.']);
            }

            $ids = Enrollment::where('course_id', $schedule->course_id)
                ->where('status', Enrollment::STATUS_ACTIVE)
                ->pluck('user_id')
                ->all();
        } else {
            $phone = User::normalizePhone($data['phone']);

            if (! preg_match('/^\+998\d{9}$/', $phone)) {
                throw ValidationException::withMessages(['phone' => 'Telefon raqami +998XXXXXXXXX formatida bo\'lishi kerak.']);
            }

            $student = User::firstOrCreate(['phone' => $phone], ['name' => $data['name'] ?? 'O\'quvchi']);
            $ids = [$student->id];
        }

        DB::transaction(function () use ($ids, $tenant, $schedule) {
            foreach ($ids as $id) {
                $student = User::find($id);

                if (! $student->hasTenantRole($tenant, User::ROLE_STUDENT)) {
                    $tenant->members()->attach($id, ['role' => User::ROLE_STUDENT]);
                }
            }

            $schedule->students()->syncWithoutDetaching(
                collect($ids)->mapWithKeys(fn ($id) => [$id => ['tenant_id' => $tenant->id]])->all(),
            );
        });

        return response()->json([
            'data' => $this->detail($schedule),
            'message' => count($ids) === 1 ? 'O\'quvchi guruhga qo\'shildi.' : count($ids).' ta o\'quvchi guruhga qo\'shildi.',
        ]);
    }

    public function removeStudent(Request $request, Tenant $tenant, Schedule $schedule, User $user): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);
        $schedule->students()->detach($user->id);

        return response()->json(['data' => $this->detail($schedule), 'message' => 'O\'quvchi guruhdan chiqarildi.']);
    }

    public function sessions(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);
        [$from, $to] = $this->range($request, $schedule->timezone, defaultDaysBack: 30, defaultDaysAhead: 30);

        $rows = $schedule->sessions()
            ->whereBetween('starts_at', [$from, $to])
            ->withCount('attendance')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (ScheduleSession $s) => SchedulePresenter::session($s->setRelation('schedule', $schedule)) + ['attendance_count' => $s->attendance_count]);

        return response()->json(['data' => $rows]);
    }

    /** Qo'shimcha (bir martalik) dars. Vaqt guruh vaqt zonasida: "2026-12-01 14:00". */
    public function storeSession(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);
        $data = $this->validateSessionTimes($request, required: true) + $request->validate([
            'topic' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        $start = CarbonImmutable::parse($data['starts_at'], $schedule->timezone)->utc();

        if ($schedule->sessions()->where('starts_at', $start)->exists()) {
            throw ValidationException::withMessages(['starts_at' => 'Bu vaqtda guruhning darsi allaqachon bor.']);
        }

        $session = new ScheduleSession([
            'starts_at' => $start,
            'ends_at' => CarbonImmutable::parse($data['ends_at'], $schedule->timezone)->utc(),
            'topic' => $data['topic'] ?? null,
            'location' => $data['location'] ?? null,
            'is_manual' => true,
        ]);
        $session->tenant_id = $tenant->id;
        $session->schedule_id = $schedule->id;
        $session->save();

        return response()->json(['data' => SchedulePresenter::session($session->setRelation('schedule', $schedule)), 'message' => 'Dars qo\'shildi.'], 201);
    }

    /** Darsni bekor qilish, qayta tiklash, ko'chirish yoki mavzusini yozish. */
    public function updateSession(Request $request, Tenant $tenant, ScheduleSession $session): JsonResponse
    {
        TenantAccess::ensureBelongs($session, $tenant);
        $schedule = $session->schedule;
        $this->authorizeSchedule($request->user(), $tenant, $schedule);

        $data = $request->validate([
            'status' => ['sometimes', Rule::in([ScheduleSession::STATUS_SCHEDULED, ScheduleSession::STATUS_CANCELLED])],
            'topic' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]) + $this->validateSessionTimes($request, required: false);

        $wasCancelled = $session->isCancelled();

        if (isset($data['starts_at'])) {
            $start = CarbonImmutable::parse($data['starts_at'], $schedule->timezone)->utc();

            if ($schedule->sessions()->where('starts_at', $start)->whereKeyNot($session->id)->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'Bu vaqtda guruhning darsi allaqachon bor.']);
            }

            $session->starts_at = $start;
            $session->ends_at = CarbonImmutable::parse($data['ends_at'], $schedule->timezone)->utc();
            $session->is_manual = true;
            $session->reminded_at = null;
        }

        $session->fill(collect($data)->only(['status', 'topic', 'location'])->all());

        if ($session->isDirty('status') && $session->isCancelled()) {
            $session->is_manual = true; // keyingi generatsiya bekor qilingan darsni qayta tiklamasin
        }

        $session->save();

        if (! $wasCancelled && $session->isCancelled() && $session->starts_at->isFuture()) {
            SessionCancelled::dispatch($session);
        }

        return response()->json(['data' => SchedulePresenter::session($session->setRelation('schedule', $schedule)), 'message' => 'Dars yangilandi.']);
    }

    public function sessionAttendance(Request $request, Tenant $tenant, ScheduleSession $session): JsonResponse
    {
        TenantAccess::ensureBelongs($session, $tenant);
        $schedule = $session->schedule;
        $this->authorizeSchedule($request->user(), $tenant, $schedule);

        $records = $session->attendance()->get()->keyBy('student_user_id');

        return response()->json(['data' => [
            'session' => SchedulePresenter::session($session->setRelation('schedule', $schedule)),
            'schedule' => SchedulePresenter::schedule($schedule),
            'students' => $schedule->students()->orderBy('name')->get()->map(fn (User $u) => Present::user($u, true) + [
                'attendance' => isset($records[$u->id]) ? SchedulePresenter::record($records[$u->id]) : null,
            ])->values(),
        ]]);
    }

    public function markAttendance(Request $request, Tenant $tenant, ScheduleSession $session): JsonResponse
    {
        TenantAccess::ensureBelongs($session, $tenant);
        $this->authorizeSchedule($request->user(), $tenant, $session->schedule);

        $data = $request->validate([
            'records' => ['required', 'array', 'min:1', 'max:200'],
            'records.*.student_id' => ['required', 'string', 'distinct'],
            'records.*.status' => ['required', Rule::in(AttendanceRecord::STATUSES)],
            'records.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->attendance->mark($session, $request->user(), $data['records']);

        $response = $this->sessionAttendance($request, $tenant, $session->refresh());

        return $response->setData($response->getData(true) + ['message' => 'Davomat saqlandi.']);
    }

    /** Guruh davomati jadvali: o'tgan darslar × o'quvchilar. */
    public function report(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        $this->authorizeSchedule($request->user(), $tenant, $schedule);
        [$from, $to] = $this->range($request, $schedule->timezone, defaultDaysBack: 60, defaultDaysAhead: 0);

        $sessions = $schedule->sessions()
            ->where('status', ScheduleSession::STATUS_SCHEDULED)
            ->whereBetween('starts_at', [$from, $to])
            ->where('starts_at', '<=', now())
            ->orderBy('starts_at')
            ->get();

        $records = AttendanceRecord::whereIn('schedule_session_id', $sessions->pluck('id'))->get()->groupBy('student_user_id');
        $sessionUuids = $sessions->pluck('uuid', 'id');

        $students = $schedule->students()->orderBy('name')->get()->map(function (User $u) use ($records, $sessionUuids) {
            $mine = $records[$u->id] ?? collect();

            return Present::user($u, true) + [
                'marks' => $mine->mapWithKeys(fn (AttendanceRecord $r) => [$sessionUuids[$r->schedule_session_id] => $r->status]),
                'stats' => AttendanceService::stats($mine->countBy('status')->all()),
            ];
        })->values();

        return response()->json(['data' => [
            'sessions' => $sessions->map(fn ($s) => SchedulePresenter::session($s->setRelation('schedule', $schedule)))->values(),
            'students' => $students,
        ]]);
    }

    private function detail(Schedule $schedule): array
    {
        $schedule->load(['course', 'teacher'])->loadCount('students');

        $upcoming = $schedule->sessions()->where('starts_at', '>=', now()->subHours(3))->orderBy('starts_at')->limit(10)->get();

        return SchedulePresenter::schedule($schedule) + [
            'students' => $schedule->students()->orderBy('name')->get()->map(fn (User $u) => Present::user($u, true))->values(),
            'upcoming_sessions' => $upcoming->map(fn ($s) => SchedulePresenter::session($s->setRelation('schedule', $schedule)))->values(),
        ];
    }

    /** @return array{attributes: array, course_id: ?int, teacher_user_id: ?int, present: array} */
    private function validated(Request $request, Tenant $tenant, ?Schedule $schedule = null): array
    {
        $partial = $schedule !== null;
        $req = fn (array $rules) => $partial ? array_merge(['sometimes'], $rules) : array_merge(['required'], $rules);

        $data = $request->validate([
            'title' => $req(['string', 'min:2', 'max:255']),
            'location' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'timezone:all'],
            'weekdays' => $req(['array', 'min:1', 'max:7']),
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'start_time' => $req(['date_format:H:i']),
            'end_time' => $req(['date_format:H:i']),
            'starts_on' => $req(['date_format:Y-m-d']),
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in([Schedule::STATUS_ACTIVE, Schedule::STATUS_ARCHIVED])],
            'course_id' => ['nullable', 'string'],
            'teacher_id' => ['nullable', 'string'],
        ]);

        $start = $data['start_time'] ?? substr((string) $schedule?->start_time, 0, 5);
        $end = $data['end_time'] ?? substr((string) $schedule?->end_time, 0, 5);

        if ($end <= $start) {
            throw ValidationException::withMessages(['end_time' => 'Dars tugash vaqti boshlanish vaqtidan keyin bo\'lishi kerak.']);
        }

        $startsOn = $data['starts_on'] ?? $schedule?->starts_on?->format('Y-m-d');
        $endsOn = array_key_exists('ends_on', $data) ? $data['ends_on'] : $schedule?->ends_on?->format('Y-m-d');

        if ($endsOn && $endsOn < $startsOn) {
            throw ValidationException::withMessages(['ends_on' => 'Tugash sanasi boshlanish sanasidan oldin bo\'lmasligi kerak.']);
        }

        $courseId = null;

        if (! empty($data['course_id'])) {
            $course = Course::where('uuid', $data['course_id'])->where('tenant_id', $tenant->id)->first();

            if (! $course) {
                throw ValidationException::withMessages(['course_id' => 'Kurs topilmadi.']);
            }

            $courseId = $course->id;
        }

        $teacherId = null;

        if (! empty($data['teacher_id'])) {
            $teacher = User::where('uuid', $data['teacher_id'])->first();

            if (! $teacher || ! $teacher->hasTenantRole($tenant, User::ROLE_TEACHER, User::ROLE_CENTER_ADMIN)) {
                throw ValidationException::withMessages(['teacher_id' => 'O\'qituvchi shu markazda topilmadi.']);
            }

            $teacherId = $teacher->id;
        }

        $attributes = collect($data)->only(['title', 'location', 'start_time', 'end_time', 'starts_on', 'ends_on', 'status'])->all();

        if (isset($data['weekdays'])) {
            $days = array_map('intval', $data['weekdays']);
            sort($days);
            $attributes['weekdays'] = implode(',', $days);
        }

        if (! empty($data['timezone'])) {
            $attributes['timezone'] = $data['timezone'];
        }

        return [
            'attributes' => $attributes,
            'course_id' => $courseId,
            'teacher_user_id' => $teacherId,
            'present' => array_flip(array_map(fn ($k) => $k === 'teacher_id' ? 'teacher_user_id' : $k, array_keys($data))),
        ];
    }

    private function validateSessionTimes(Request $request, bool $required): array
    {
        $rule = $required ? 'required' : 'required_with:starts_at,ends_at';

        $data = $request->validate([
            'starts_at' => [$rule, 'date_format:Y-m-d H:i'],
            'ends_at' => [$rule, 'date_format:Y-m-d H:i'],
        ]);

        if (isset($data['starts_at']) && $data['ends_at'] <= $data['starts_at']) {
            throw ValidationException::withMessages(['ends_at' => 'Dars tugash vaqti boshlanish vaqtidan keyin bo\'lishi kerak.']);
        }

        return $data;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC oraliq; foydalanuvchi sanalari guruh vaqt zonasida. */
    private function range(Request $request, string $tz, int $defaultDaysBack, int $defaultDaysAhead): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'], $tz) : $today->subDays($defaultDaysBack);
        $to = (isset($data['to']) ? CarbonImmutable::parse($data['to'], $tz) : $today->addDays($defaultDaysAhead))->endOfDay();

        if ($from->diffInDays($to) > 370) {
            throw ValidationException::withMessages(['to' => 'Oraliq bir yildan oshmasligi kerak.']);
        }

        return [$from->utc(), $to->utc()];
    }

    private function authorizeSchedule(User $user, Tenant $tenant, Schedule $schedule): void
    {
        TenantAccess::ensureBelongs($schedule, $tenant);
        TenantAccess::requireStaff($user, $tenant);

        if (! $this->isAdmin($user, $tenant)) {
            abort_unless($schedule->teacher_user_id === $user->id, 403, 'Faqat o\'z guruhingizni boshqara olasiz.');
        }
    }

    private function isAdmin(User $user, Tenant $tenant): bool
    {
        return $user->is_platform_admin || $user->hasTenantRole($tenant, User::ROLE_CENTER_ADMIN);
    }
}
