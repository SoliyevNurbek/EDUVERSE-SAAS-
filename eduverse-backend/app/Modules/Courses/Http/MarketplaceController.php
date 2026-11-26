<?php

namespace App\Modules\Courses\Http;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Category;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->withCount(['courses' => fn (Builder $q) => $q->publiclyVisible()])
            ->orderBy('position')
            ->get()
            ->map(fn (Category $c) => Present::category($c) + ['courses_count' => $c->courses_count]);

        return response()->json(['data' => $categories]);
    }

    public function courses(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'tenant' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'in:free,paid'],
            'level' => ['nullable', 'in:'.implode(',', Course::LEVELS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Course::query()
            ->publiclyVisible()
            ->with(['tenant', 'instructor', 'category'])
            ->withCount(['lessons', 'enrollments as students_count' => fn (Builder $q) => $q->where('status', Enrollment::STATUS_ACTIVE)])
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('title', 'like', '%'.$term.'%')
                ->orWhere('summary', 'like', '%'.$term.'%')))
            ->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('category', fn (Builder $c) => $c->where('slug', $slug)))
            ->when($filters['tenant'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('tenant', fn (Builder $t) => $t->where('slug', $slug)))
            ->when(($filters['price'] ?? null) === 'free', fn (Builder $q) => $q->where('price', 0))
            ->when(($filters['price'] ?? null) === 'paid', fn (Builder $q) => $q->where('price', '>', 0))
            ->when($filters['level'] ?? null, fn (Builder $q, string $level) => $q->where('level', $level))
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        $page = $query->cursorPaginate($filters['per_page'] ?? 12)->withQueryString();

        return response()->json([
            'data' => collect($page->items())->map(fn (Course $c) => Present::courseSummary($c))->all(),
            'meta' => [
                'next_cursor' => $page->nextCursor()?->encode(),
                'has_more' => $page->hasMorePages(),
            ],
        ]);
    }

    public function course(Request $request, Course $course, LearningService $learning): JsonResponse
    {
        abort_unless($course->isPublished() && $course->tenant?->isActive(), 404, 'Kurs topilmadi.');

        $course->load(['tenant', 'instructor', 'category', 'sections.lessons.video'])
            ->loadCount(['lessons', 'enrollments as students_count' => fn (Builder $q) => $q->where('status', Enrollment::STATUS_ACTIVE)]);

        $user = $request->user('sanctum');
        $enrollment = $user ? $course->enrollments()->where('user_id', $user->id)->first() : null;
        $fullAccess = $user && $enrollment?->isActive();
        $pending = $enrollment && ! $enrollment->isActive()
            ? PaymentIntent::where('enrollment_id', $enrollment->id)->where('status', PaymentIntent::STATUS_PENDING)->latest()->first()
            : null;

        return response()->json([
            'data' => Present::courseDetail($course, (bool) $fullAccess) + [
                'enrollment' => $enrollment ? Present::enrollment($enrollment) : null,
                'completed_lesson_ids' => $user && $enrollment ? $learning->completedLessonIds($user, $course) : [],
                'pending_payment' => $pending ? Present::payment($pending->load('course', 'user', 'tenant'), withInstructions: true) : null,
            ],
        ]);
    }

    public function tenant(Tenant $tenant): JsonResponse
    {
        abort_unless($tenant->isActive(), 404, 'O\'quv markazi topilmadi.');

        $courses = $tenant->courses()
            ->publiclyVisible()
            ->with(['tenant', 'instructor', 'category'])
            ->withCount('lessons')
            ->latest('published_at')
            ->get()
            ->map(fn (Course $c) => Present::courseSummary($c));

        return response()->json([
            'data' => Present::tenant($tenant, true) + ['courses' => $courses],
        ]);
    }

    public function tenants(): JsonResponse
    {
        $tenants = Tenant::where('status', Tenant::STATUS_ACTIVE)
            ->withCount(['courses' => fn (Builder $q) => $q->where('status', Course::STATUS_PUBLISHED)])
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $t) => Present::tenant($t, true) + ['courses_count' => $t->courses_count]);

        return response()->json(['data' => $tenants]);
    }
}
