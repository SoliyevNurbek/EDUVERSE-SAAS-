<?php

namespace App\Modules\Shared;

use App\Models\User;
use App\Modules\Courses\Models\Category;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Models\Tenant;

/**
 * API javoblari uchun yagona ko'rinish (faqat ochiq maydonlar, UUID lar).
 */
class Present
{
    /** $withContact — email va telefon faqat egasi yoki markaz xodimlariga ko'rsatiladi. */
    public static function user(User $user, bool $withContact = false): array
    {
        return array_filter([
            'id' => $user->uuid,
            'name' => $user->name,
            'email' => $withContact ? $user->email : null,
            'phone' => $withContact ? $user->phone : null,
            'avatar_url' => $user->avatar_url,
        ], fn ($v) => $v !== null);
    }

    public static function tenant(Tenant $tenant, bool $full = false): array
    {
        $data = [
            'id' => $tenant->uuid,
            'slug' => $tenant->slug,
            'name' => $tenant->name,
            'type' => $tenant->type,
            'city' => $tenant->city,
        ];

        if ($full) {
            $data += [
                'status' => $tenant->status,
                'description' => $tenant->description,
                'phone' => $tenant->phone,
                'telegram_url' => $tenant->telegram_url,
                'website_url' => $tenant->website_url,
                'payment_instructions' => $tenant->payment_instructions,
            ];
        }

        return $data;
    }

    public static function category(Category $category): array
    {
        return [
            'id' => $category->uuid,
            'slug' => $category->slug,
            'name' => $category->name,
            'icon' => $category->icon,
        ];
    }

    public static function courseSummary(Course $course): array
    {
        return [
            'id' => $course->uuid,
            'title' => $course->title,
            'slug' => $course->slug,
            'summary' => $course->summary,
            'thumbnail_url' => $course->thumbnail_url,
            'price' => (string) $course->price,
            'currency' => $course->currency,
            'is_free' => $course->isFree(),
            'level' => $course->level,
            'language' => $course->language,
            'status' => $course->status,
            'lessons_count' => $course->lessons_count ?? $course->lessons()->count(),
            'students_count' => $course->students_count ?? null,
            'published_at' => $course->published_at?->toIso8601String(),
            'tenant' => $course->tenant ? self::tenant($course->tenant) : null,
            'instructor' => $course->instructor ? self::user($course->instructor) : null,
            'category' => $course->category ? self::category($course->category) : null,
        ];
    }

    /**
     * @param  bool  $withVideos  true bo'lsa barcha darslar videosi, aks holda faqat bepul ko'rish darslari
     */
    public static function courseDetail(Course $course, bool $withVideos = false): array
    {
        return self::courseSummary($course) + [
            'description' => $course->description,
            'sections' => $course->sections->map(fn (CourseSection $s) => self::section($s, $withVideos))->all(),
        ];
    }

    public static function section(CourseSection $section, bool $withVideos = false): array
    {
        return [
            'id' => $section->uuid,
            'title' => $section->title,
            'position' => $section->position,
            'lessons' => $section->lessons->map(fn (Lesson $l) => self::lessonOutline($l, $withVideos))->all(),
        ];
    }

    public static function lessonOutline(Lesson $lesson, bool $withVideo = false): array
    {
        $showVideo = $withVideo || $lesson->is_preview;

        return [
            'id' => $lesson->uuid,
            'title' => $lesson->title,
            'position' => $lesson->position,
            'duration_seconds' => $lesson->duration_seconds,
            'is_preview' => $lesson->is_preview,
            'has_video' => $lesson->video_asset_id !== null,
            'video' => $showVideo && $lesson->video ? $lesson->video->toPlayback() : null,
        ];
    }

    public static function lesson(Lesson $lesson): array
    {
        return self::lessonOutline($lesson, true) + [
            'content' => $lesson->content,
            'section' => ['id' => $lesson->section->uuid, 'title' => $lesson->section->title],
            'course' => ['id' => $lesson->course->uuid, 'title' => $lesson->course->title],
        ];
    }

    public static function enrollment(Enrollment $enrollment): array
    {
        return [
            'id' => $enrollment->uuid,
            'status' => $enrollment->status,
            'progress_percent' => $enrollment->progress_percent,
            'enrolled_at' => $enrollment->enrolled_at?->toIso8601String(),
            'completed_at' => $enrollment->completed_at?->toIso8601String(),
        ];
    }

    /** Markaz o'z rekvizitlarini yozmagan bo'lsa, umumiy matn qaytadi. */
    public static function paymentInstructions(?Tenant $tenant): string
    {
        return $tenant?->payment_instructions ?: (string) config('eduverse.payments.manual_instructions');
    }

    public static function payment(PaymentIntent $payment, bool $withInstructions = false): array
    {
        $data = [
            'id' => $payment->uuid,
            'provider' => $payment->provider,
            'amount' => $payment->amountDecimal(),
            'currency' => $payment->currency,
            'status' => $payment->status,
            'payer_note' => $payment->payer_note,
            'review_note' => $payment->review_note,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
            'course' => $payment->course ? ['id' => $payment->course->uuid, 'title' => $payment->course->title] : null,
            'payer' => $payment->user ? self::user($payment->user, true) : null,
            'receipt' => $payment->hasReceipt() ? [
                'name' => $payment->receipt_name,
                'mime' => $payment->receipt_mime,
                'size' => $payment->receipt_size,
                'uploaded_at' => $payment->receipt_uploaded_at?->toIso8601String(),
            ] : null,
        ];

        if ($withInstructions) {
            $data['payment_instructions'] = $payment->isPending() ? self::paymentInstructions($payment->tenant) : null;
        }

        return $data;
    }
}
