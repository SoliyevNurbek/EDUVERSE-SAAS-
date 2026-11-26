<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Video\Services\YouTubeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class CourseFlowTest extends EduverseTestCase
{
    public function test_teacher_builds_and_publishes_course_with_youtube_lesson(): void
    {
        $tenant = $this->tenant();
        $teacher = $this->member($tenant, User::ROLE_TEACHER);

        $course = $this->actingAs($teacher)->postJson('/api/v1/t/markaz/studio/courses', [
            'title' => 'Algebra asoslari',
            'price' => '150000',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');

        $courseId = $course->json('data.id');

        $this->postJson("/api/v1/t/markaz/studio/courses/{$courseId}/publish")
            ->assertUnprocessable();

        $section = $this->postJson("/api/v1/t/markaz/studio/courses/{$courseId}/sections", ['title' => 'Kirish'])
            ->assertCreated();
        $sectionId = $section->json('data.sections.0.id');

        $this->postJson("/api/v1/t/markaz/studio/sections/{$sectionId}/lessons", [
            'title' => '1-dars',
            'video_url' => 'https://youtu.be/bzJQ6qOP_Ic',
            'is_preview' => true,
        ])->assertCreated()
            ->assertJsonPath('data.sections.0.lessons.0.video.youtube_id', 'bzJQ6qOP_Ic')
            ->assertJsonPath('data.sections.0.lessons.0.video.author_name', 'Sinov kanali');

        $this->postJson("/api/v1/t/markaz/studio/sections/{$sectionId}/lessons", [
            'title' => 'Xato havola',
            'video_url' => 'https://example.com/video',
        ])->assertUnprocessable()->assertJsonValidationErrors('video_url');

        $this->postJson("/api/v1/t/markaz/studio/courses/{$courseId}/publish")
            ->assertOk()->assertJsonPath('data.status', 'published');

        $this->getJson('/api/v1/marketplace/courses')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Algebra asoslari')
            ->assertJsonPath('data.0.price', '150000.00');
    }

    public function test_youtube_url_parsing(): void
    {
        foreach ([
            'https://www.youtube.com/watch?v=bzJQ6qOP_Ic',
            'https://youtube.com/watch?feature=share&v=bzJQ6qOP_Ic',
            'https://youtu.be/bzJQ6qOP_Ic?t=10',
            'https://www.youtube.com/shorts/bzJQ6qOP_Ic',
            'https://www.youtube.com/embed/bzJQ6qOP_Ic',
            'bzJQ6qOP_Ic',
        ] as $url) {
            $this->assertSame('bzJQ6qOP_Ic', YouTubeService::parseId($url), $url);
        }

        $this->assertNull(YouTubeService::parseId('https://vimeo.com/123'));
    }

    public function test_drafts_are_hidden_from_marketplace(): void
    {
        $tenant = $this->tenant();
        $teacher = $this->member($tenant, User::ROLE_TEACHER);
        $course = $this->publishedCourse($tenant, $teacher);
        $course->forceFill(['status' => Course::STATUS_DRAFT])->save();

        $this->getJson('/api/v1/marketplace/courses')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/marketplace/courses/{$course->uuid}")->assertNotFound();
    }

    public function test_free_enrollment_unlocks_lessons_and_tracks_progress(): void
    {
        $tenant = $this->tenant();
        $teacher = $this->member($tenant, User::ROLE_TEACHER);
        $course = $this->publishedCourse($tenant, $teacher);
        $student = User::factory()->create();
        $locked = $course->lessons()->where('is_preview', false)->first();

        $this->actingAs($student)->getJson("/api/v1/lessons/{$locked->uuid}")->assertForbidden();

        $this->postJson("/api/v1/courses/{$course->uuid}/enroll")
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'active');

        $this->getJson("/api/v1/lessons/{$locked->uuid}")->assertOk();

        foreach ($course->lessons as $lesson) {
            $this->postJson("/api/v1/lessons/{$lesson->uuid}/progress", ['watched_seconds' => 60, 'completed' => true])->assertOk();
        }

        $this->getJson('/api/v1/student/courses')
            ->assertOk()
            ->assertJsonPath('data.0.progress_percent', 100);
    }

    public function test_paid_enrollment_waits_for_admin_confirmation(): void
    {
        $tenant = $this->tenant();
        $teacher = $this->member($tenant, User::ROLE_TEACHER);
        $admin = $this->member($tenant, User::ROLE_CENTER_ADMIN);
        $course = $this->publishedCourse($tenant, $teacher, '250000');
        $student = User::factory()->create();
        $locked = $course->lessons()->where('is_preview', false)->first();

        $payment = $this->actingAs($student)->postJson("/api/v1/courses/{$course->uuid}/enroll", ['payer_note' => 'Chek #123'])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'pending_payment')
            ->assertJsonPath('data.payment.amount', '250000.00')
            ->json('data.payment.id');

        $this->getJson("/api/v1/lessons/{$locked->uuid}")->assertForbidden();

        // O'quvchi to'lovni o'zi tasdiqlay olmaydi.
        $this->postJson("/api/v1/t/markaz/admin/payments/{$payment}/confirm")->assertForbidden();

        // Chek yuklanmaguncha admin ham tasdiqlay olmaydi.
        $this->actingAs($admin)->postJson("/api/v1/t/markaz/admin/payments/{$payment}/confirm")->assertUnprocessable();

        Storage::fake('local');
        $this->actingAs($student)->post("/api/v1/payments/{$payment}/receipt", [
            'receipt' => UploadedFile::fake()->image('chek.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($admin)->postJson("/api/v1/t/markaz/admin/payments/{$payment}/confirm")
            ->assertOk()->assertJsonPath('data.status', 'paid');

        $this->postJson("/api/v1/t/markaz/admin/payments/{$payment}/confirm")->assertUnprocessable();

        $this->actingAs($student)->getJson("/api/v1/lessons/{$locked->uuid}")->assertOk();
    }
}
