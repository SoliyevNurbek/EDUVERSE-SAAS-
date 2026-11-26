<?php

namespace App\Modules\Assessment\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessment\AssessmentPresenter;
use App\Modules\Assessment\Models\Assignment;
use App\Modules\Assessment\Models\AssignmentSubmission;
use App\Modules\Assessment\Services\AssessmentService;
use App\Modules\Parents\Models\ParentChildLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** O'quvchi o'z guruhlari topshiriqlarini bajaradi; ota-ona farzandining natijalarini ko'radi. */
class StudentAssignmentController extends Controller
{
    public function __construct(private readonly AssessmentService $assessment) {}

    public function mine(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->listFor($request->user())]);
    }

    public function show(Request $request, Assignment $assignment): JsonResponse
    {
        $user = $request->user();
        $this->ensureMember($assignment, $user);

        $submission = AssignmentSubmission::where('assignment_id', $assignment->id)->where('student_user_id', $user->id)->first();
        $assignment->load('questions', 'schedule', 'tenant');

        return response()->json(['data' => AssessmentPresenter::assignment(
            $assignment,
            withQuestions: true,
            // Test javoblari faqat topshirgandan keyin ochiladi.
            revealAnswers: $assignment->isQuiz() && $submission !== null,
        ) + ['submission' => AssessmentPresenter::submission($submission)]]);
    }

    public function submit(Request $request, Assignment $assignment): JsonResponse
    {
        $data = $request->validate([
            'answer_text' => ['nullable', 'string', 'max:20000'],
            'answers' => ['nullable', 'array', 'max:100'],
            'answers.*' => ['nullable', 'integer', 'min:0', 'max:7'],
        ]);

        $assignment->load('questions');
        $submission = $this->assessment->submit($assignment, $request->user(), $data);

        return response()->json([
            'data' => AssessmentPresenter::submission($submission),
            'message' => $assignment->isQuiz()
                ? "Test topshirildi: {$submission->score}/{$assignment->max_score}."
                : 'Javobingiz yuborildi. O\'qituvchi baholagach xabar olasiz.',
        ]);
    }

    public function child(Request $request, ParentChildLink $link): JsonResponse
    {
        abort_unless(
            $link->parent_user_id === $request->user()->id && $link->status === ParentChildLink::STATUS_ACTIVE,
            404,
            'Ma\'lumot topilmadi.',
        );

        return response()->json(['data' => $this->listFor($link->child)]);
    }

    private function listFor(User $student): array
    {
        $scheduleIds = DB::table('schedule_students')->where('user_id', $student->id)->pluck('schedule_id');
        $submissions = AssignmentSubmission::where('student_user_id', $student->id)->get()->keyBy('assignment_id');

        return Assignment::whereIn('schedule_id', $scheduleIds)
            ->where('status', Assignment::STATUS_PUBLISHED)
            ->with('schedule', 'tenant')
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (Assignment $a) => AssessmentPresenter::assignment($a) + [
                'submission' => AssessmentPresenter::submission($submissions->get($a->id)),
            ])
            ->all();
    }

    private function ensureMember(Assignment $assignment, User $user): void
    {
        $inGroup = DB::table('schedule_students')->where('schedule_id', $assignment->schedule_id)->where('user_id', $user->id)->exists();

        abort_unless($assignment->isPublished() && $inGroup, 404, 'Topshiriq topilmadi.');
    }
}
