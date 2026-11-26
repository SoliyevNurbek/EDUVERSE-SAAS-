<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Scheduling\Models\ScheduleSession;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

class SchedulingTest extends EduverseTestCase
{
    private Tenant $center;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-12-01 seshanba, 08:00 Toshkent vaqti (03:00 UTC).
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00', 'Asia/Tashkent'));

        $this->center = $this->tenant();
        $this->admin = $this->member($this->center, User::ROLE_CENTER_ADMIN);
        $this->teacher = $this->member($this->center, User::ROLE_TEACHER);
    }

    private function createSchedule(array $over = [], ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->admin)->postJson('/api/v1/t/markaz/schedules', $over + [
            'title' => 'Matematika — 1-guruh',
            'location' => '3-xona',
            'weekdays' => [1, 3, 5],
            'start_time' => '14:00',
            'end_time' => '15:30',
            'starts_on' => '2026-12-01',
            'teacher_id' => $this->teacher->uuid,
        ])->assertCreated()->json('data');
    }

    private function studentWithParent(): array
    {
        $student = User::factory()->create();
        $parent = User::factory()->create();
        ParentChildLink::create(['parent_user_id' => $parent->id, 'child_user_id' => $student->id, 'relationship' => 'ona', 'status' => 'active']);
        TelegramAccount::create(['user_id' => $parent->id, 'chat_id' => '555', 'linked_at' => now()]);

        return [$student, $parent];
    }

    public function test_weekly_rule_generates_sessions_in_local_time(): void
    {
        $data = $this->createSchedule();

        $sessions = ScheduleSession::orderBy('starts_at')->get();
        $this->assertCount(24, $sessions); // 8 hafta × 3 kun
        $this->assertSame('2026-12-02T09:00:00+00:00', $sessions->first()->starts_at->toIso8601String()); // chorshanba 14:00 Toshkent
        $this->assertSame('2026-12-02T10:30:00+00:00', $sessions->first()->ends_at->toIso8601String());
        $this->assertSame([1, 3, 5], $sessions->map(fn ($s) => $s->starts_at->setTimezone('Asia/Tashkent')->isoWeekday())->unique()->sort()->values()->all());
        $this->assertSame($this->teacher->uuid, $data['teacher']['id']);

        // Kunlar o'zgarsa, kelgusi darslar qayta tuziladi (Se/Pa).
        $this->patchJson("/api/v1/t/markaz/schedules/{$data['id']}", ['weekdays' => [2, 4]])->assertOk();
        $this->assertSame(17, ScheduleSession::count());
        $this->assertSame([2, 4], ScheduleSession::get()->map(fn ($s) => $s->starts_at->setTimezone('Asia/Tashkent')->isoWeekday())->unique()->sort()->values()->all());

        // Arxivlansa, kelgusi darslar olib tashlanadi.
        $this->patchJson("/api/v1/t/markaz/schedules/{$data['id']}", ['status' => 'archived'])->assertOk();
        $this->assertSame(0, ScheduleSession::count());
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/t/markaz/schedules', [
            'title' => 'X', 'weekdays' => [8], 'start_time' => '15:00', 'end_time' => '14:00', 'starts_on' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['weekdays.0']);

        $this->postJson('/api/v1/t/markaz/schedules', [
            'title' => 'Guruh', 'weekdays' => [1], 'start_time' => '15:00', 'end_time' => '14:00', 'starts_on' => '2026-12-01',
        ])->assertJsonValidationErrors(['end_time']);
    }

    public function test_access_rules(): void
    {
        $mine = $this->createSchedule([], $this->teacher);
        $this->assertSame($this->teacher->uuid, $mine['teacher']['id']);

        $otherTeacher = $this->member($this->center, User::ROLE_TEACHER);
        $theirs = $this->createSchedule(['title' => 'Boshqa', 'teacher_id' => null], $otherTeacher);

        // O'qituvchi faqat o'z guruhini ko'radi va boshqaradi.
        $this->actingAs($this->teacher)->getJson('/api/v1/t/markaz/schedules')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/t/markaz/schedules/{$theirs['id']}")->assertForbidden();

        // Admin hammasini ko'radi.
        $this->actingAs($this->admin)->getJson('/api/v1/t/markaz/schedules')->assertJsonCount(2, 'data');

        // O'quvchi va boshqa markaz admini kira olmaydi.
        $student = $this->member($this->center, User::ROLE_STUDENT);
        $this->actingAs($student)->getJson('/api/v1/t/markaz/schedules')->assertForbidden();

        $other = $this->tenant('boshqa');
        $otherAdmin = $this->member($other, User::ROLE_CENTER_ADMIN);
        $this->actingAs($otherAdmin)->getJson("/api/v1/t/boshqa/schedules/{$mine['id']}")->assertNotFound();
        $session = ScheduleSession::first();
        $this->getJson("/api/v1/t/boshqa/sessions/{$session->uuid}/attendance")->assertNotFound();
        $this->getJson("/api/v1/t/markaz/schedules/{$mine['id']}")->assertForbidden();
    }

    public function test_roster_and_attendance_notifies_parent_once(): void
    {
        [$student, $parent] = $this->studentWithParent();
        $schedule = $this->createSchedule();

        $this->postJson("/api/v1/t/markaz/schedules/{$schedule['id']}/students", ['phone' => $student->phone])
            ->assertOk()->assertJsonCount(1, 'data.students');
        $this->assertTrue($student->hasTenantRole($this->center, User::ROLE_STUDENT));

        $session = ScheduleSession::orderBy('starts_at')->first();
        $url = "/api/v1/t/markaz/sessions/{$session->uuid}/attendance";
        $absent = ['records' => [['student_id' => $student->uuid, 'status' => 'absent']]];

        // Dars hali uzoq — davomat ochilmagan.
        $this->putJson($url, $absent)->assertUnprocessable();

        $this->travelTo($session->starts_at->copy()->addMinutes(5));

        // Guruhda bo'lmagan o'quvchi belgilanmaydi.
        $stranger = User::factory()->create();
        $this->putJson($url, ['records' => [['student_id' => $stranger->uuid, 'status' => 'present']]])->assertUnprocessable();

        $this->putJson($url, $absent)->assertOk()->assertJsonPath('data.students.0.attendance.status', 'absent');
        $this->putJson($url, $absent)->assertOk(); // qayta yuborish — yangi xabar yo'q

        $messages = TelegramMessage::where('user_id', $parent->id)->get();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('kelmadi', $messages->first()->text);

        // "Keldi" ga o'zgartirilsa ota-onaga ogohlantirish yuborilmaydi.
        $this->putJson($url, ['records' => [['student_id' => $student->uuid, 'status' => 'present']]])->assertOk();
        $this->assertSame(1, TelegramMessage::where('user_id', $parent->id)->count());

        // Hisobot va o'quvchi statistikasi.
        $this->getJson("/api/v1/t/markaz/schedules/{$schedule['id']}/attendance-report")
            ->assertOk()
            ->assertJsonPath('data.students.0.stats.present', 1)
            ->assertJsonPath('data.students.0.stats.attendance_rate', 100);

        // Davomati bor guruhni o'chirib bo'lmaydi.
        $this->deleteJson("/api/v1/t/markaz/schedules/{$schedule['id']}")->assertUnprocessable();
    }

    public function test_student_and_parent_timetable(): void
    {
        [$student, $parent] = $this->studentWithParent();
        $schedule = $this->createSchedule();
        Schedule::where('uuid', $schedule['id'])->first()->students()->attach($student->id, ['tenant_id' => $this->center->id]);

        $this->actingAs($student)->getJson('/api/v1/student/timetable')
            ->assertOk()
            ->assertJsonPath('data.0.schedule.title', 'Matematika — 1-guruh')
            ->assertJsonPath('data.0.location', '3-xona')
            ->assertJsonPath('data.0.my_attendance', null);

        $link = ParentChildLink::first();
        $this->actingAs($parent)->getJson("/api/v1/parent/children/{$link->uuid}/timetable")->assertOk()->assertJsonCount(5, 'data'); // 2-13 dekabr: Chor/Ju/Du/Chor/Ju
        $this->getJson("/api/v1/parent/children/{$link->uuid}/attendance")->assertOk()->assertJsonPath('data.0.schedule.title', 'Matematika — 1-guruh');

        // Boshqa ota-ona ko'ra olmaydi.
        $this->actingAs(User::factory()->create())->getJson("/api/v1/parent/children/{$link->uuid}/timetable")->assertNotFound();

        // Guruhda bo'lmagan o'quvchining jadvali bo'sh.
        $this->actingAs(User::factory()->create())->getJson('/api/v1/student/timetable')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_cancel_session_and_reminders(): void
    {
        [$student, $parent] = $this->studentWithParent();
        TelegramAccount::create(['user_id' => $student->id, 'chat_id' => '777', 'linked_at' => now()]);
        $schedule = $this->createSchedule();
        Schedule::where('uuid', $schedule['id'])->first()->students()->attach($student->id, ['tenant_id' => $this->center->id]);

        [$first, $second] = ScheduleSession::orderBy('starts_at')->take(2)->get()->all();

        $this->patchJson("/api/v1/t/markaz/sessions/{$first->uuid}", ['status' => 'cancelled'])->assertOk();
        $this->assertSame(2, TelegramMessage::where('text', 'like', '%bekor qilindi%')->count()); // o'quvchi + ota-ona

        // Qayta generatsiya bekor qilingan darsni tiklamaydi.
        $this->artisan('eduverse:schedules-extend')->assertSuccessful();
        $this->assertTrue($first->refresh()->isCancelled());

        // Eslatma: ikkinchi darsdan 30 daqiqa oldin.
        $this->travelTo($second->starts_at->copy()->subMinutes(30));
        $this->artisan('eduverse:lesson-reminders')->assertSuccessful();
        $this->artisan('eduverse:lesson-reminders')->assertSuccessful(); // takror — yangi xabar yo'q

        $reminders = TelegramMessage::where('text', 'like', '%Eslatma%')->get();
        $this->assertCount(2, $reminders);
        $this->assertStringContainsString('14:00', $reminders->first()->text);
        $this->assertNotNull($second->refresh()->reminded_at);
    }

    public function test_extra_session_and_reschedule(): void
    {
        $schedule = $this->createSchedule();

        $this->postJson("/api/v1/t/markaz/schedules/{$schedule['id']}/sessions", [
            'starts_at' => '2026-12-06 10:00', 'ends_at' => '2026-12-06 11:30', 'topic' => 'Qo\'shimcha dars',
        ])->assertCreated()->assertJsonPath('data.starts_at', '2026-12-06T05:00:00+00:00')->assertJsonPath('data.is_manual', true);

        // O'sha vaqtga ikkinchi dars qo'shilmaydi.
        $this->postJson("/api/v1/t/markaz/schedules/{$schedule['id']}/sessions", [
            'starts_at' => '2026-12-06 10:00', 'ends_at' => '2026-12-06 11:00',
        ])->assertUnprocessable();

        // Qayta generatsiya qo'lda qo'shilgan darsni o'chirmaydi.
        $this->artisan('eduverse:schedules-extend')->assertSuccessful();
        $this->assertSame(25, ScheduleSession::count());

        $first = ScheduleSession::where('is_manual', false)->orderBy('starts_at')->first();
        $this->patchJson("/api/v1/t/markaz/sessions/{$first->uuid}", ['starts_at' => '2026-12-02 16:00', 'ends_at' => '2026-12-02 17:30'])
            ->assertOk()->assertJsonPath('data.starts_at', '2026-12-02T11:00:00+00:00');
    }
}
