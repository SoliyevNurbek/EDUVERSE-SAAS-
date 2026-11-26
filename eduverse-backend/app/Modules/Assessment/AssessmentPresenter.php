<?php

namespace App\Modules\Assessment;

use App\Modules\Assessment\Models\Assignment;
use App\Modules\Assessment\Models\AssignmentSubmission;
use App\Modules\Shared\Present;

class AssessmentPresenter
{
    /**
     * @param  bool  $revealAnswers  To'g'ri javoblarni ko'rsatish: o'qituvchiga har doim,
     *                               o'quvchiga faqat testni topshirgandan keyin.
     */
    public static function assignment(Assignment $a, bool $withQuestions = false, bool $revealAnswers = false): array
    {
        $data = [
            'id' => $a->uuid,
            'type' => $a->type,
            'title' => $a->title,
            'description' => $a->description,
            'due_at' => $a->due_at?->toIso8601String(),
            'is_overdue' => $a->isOverdue(),
            'max_score' => $a->max_score,
            'status' => $a->status,
            'published_at' => $a->published_at?->toIso8601String(),
            'created_at' => $a->created_at?->toIso8601String(),
        ];

        if ($a->relationLoaded('schedule') && $a->schedule) {
            $data['schedule'] = ['id' => $a->schedule->uuid, 'title' => $a->schedule->title];
        }

        if ($a->relationLoaded('tenant') && $a->tenant) {
            $data['tenant'] = Present::tenant($a->tenant);
        }

        if (isset($a->submissions_count)) {
            $data['submissions_count'] = (int) $a->submissions_count;
        }

        if ($withQuestions && $a->isQuiz()) {
            $data['questions'] = $a->questions->map(fn ($q) => array_filter([
                'position' => $q->position,
                'prompt' => $q->prompt,
                'options' => $q->options,
                'points' => $q->points,
                'correct_option' => $revealAnswers ? $q->correct_option : null,
            ], fn ($v) => $v !== null))->values()->all();
        }

        return $data;
    }

    public static function submission(?AssignmentSubmission $s, bool $withStudent = false): ?array
    {
        if (! $s) {
            return null;
        }

        $data = [
            'id' => $s->uuid,
            'status' => $s->status,
            'answer_text' => $s->answer_text,
            'answers' => $s->answers,
            'score' => $s->score,
            'feedback' => $s->feedback,
            'is_late' => $s->is_late,
            'submitted_at' => $s->submitted_at?->toIso8601String(),
            'graded_at' => $s->graded_at?->toIso8601String(),
        ];

        if ($withStudent && $s->relationLoaded('student')) {
            $data['student'] = Present::user($s->student);
        }

        return $data;
    }
}
