<?php

namespace App\Modules\Courses\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Courses\Models\Category;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use App\Modules\Video\Models\VideoAsset;
use App\Modules\Video\Services\YouTubeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * O'qituvchi studiyasi: kurs, bo'lim va darslarni boshqarish. Barcha yo'llar /t/{tenant}/studio ostida.
 */
class StudioController extends Controller
{
    public function index(Request $request, Tenant $tenant): JsonResponse
    {
        $user = $request->user();
        TenantAccess::requireStaff($user, $tenant);

        $isAdmin = $user->is_platform_admin || $user->hasTenantRole($tenant, User::ROLE_CENTER_ADMIN);

        $courses = $tenant->courses()
            ->with(['tenant', 'instructor', 'category'])
            ->withCount(['lessons', 'enrollments as students_count' => fn (Builder $q) => $q->where('status', Enrollment::STATUS_ACTIVE)])
            ->when(! $isAdmin, fn (Builder $q) => $q->where('instructor_user_id', $user->id))
            ->latest()
            ->get()
            ->map(fn (Course $c) => Present::courseSummary($c));

        return response()->json(['data' => $courses]);
    }

    public function store(Request $request, Tenant $tenant): JsonResponse
    {
        $user = $request->user();
        TenantAccess::requireStaff($user, $tenant);

        $data = $this->validateCourse($request);

        $course = new Course($this->courseAttributes($data));
        $course->tenant_id = $tenant->id;
        $course->instructor_user_id = $user->id;
        $course->slug = $this->uniqueSlug($tenant, $data['title']);
        $course->status = Course::STATUS_DRAFT;
        $course->save();

        return response()->json(['data' => $this->detail($course), 'message' => 'Kurs yaratildi.'], 201);
    }

    public function show(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        return response()->json(['data' => $this->detail($course)]);
    }

    public function update(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        $data = $this->validateCourse($request, partial: true);
        $course->fill($this->courseAttributes($data))->save();

        return response()->json(['data' => $this->detail($course), 'message' => 'Kurs saqlandi.']);
    }

    public function publish(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        if ($course->lessons()->count() === 0) {
            throw ValidationException::withMessages(['course' => 'Nashr qilish uchun kamida bitta dars qo\'shing.']);
        }

        $course->forceFill(['status' => Course::STATUS_PUBLISHED, 'published_at' => $course->published_at ?? now()])->save();

        return response()->json(['data' => $this->detail($course), 'message' => 'Kurs nashr qilindi.']);
    }

    public function unpublish(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        $course->forceFill(['status' => Course::STATUS_DRAFT])->save();

        return response()->json(['data' => $this->detail($course), 'message' => 'Kurs qoralamaga qaytarildi.']);
    }

    public function destroy(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        if ($course->enrollments()->exists()) {
            $course->forceFill(['status' => Course::STATUS_ARCHIVED])->save();

            return response()->json(['message' => 'Kursda o\'quvchilar bor, shuning uchun u arxivlandi.']);
        }

        $course->delete();

        return response()->json(['message' => 'Kurs o\'chirildi.']);
    }

    public function storeSection(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);

        $section = new CourseSection([
            'title' => $data['title'],
            'position' => (int) $course->sections()->max('position') + 1,
        ]);
        $section->tenant_id = $tenant->id;
        $section->course_id = $course->id;
        $section->save();

