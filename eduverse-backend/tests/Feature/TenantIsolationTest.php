<?php

namespace Tests\Feature;

use App\Models\User;

class TenantIsolationTest extends EduverseTestCase
{
    public function test_teacher_cannot_manage_another_tenants_course(): void
    {
        $a = $this->tenant('markaz-a');
        $b = $this->tenant('markaz-b');
        $teacherA = $this->member($a, User::ROLE_TEACHER);
        $teacherB = $this->member($b, User::ROLE_TEACHER);
        $courseB = $this->publishedCourse($b, $teacherB);

        // Boshqa tenant yo'li orqali: ruxsat yo'q.
        $this->actingAs($teacherA)->getJson('/api/v1/t/markaz-b/studio/courses')->assertForbidden();

        // O'z tenant yo'li orqali boshqa tenant kursiga murojaat: topilmaydi.
        $this->getJson("/api/v1/t/markaz-a/studio/courses/{$courseB->uuid}")->assertNotFound();
        $this->patchJson("/api/v1/t/markaz-a/studio/courses/{$courseB->uuid}", ['title' => 'Buzildi'])->assertNotFound();

        $this->assertNotSame('Buzildi', $courseB->fresh()->title);
    }

    public function test_teacher_cannot_edit_colleagues_course_but_admin_can(): void
    {
        $tenant = $this->tenant();
        $owner = $this->member($tenant, User::ROLE_TEACHER);
        $colleague = $this->member($tenant, User::ROLE_TEACHER);
        $admin = $this->member($tenant, User::ROLE_CENTER_ADMIN);
        $course = $this->publishedCourse($tenant, $owner);

        $this->actingAs($colleague)->patchJson("/api/v1/t/markaz/studio/courses/{$course->uuid}", ['title' => 'Hamkasb'])
            ->assertForbidden();

        $this->actingAs($admin)->patchJson("/api/v1/t/markaz/studio/courses/{$course->uuid}", ['title' => 'Admin tahriri'])
            ->assertOk();
    }

    public function test_admin_of_one_tenant_cannot_see_other_tenants_payments(): void
    {
        $a = $this->tenant('markaz-a');
        $this->tenant('markaz-b');
        $adminA = $this->member($a, User::ROLE_CENTER_ADMIN);

        $this->actingAs($adminA)->getJson('/api/v1/t/markaz-b/admin/payments')->assertForbidden();
        $this->getJson('/api/v1/t/markaz-a/admin/payments')->assertOk();
    }

    public function test_suspended_tenant_is_hidden_and_locked(): void
    {
        $tenant = $this->tenant('markaz', ['status' => 'suspended']);
        $teacher = $this->member($tenant, User::ROLE_TEACHER);
        $this->publishedCourse($tenant, $teacher);

        $this->getJson('/api/v1/marketplace/courses')->assertJsonCount(0, 'data');
        $this->actingAs($teacher)->getJson('/api/v1/t/markaz/studio/courses')->assertForbidden();
    }

    public function test_platform_admin_creates_tenant_with_owner(): void
    {
        $admin = User::factory()->platformAdmin()->create();

        $this->actingAs($admin)->postJson('/api/v1/platform/tenants', [
            'name' => 'Yangi markaz',
            'slug' => 'yangi-markaz',
            'type' => 'center',
            'owner_email' => 'ega@markaz.uz',
        ])->assertCreated();

        $owner = User::where('email', 'ega@markaz.uz')->firstOrFail();
        $this->actingAs($owner)->getJson('/api/v1/t/yangi-markaz/admin/overview')->assertOk();

        $this->actingAs(User::factory()->create())->getJson('/api/v1/platform/tenants')->assertForbidden();
    }
}
