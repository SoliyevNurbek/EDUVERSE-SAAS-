<?php

namespace App\Modules\Assessment\Services;

use App\Models\User;
use App\Modules\Assessment\Models\Assignment;
use App\Modules\Assessment\Models\AssignmentSubmission;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Scheduling\Models\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Uy vazifasi va testlar. Qoidalar:
 *  - faqat guruh o'quvchisi topshira oladi, faqat e'lon qilingan topshiriqqa;
 *  - test bir marta topshiriladi va serverda darhol baholanadi;
 *  - uy vazifasi baholanguncha qayta topshirilishi mumkin; muddatdan keyin «kechikkan» belgisi qo'yiladi.
 */
class AssessmentService
{
    public function __construct(private readonly Notifier $notifier) {}

    /** @param array{type: string, title: string, description?: ?string, due_at?: ?string, max_score?: ?int, questions?: list<array{prompt: string, options: list<string>, correct_option: int, points?: ?int}>} $data */
    public function create(Schedule $schedule, User $author, array $data): Assignment
    {
        return DB::transaction(function () use ($schedule, $author, $data) {
            $assignment = new Assignment([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'due_at' => $data['due_at'] ?? null,
                'max_score' => $data['max_score'] ?? 100,
            ]);
            $assignment->type = $data['type'];
            $assignment->tenant_id = $schedule->tenant_id;
            $assignment->schedule_id = $schedule->id;
            $assignment->created_by_user_id = $author->id;
            $assignment->save();

            if ($assignment->isQuiz()) {
                $this->replaceQuestions($assignment, $data['questions'] ?? []);
            }

            return $assignment;
        });
    }

    /** Savollarni faqat hali hech kim topshirmagan testda almashtirish mumkin. */
    public function replaceQuestions(Assignment $assignment, array $questions): void
    {
        if ($assignment->submissions()->exists()) {
            throw ValidationException::withMessages(['questions' => 'Test allaqachon topshirilgan — savollarni o\'zgartirib bo\'lmaydi.']);
        }

        $assignment->questions()->delete();
        $total = 0;

        foreach (array_values($questions) as $i => $q) {
            $options = array_values($q['options']);

            if ($q['correct_option'] >= count($options)) {
                throw ValidationException::withMessages(["questions.{$i}.correct_option" => 'To\'g\'ri javob variantlar ichidan tanlanishi kerak.']);
            }

            $points = (int) ($q['points'] ?? 1);
            $total += $points;

            $assignment->questions()->create([
                'tenant_id' => $assignment->tenant_id,
                'position' => $i + 1,
                'prompt' => $q['prompt'],
                'options' => $options,
                'correct_option' => (int) $q['correct_option'],
                'points' => $points,
            ]);
        }

        // Testning maksimal bali — savollar ballari yig'indisi.
        $assignment->forceFill(['max_score' => max($total, 1)])->save();
    }

    public function publish(Assignment $assignment): void
    {
        if ($assignment->isPublished()) {
            return;
        }

        if ($assignment->isQuiz() && ! $assignment->questions()->exists()) {
            throw ValidationException::withMessages(['questions' => 'Testda kamida bitta savol bo\'lishi kerak.']);
        }

        $assignment->forceFill(['status' => Assignment::STATUS_PUBLISHED, 'published_at' => now()])->save();

        $schedule = $assignment->schedule()->with('students')->first();
        $kind = $assignment->isQuiz() ? 'Yangi test' : 'Yangi uy vazifasi';
        $due = $assignment->due_at ? "\nMuddat: ".$assignment->due_at->timezone($schedule->timezone)->format('d.m.Y H:i') : '';

        foreach ($schedule->students as $student) {
            $this->notifier->notify(
                $student,
                "📝 {$kind}: «{$assignment->title}» ({$schedule->title}).{$due}\nKabinetingizda bajaring.",
                "assignment-published-{$assignment->uuid}-{$student->uuid}",
                $assignment->tenant_id,
            );
        }
    }

