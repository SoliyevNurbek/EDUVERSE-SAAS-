<?php

namespace App\Modules\Assessment\Http;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\AssessmentPresenter;
use App\Modules\Assessment\Models\Assignment;
use App\Modules\Assessment\Models\AssignmentSubmission;
use App\Modules\Assessment\Services\AssessmentService;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** O'qituvchi / markaz admini: guruh topshiriqlarini yaratadi, e'lon qiladi va baholaydi. */
class AssignmentController extends Controller
{
    public function __construct(private readonly AssessmentService $assessment) {}

    public function index(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        TenantAccess::requireScheduleManager($request->user(), $tenant, $schedule);

        $rows = Assignment::where('schedule_id', $schedule->id)
            ->withCount('submissions')
            ->latest('id')
            ->get()
            ->map(fn (Assignment $a) => AssessmentPresenter::assignment($a));

        return response()->json(['data' => $rows, 'meta' => ['students' => $schedule->students()->count()]]);
    }

    public function store(Request $request, Tenant $tenant, Schedule $schedule): JsonResponse
    {
        TenantAccess::requireScheduleManager($request->user(), $tenant, $schedule);

        $data = $request->validate($this->rules($request->input('type')) + [
            'type' => ['required', Rule::in([Assignment::TYPE_HOMEWORK, Assignment::TYPE_QUIZ])],
        ]);

        $assignment = $this->assessment->create($schedule, $request->user(), $data);

        return response()->json([
            'data' => AssessmentPresenter::assignment($assignment->load('questions'), withQuestions: true, revealAnswers: true),
            'message' => 'Topshiriq qoralama sifatida saqlandi. Tayyor bo\'lsa «E\'lon qilish» ni bosing.',
        ], 201);
    }

    public function show(Request $request, Tenant $tenant, Assignment $assignment): JsonResponse
    {
        $this->authorizeAssignment($request, $tenant, $assignment);

        $assignment->load('questions', 'schedule.students');
        $submissions = $assignment->submissions()->with('student')->get()->keyBy('student_user_id');

        // Guruhdagi har bir o'quvchi — topshirgan yoki topshirmagan.
        $roster = $assignment->schedule->students->map(fn ($student) => [
            'student' => ['id' => $student->uuid, 'name' => $student->name],
            'submission' => AssessmentPresenter::submission($submissions->get($student->id)),
        ])->values();

        return response()->json(['data' => AssessmentPresenter::assignment($assignment, withQuestions: true, revealAnswers: true) + [
            'roster' => $roster,
        ]]);
    }

    public function update(Request $request, Tenant $tenant, Assignment $assignment): JsonResponse
    {
        $this->authorizeAssignment($request, $tenant, $assignment);

        $data = $request->validate(array_map(
            fn ($rules) => array_merge(['sometimes'], array_diff($rules, ['required'])),
            $this->rules($assignment->type),
        ));

        $assignment->fill(array_intersect_key($data, array_flip(['title', 'description', 'due_at'])));
        if (! $assignment->isQuiz() && array_key_exists('max_score', $data)) {
            $assignment->max_score = (int) $data['max_score'];
        }
        $assignment->save();

        if ($assignment->isQuiz() && array_key_exists('questions', $data)) {
            $this->assessment->replaceQuestions($assignment, $data['questions']);
        }

        return response()->json([
            'data' => AssessmentPresenter::assignment($assignment->refresh()->load('questions'), withQuestions: true, revealAnswers: true),
            'message' => 'Topshiriq saqlandi.',
        ]);
    }

    public function publish(Request $request, Tenant $tenant, Assignment $assignment): JsonResponse
    {
        $this->authorizeAssignment($request, $tenant, $assignment);
        $this->assessment->publish($assignment);

        return response()->json([
            'data' => AssessmentPresenter::assignment($assignment->refresh()),
            'message' => 'Topshiriq e\'lon qilindi — o\'quvchilarga xabar yuborildi.',
        ]);
    }

    public function destroy(Request $request, Tenant $tenant, Assignment $assignment): JsonResponse
    {
        $this->authorizeAssignment($request, $tenant, $assignment);

        if ($assignment->submissions()->exists()) {
            throw ValidationException::withMessages(['assignment' => 'Topshirilgan javoblar bor — topshiriqni o\'chirib bo\'lmaydi.']);
        }

        $assignment->delete();

        return response()->json(['message' => 'Topshiriq o\'chirildi.']);
    }

    public function grade(Request $request, Tenant $tenant, AssignmentSubmission $submission): JsonResponse
    {
        TenantAccess::ensureBelongs($submission, $tenant);
        $assignment = $submission->assignment;
        TenantAccess::requireScheduleManager($request->user(), $tenant, $assignment->schedule);

        $data = $request->validate([
            'score' => ['required', 'integer', 'min:0', 'max:1000'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $submission = $this->assessment->grade($submission, $request->user(), (int) $data['score'], $data['feedback'] ?? null);

        return response()->json([
            'data' => AssessmentPresenter::submission($submission),
            'message' => 'Baho qo\'yildi, o\'quvchi va ota-onasiga xabar yuborildi.',
        ]);
    }

    private function authorizeAssignment(Request $request, Tenant $tenant, Assignment $assignment): void
    {
        TenantAccess::ensureBelongs($assignment, $tenant);
        TenantAccess::requireScheduleManager($request->user(), $tenant, $assignment->schedule);
    }

    private function rules(?string $type): array
    {
        $rules = [
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_at' => ['nullable', 'date'],
            'max_score' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];

        if ($type === Assignment::TYPE_QUIZ) {
            $rules += [
                'questions' => ['required', 'array', 'min:1', 'max:100'],
                'questions.*.prompt' => ['required', 'string', 'max:2000'],
                'questions.*.options' => ['required', 'array', 'min:2', 'max:8'],
                'questions.*.options.*' => ['required', 'string', 'max:500'],
                'questions.*.correct_option' => ['required', 'integer', 'min:0', 'max:7'],
                'questions.*.points' => ['nullable', 'integer', 'min:1', 'max:100'],
            ];
        }

        return $rules;
    }
}