        return response()->json(['data' => $this->detail($course), 'message' => 'Bo\'lim qo\'shildi.'], 201);
    }

    public function updateSection(Request $request, Tenant $tenant, CourseSection $section): JsonResponse
    {
        TenantAccess::ensureBelongs($section, $tenant);
        TenantAccess::requireCourseManager($request->user(), $section->course);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);
        $section->update($data);

        return response()->json(['data' => $this->detail($section->course), 'message' => 'Bo\'lim saqlandi.']);
    }

    public function destroySection(Request $request, Tenant $tenant, CourseSection $section): JsonResponse
    {
        TenantAccess::ensureBelongs($section, $tenant);
        $course = $section->course;
        TenantAccess::requireCourseManager($request->user(), $course);

        $section->delete();

        return response()->json(['data' => $this->detail($course), 'message' => 'Bo\'lim o\'chirildi.']);
    }

    public function storeLesson(Request $request, Tenant $tenant, CourseSection $section, YouTubeService $youtube): JsonResponse
    {
        TenantAccess::ensureBelongs($section, $tenant);
        $course = $section->course;
        TenantAccess::requireCourseManager($request->user(), $course);

        $data = $this->validateLesson($request);

        $lesson = new Lesson([
            'title' => $data['title'],
            'content' => $data['content'] ?? null,
            'is_preview' => $data['is_preview'] ?? false,
            'duration_seconds' => isset($data['duration_minutes']) ? (int) $data['duration_minutes'] * 60 : null,
            'position' => (int) $section->lessons()->max('position') + 1,
        ]);
        $lesson->tenant_id = $tenant->id;
        $lesson->course_id = $course->id;
        $lesson->section_id = $section->id;
        if (! empty($data['video_id'])) {
            $this->attachPrivateVideo($lesson, $tenant, $data['video_id']);
        } else {
            $this->attachVideo($lesson, $tenant, $data['video_url'] ?? null, $youtube);
        }
        $lesson->save();

        return response()->json(['data' => $this->detail($course), 'message' => 'Dars qo\'shildi.'], 201);
    }

    public function updateLesson(Request $request, Tenant $tenant, Lesson $lesson, YouTubeService $youtube): JsonResponse
    {
        TenantAccess::ensureBelongs($lesson, $tenant);
        TenantAccess::requireCourseManager($request->user(), $lesson->course);

        $data = $this->validateLesson($request, partial: true);

        $lesson->fill(collect($data)->only(['title', 'content', 'is_preview'])->all());

        if (array_key_exists('duration_minutes', $data)) {
            $lesson->duration_seconds = $data['duration_minutes'] !== null ? (int) $data['duration_minutes'] * 60 : null;
        }

        if (! empty($data['video_id'])) {
            $this->attachPrivateVideo($lesson, $tenant, $data['video_id']);
        } elseif (array_key_exists('video_url', $data)) {
            $this->attachVideo($lesson, $tenant, $data['video_url'], $youtube);
        }

        $lesson->save();

        return response()->json(['data' => $this->detail($lesson->course), 'message' => 'Dars saqlandi.']);
    }

    public function destroyLesson(Request $request, Tenant $tenant, Lesson $lesson): JsonResponse
    {
        TenantAccess::ensureBelongs($lesson, $tenant);
        $course = $lesson->course;
        TenantAccess::requireCourseManager($request->user(), $course);

        $lesson->delete();

        return response()->json(['data' => $this->detail($course), 'message' => 'Dars o\'chirildi.']);
    }

    public function students(Request $request, Tenant $tenant, Course $course): JsonResponse
    {
        TenantAccess::ensureBelongs($course, $tenant);
        TenantAccess::requireCourseManager($request->user(), $course);

        $rows = $course->enrollments()->with('user')->latest()->get()
            ->map(fn (Enrollment $e) => Present::enrollment($e) + ['student' => Present::user($e->user, true)]);

        return response()->json(['data' => $rows]);
    }

    private function attachPrivateVideo(Lesson $lesson, Tenant $tenant, string $uuid): void
    {
        $video = VideoAsset::where('tenant_id', $tenant->id)
            ->where('provider', VideoAsset::PROVIDER_PRIVATE)
            ->where('uuid', $uuid)
            ->where('status', '!=', VideoAsset::STATUS_FAILED)
            ->first();

        if (! $video || $video->status === VideoAsset::STATUS_UPLOADING) {
            throw ValidationException::withMessages(['video_id' => 'Video topilmadi yoki yuklash tugallanmagan.']);
        }

        $lesson->video_asset_id = $video->id;

        if ($video->duration_seconds && ! $lesson->duration_seconds) {
            $lesson->duration_seconds = $video->duration_seconds;
        }
    }

    private function attachVideo(Lesson $lesson, Tenant $tenant, ?string $url, YouTubeService $youtube): void
    {
        if ($url === null || trim($url) === '') {
            $lesson->video_asset_id = null;

            return;
        }

        $videoId = YouTubeService::parseId($url);

        if (! $videoId) {
            throw ValidationException::withMessages(['video_url' => 'YouTube havolasi noto\'g\'ri. Masalan: https://www.youtube.com/watch?v=XXXXXXXXXXX']);
        }

        $asset = $youtube->createAsset($tenant, $videoId);
        $lesson->video_asset_id = $asset->id;

        // Kursga muqova berilmagan bo'lsa, birinchi videoning rasmi qo'yiladi.
        $course = $lesson->course ?? Course::find($lesson->course_id);

        if ($course && ! $course->thumbnail_url) {
            $course->forceFill(['thumbnail_url' => $asset->thumbnail_url])->save();
        }
    }

    private function validateCourse(Request $request, bool $partial = false): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'title' => [...$req, 'string', 'min:3', 'max:255'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'category' => ['nullable', 'string', Rule::exists('categories', 'slug')],
            'price' => [...($partial ? ['sometimes'] : []), 'nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'level' => ['nullable', Rule::in(Course::LEVELS)],
            'thumbnail_url' => ['nullable', 'url:https', 'max:1000'],
        ]);
    }

    private function courseAttributes(array $data): array
    {
        $attributes = collect($data)->only(['title', 'summary', 'description', 'level', 'thumbnail_url'])->all();

        if (array_key_exists('price', $data)) {
            $attributes['price'] = $data['price'] ?? 0;
        }

        if (array_key_exists('category', $data)) {
            $attributes['category_id'] = $data['category'] ? Category::where('slug', $data['category'])->value('id') : null;
        }

        return $attributes;
    }

    private function validateLesson(Request $request, bool $partial = false): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'title' => [...$req, 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:20000'],
            'video_url' => ['nullable', 'string', 'max:500'],
            // Yuklangan shaxsiy video (studio/videos). Berilsa video_url e'tiborga olinmaydi.
            'video_id' => ['nullable', 'uuid'],
            'is_preview' => ['sometimes', 'boolean'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);
    }

    private function uniqueSlug(Tenant $tenant, string $title): string
    {
        $base = Str::slug($title) ?: 'kurs';
        $slug = $base;
        $i = 2;

        while (Course::withTrashed()->where('tenant_id', $tenant->id)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function detail(Course $course): array
    {
        $course->refresh()->load(['tenant', 'instructor', 'category', 'sections.lessons.video'])->loadCount('lessons');

        return Present::courseDetail($course, true);
    }
}