    /** @param array{answer_text?: ?string, answers?: list<int>} $data */
    public function submit(Assignment $assignment, User $student, array $data): AssignmentSubmission
    {
        $this->ensureCanSubmit($assignment, $student);

        $submission = DB::transaction(function () use ($assignment, $student, $data) {
            $existing = AssignmentSubmission::where('assignment_id', $assignment->id)
                ->where('student_user_id', $student->id)
                ->lockForUpdate()
                ->first();

            if ($existing && ($assignment->isQuiz() || $existing->isGraded())) {
                throw ValidationException::withMessages(['submission' => $assignment->isQuiz()
                    ? 'Test faqat bir marta topshiriladi.'
                    : 'Vazifa allaqachon baholangan — qayta topshirib bo\'lmaydi.']);
            }

            $submission = $existing ?? new AssignmentSubmission;
            $submission->forceFill([
                'tenant_id' => $assignment->tenant_id,
                'assignment_id' => $assignment->id,
                'student_user_id' => $student->id,
                'submitted_at' => now(),
                'is_late' => $assignment->isOverdue(),
            ]);

            if ($assignment->isQuiz()) {
                $answers = $this->normalizeAnswers($assignment, $data['answers'] ?? []);
                $submission->forceFill([
                    'answers' => $answers,
                    'score' => $this->scoreQuiz($assignment, $answers),
                    'status' => AssignmentSubmission::STATUS_GRADED,
                    'graded_at' => now(),
                ]);
            } else {
                $text = trim((string) ($data['answer_text'] ?? ''));

                if ($text === '') {
                    throw ValidationException::withMessages(['answer_text' => 'Javob matnini yozing.']);
                }

                $submission->forceFill(['answer_text' => $text, 'status' => AssignmentSubmission::STATUS_SUBMITTED]);
            }

            $submission->save();

            return $submission;
        });

        if ($assignment->isQuiz()) {
            $this->notifyParents($submission->setRelation('assignment', $assignment), $student);
        }

        return $submission;
    }

    public function grade(AssignmentSubmission $submission, User $grader, int $score, ?string $feedback): AssignmentSubmission
    {
        $assignment = $submission->assignment;

        if ($assignment->isQuiz()) {
            throw ValidationException::withMessages(['score' => 'Test avtomatik baholanadi.']);
        }

        if ($score > $assignment->max_score) {
            throw ValidationException::withMessages(['score' => "Ball {$assignment->max_score} dan oshmasligi kerak."]);
        }

        $submission->forceFill([
            'score' => $score,
            'feedback' => $feedback,
            'status' => AssignmentSubmission::STATUS_GRADED,
            'graded_at' => now(),
            'graded_by_user_id' => $grader->id,
        ])->save();

        $student = $submission->student;
        $text = "✅ «{$assignment->title}» baholandi: {$score}/{$assignment->max_score}.".($feedback ? "\nIzoh: {$feedback}" : '');
        // Qayta baholansa ham yangi xabar borishi uchun kalitga ball kiritiladi.
        $this->notifier->notify($student, $text, "assignment-graded-{$submission->uuid}-{$score}", $assignment->tenant_id);
        $this->notifyParents($submission, $student);

        return $submission;
    }

    private function notifyParents(AssignmentSubmission $submission, User $student): void
    {
        $assignment = $submission->assignment;
        $kind = $assignment->isQuiz() ? 'testi' : 'uy vazifasi';
        $text = "📊 {$student->name}: «{$assignment->title}» {$kind} — {$submission->score}/{$assignment->max_score}.";

        foreach ($student->activeParents as $parent) {
            $this->notifier->notify($parent, $text, "assignment-result-{$submission->uuid}-{$submission->score}-parent-{$parent->uuid}", $assignment->tenant_id);
        }
    }

    private function ensureCanSubmit(Assignment $assignment, User $student): void
    {
        $inGroup = DB::table('schedule_students')
            ->where('schedule_id', $assignment->schedule_id)
            ->where('user_id', $student->id)
            ->exists();

        abort_unless($assignment->isPublished() && $inGroup, 404, 'Topshiriq topilmadi.');
    }

    /** @return list<int|null> har bir savol uchun tanlangan variant (yoki null) */
    private function normalizeAnswers(Assignment $assignment, array $answers): array
    {
        return $assignment->questions->values()->map(function ($q, $i) use ($answers) {
            $choice = $answers[$i] ?? null;

            return is_int($choice) && $choice >= 0 && $choice < count($q->options) ? $choice : null;
        })->all();
    }

    private function scoreQuiz(Assignment $assignment, array $answers): int
    {
        return (int) $assignment->questions->values()
            ->map(fn ($q, $i) => ($answers[$i] ?? null) === $q->correct_option ? $q->points : 0)
            ->sum();
    }
}
