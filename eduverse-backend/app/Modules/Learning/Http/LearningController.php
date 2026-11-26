<?php

namespace App\Modules\Learning\Http;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\PaymentProviderRegistry;
use App\Modules\Shared\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearningController extends Controller
{
    public function __construct(private readonly LearningService $learning) {}

    public function enroll(Request $request, Course $course): JsonResponse
    {
        abort_unless($course->isPublished() && $course->tenant?->isActive(), 404, 'Kurs topilmadi.');

        $data = $request->validate([
            'payer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();

        $result = DB::transaction(function () use ($course, $user, $data) {
            $enrollment = Enrollment::lockForUpdate()->firstOrNew([
                'course_id' => $course->id,
                'user_id' => $user->id,
            ]);

            if ($enrollment->exists && $enrollment->isActive()) {
                return ['enrollment' => $enrollment, 'payment' => null, 'message' => 'Siz bu kursga allaqachon yozilgansiz.'];
            }

            $enrollment->tenant_id = $course->tenant_id;

            if ($course->isFree()) {
                $enrollment->status = Enrollment::STATUS_PENDING_PAYMENT;
                $enrollment->save();
                $this->learning->activate($enrollment);

                return ['enrollment' => $enrollment, 'payment' => null, 'message' => 'Kursga muvaffaqiyatli yozildingiz!'];
            }

            $enrollment->status = Enrollment::STATUS_PENDING_PAYMENT;
            $enrollment->save();

            // Narx har doim serverda qayta hisoblanadi; mijoz yuborgan summa qabul qilinmaydi.
            $payment = PaymentIntent::where('enrollment_id', $enrollment->id)
                ->where('status', PaymentIntent::STATUS_PENDING)
                ->first();

            if (! $payment) {
                $payment = PaymentIntent::create([
                    'tenant_id' => $course->tenant_id,
                    'user_id' => $user->id,
                    'course_id' => $course->id,
                    'enrollment_id' => $enrollment->id,
                    'provider' => 'manual',
                    'amount_minor' => $course->priceMinor(),
                    'currency' => $course->currency,
                    'status' => PaymentIntent::STATUS_PENDING,
                    'payer_note' => $data['payer_note'] ?? null,
                ]);
            } elseif (! empty($data['payer_note'])) {
                $payment->update(['payer_note' => $data['payer_note']]);
            }

            return [
                'enrollment' => $enrollment,
                'payment' => $payment,
                'message' => 'To\'lov so\'rovi yaratildi. To\'lovni amalga oshirib, chekni yuklang — markaz tasdiqlagach kurs ochiladi.',
            ];
        });

        $enrollment = $result['enrollment']->refresh();

        return response()->json([
            'data' => [
                'enrollment' => Present::enrollment($enrollment),
                'payment' => $result['payment'] ? Present::payment($result['payment']->load('course', 'user', 'tenant'), withInstructions: true) : null,
                'payment_instructions' => $result['payment'] ? Present::paymentInstructions($course->tenant) : null,
                'payment_methods' => $result['payment'] ? app(PaymentProviderRegistry::class)->availableMethods() : [],
            ],
            'message' => $result['message'],
        ], $enrollment->wasRecentlyCreated ? 201 : 200);
    }

    public function myCourses(Request $request): JsonResponse
    {
        $rows = $request->user()->enrollments()
            ->with(['course' => fn ($q) => $q->withCount('lessons')->with(['tenant', 'instructor', 'category'])])
            ->latest()
            ->get()
            ->filter(fn (Enrollment $e) => $e->course !== null)
            ->map(fn (Enrollment $e) => Present::enrollment($e) + ['course' => Present::courseSummary($e->course)])
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function lesson(Request $request, Lesson $lesson): JsonResponse
    {
        $lesson->load(['course.tenant', 'section', 'video']);
        $user = $request->user();

        abort_unless($this->learning->canViewLesson($user, $lesson), 403, 'Bu darsni ko\'rish uchun kursga yoziling.');

        $progress = LessonProgress::where('lesson_id', $lesson->id)->where('user_id', $user->id)->first();

        return response()->json([
            'data' => Present::lesson($lesson) + [
                'progress' => [
                    'watched_seconds' => $progress?->watched_seconds ?? 0,
                    'completed' => $progress?->completed_at !== null,
                ],
            ],
        ]);
    }

    public function progress(Request $request, Lesson $lesson): JsonResponse
    {
        $data = $request->validate([
            'watched_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'completed' => ['required', 'boolean'],
        ]);

        $enrollment = $this->learning->activeEnrollment($request->user(), $lesson->course);
        abort_unless($enrollment !== null, 403, 'Natijani saqlash uchun kursga yozilgan bo\'lishingiz kerak.');

        $progress = $this->learning->recordProgress($enrollment, $lesson, $data['watched_seconds'], $data['completed']);

        return response()->json([
            'data' => [
                'lesson' => ['watched_seconds' => $progress->watched_seconds, 'completed' => $progress->completed_at !== null],
                'enrollment' => Present::enrollment($enrollment->refresh()),
            ],
            'message' => $data['completed'] ? 'Dars tugatildi.' : 'Natija saqlandi.',
        ]);
    }
}
