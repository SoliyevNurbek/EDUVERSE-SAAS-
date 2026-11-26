<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Models\Tenant;

abstract class PaymentsTestCase extends EduverseTestCase
{
    protected Tenant $center;

    protected User $admin;

    protected User $student;

    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->center = $this->tenant();
        $teacher = $this->member($this->center, User::ROLE_TEACHER);
        $this->admin = $this->member($this->center, User::ROLE_CENTER_ADMIN);
        $this->course = $this->publishedCourse($this->center, $teacher, '250000');
        $this->student = User::factory()->create();
    }

    protected function pendingPayment(): PaymentIntent
    {
        $uuid = $this->actingAs($this->student)
            ->postJson("/api/v1/courses/{$this->course->uuid}/enroll")
            ->assertCreated()
            ->json('data.payment.id');

        return PaymentIntent::where('uuid', $uuid)->firstOrFail();
    }

    protected function lockedLessonStatus(): int
    {
        $lesson = $this->course->lessons()->where('is_preview', false)->first();

        return $this->actingAs($this->student)->getJson("/api/v1/lessons/{$lesson->uuid}")->status();
    }
}
