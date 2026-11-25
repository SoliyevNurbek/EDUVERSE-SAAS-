<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

abstract class EduverseTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['www.youtube.com/oembed*' => Http::response([
            'title' => 'Sinov videosi',
            'author_name' => 'Sinov kanali',
            'author_url' => 'https://www.youtube.com/@sinov',
        ])]);
        Queue::fake();
    }

    protected function tenant(string $slug = 'markaz', array $attrs = []): Tenant
    {
        return Tenant::create($attrs + ['name' => ucfirst($slug), 'slug' => $slug, 'type' => 'center', 'status' => 'active']);
    }

    protected function member(Tenant $tenant, string $role, ?User $user = null): User
    {
        $user ??= User::factory()->create();
        $tenant->members()->attach($user->id, ['role' => $role]);

        return $user;
    }

    protected function publishedCourse(Tenant $tenant, User $teacher, string $price = '0', int $lessons = 2): Course
    {
        $course = new Course(['title' => 'Kurs '.uniqid(), 'slug' => 'kurs-'.uniqid(), 'price' => $price]);
        $course->tenant_id = $tenant->id;
        $course->instructor_user_id = $teacher->id;
        $course->status = Course::STATUS_PUBLISHED;
        $course->published_at = now();
        $course->save();

        $section = new CourseSection(['title' => 'Bo\'lim', 'position' => 1]);
        $section->tenant_id = $tenant->id;
        $section->course_id = $course->id;
        $section->save();

        for ($i = 1; $i <= $lessons; $i++) {
            $lesson = new Lesson(['title' => "Dars {$i}", 'position' => $i, 'is_preview' => $i === 1]);
            $lesson->tenant_id = $tenant->id;
            $lesson->course_id = $course->id;
            $lesson->section_id = $section->id;
            $lesson->save();
        }

        return $course;
    }
}
