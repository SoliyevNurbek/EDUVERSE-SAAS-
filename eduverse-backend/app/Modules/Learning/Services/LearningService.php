<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Telegram\Services\TelegramNotifier;

class LearningService
{
    public function __construct(private readonly TelegramNotifier $telegram) {}

    public function activeEnrollment(User $user, Course $course): ?Enrollment
    {
        return Enrollment::where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->first();
    }

    public function canViewLesson(?User $user, Lesson $lesson): bool
    {
        if ($lesson->is_preview) {
            return true;
        }

        if (! $user) {
            return false;
        }

        $course = $lesson->course;

        return $user->is_platform_admin
            || $user->hasTenantRole($course->tenant, User::ROLE_CENTER_ADMIN, User::ROLE_TEACHER)
            || $this->activeEnrollment($user, $course) !== null;
    }

    public function activate(Enrollment $enrollment): void
    {
        $enrollment->forceFill([
            'status' => Enrollment::STATUS_ACTIVE,
            'enrolled_at' => $enrollment->enrolled_at ?? now(),
        ])->save();

        $course = $enrollment->course;
        $student = $enrollment->user;

        $this->telegram->notify(
            $student,
            "✅ Siz «{$course->title}» kursiga yozildingiz. Omad tilaymiz!",
            'enrollment-active-'.$enrollment->uuid,
            $enrollment->tenant_id,
        );

        foreach ($student->activeParents as $parent) {
            $this->telegram->notify(
                $parent,
                "👨‍👩‍👧 Farzandingiz {$student->name} «{$course->title}» kursiga yozildi.",
                'enrollment-active-'.$enrollment->uuid.'-parent-'.$parent->uuid,
                $enrollment->tenant_id,
            );
        }
    }

    /** To'lov bekor qilinganda kursga kirish yopiladi (progress saqlanib qoladi). */
    public function deactivate(Enrollment $enrollment): void
    {
        $enrollment->forceFill(['status' => Enrollment::STATUS_CANCELLED])->save();
    }

    public function recordProgress(Enrollment $enrollment, Lesson $lesson, int $watchedSeconds, bool $completed): LessonProgress
    {
        $progress = LessonProgress::firstOrNew([
            'lesson_id' => $lesson->id,
            'user_id' => $enrollment->user_id,
        ]);

        $progress->tenant_id = $lesson->tenant_id;
        $progress->watched_seconds = max((int) $progress->watched_seconds, $watchedSeconds);

        if ($completed && ! $progress->completed_at) {
            $progress->completed_at = now();
        }

        $progress->save();

        $this->recalculate($enrollment);

        return $progress;
    }

    public function recalculate(Enrollment $enrollment): void
    {
        $total = Lesson::where('course_id', $enrollment->course_id)->count();
        $done = LessonProgress::where('user_id', $enrollment->user_id)
            ->whereNotNull('completed_at')
            ->whereIn('lesson_id', Lesson::where('course_id', $enrollment->course_id)->select('id'))
            ->count();

        $percent = $total > 0 ? (int) floor($done * 100 / $total) : 0;
        $wasCompleted = $enrollment->completed_at !== null;

        $enrollment->progress_percent = $percent;

        if ($percent >= 100 && ! $wasCompleted) {
            $enrollment->completed_at = now();
        }

        $enrollment->save();

        if ($percent >= 100 && ! $wasCompleted) {
            $student = $enrollment->user;
            $title = $enrollment->course->title;

            $this->telegram->notify($student, "🎓 Tabriklaymiz! «{$title}» kursini to'liq tugatdingiz.", 'course-completed-'.$enrollment->uuid, $enrollment->tenant_id);

            foreach ($student->activeParents as $parent) {
                $this->telegram->notify(
                    $parent,
                    "🎓 Farzandingiz {$student->name} «{$title}» kursini to'liq tugatdi.",
                    'course-completed-'.$enrollment->uuid.'-parent-'.$parent->uuid,
                    $enrollment->tenant_id,
                );
            }
        }
    }

    /** Foydalanuvchining kurs bo'yicha tugatgan dars UUID lari. */
    public function completedLessonIds(User $user, Course $course): array
    {
        return Lesson::where('course_id', $course->id)
            ->whereIn('id', LessonProgress::where('user_id', $user->id)->whereNotNull('completed_at')->select('lesson_id'))
            ->pluck('uuid')
            ->all();
    }
}
