<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Parents\Services\WeeklyReports;
use App\Modules\Scheduling\Models\AttendanceRecord;
use App\Modules\Scheduling\Models\ScheduleSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

class WeeklyReportTest extends EduverseTestCase
{
    public function test_parent_gets_one_weekly_report_per_center_with_activity(): void
    {
        Mail::fake();
        // Guruh dushanba ertalab ochiladi (darslar faqat kelajak uchun yaratiladi).
        $this->travelTo(CarbonImmutable::parse('2026-11-23 07:00', 'Asia/Tashkent'));

        $center = $this->tenant('markaz', ['name' => 'Bilim markazi']);
        $this->tenant('boshqa'); // farzand bu markazda o'qimaydi
        $admin = $this->member($center, User::ROLE_CENTER_ADMIN);
        $teacher = $this->member($center, User::ROLE_TEACHER);
        $student = User::factory()->create(['name' => 'Jasur']);
        $parent = User::factory()->create();
        ParentChildLink::create(['parent_user_id' => $parent->id, 'child_user_id' => $student->id, 'relationship' => 'ota', 'status' => 'active']);

        // Dushanba va payshanba darslari, shu haftaning dushanbasidan.
        $scheduleId = $this->actingAs($admin)->postJson('/api/v1/t/markaz/schedules', [
            'title' => 'Matematika 1-guruh', 'weekdays' => [1, 4], 'start_time' => '08:00', 'end_time' => '09:00',
            'starts_on' => '2026-11-23', 'teacher_id' => $teacher->uuid,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/t/markaz/schedules/{$scheduleId}/students", ['email' => $student->email])->assertOk();

        // Hisobot payshanba, Toshkent vaqti bilan 10:00 da.
        $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00', 'Asia/Tashkent'));
        $sessions = ScheduleSession::orderBy('starts_at')->take(2)->get();
        foreach ([[$sessions[0], AttendanceRecord::PRESENT], [$sessions[1], AttendanceRecord::ABSENT]] as [$session, $status]) {
            $record = new AttendanceRecord(['status' => $status]);
            $record->forceFill([
                'tenant_id' => $center->id, 'schedule_session_id' => $session->id,
                'student_user_id' => $student->id, 'marked_at' => now(),
            ])->save();
        }

        // Baholangan test va muddati yaqin uy vazifasi.
        $quiz = $this->actingAs($teacher)->postJson("/api/v1/t/markaz/schedules/{$scheduleId}/assignments", [
            'type' => 'quiz', 'title' => 'Kasrlar testi',
            'questions' => [['prompt' => '1/2+1/2?', 'options' => ['1', '2'], 'correct_option' => 0]],
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/t/markaz/assignments/{$quiz}/publish")->assertOk();
        $homework = $this->postJson("/api/v1/t/markaz/schedules/{$scheduleId}/assignments", [
            'type' => 'homework', 'title' => 'Uy vazifasi 5', 'due_at' => now()->addDays(3)->toIso8601String(),
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/t/markaz/assignments/{$homework}/publish")->assertOk();
        $this->actingAs($student)->postJson("/api/v1/assignments/{$quiz}/submit", ['answers' => [0]])->assertOk();

        $this->assertSame(1, app(WeeklyReports::class)->send());

        $report = UserNotification::where('user_id', $parent->id)->where('idempotency_key', 'like', 'weekly-report-%')->sole();
        $this->assertSame($center->id, $report->tenant_id);
        $this->assertStringContainsString('Haftalik hisobot: Jasur', $report->body);
        $this->assertStringContainsString('Bilim markazi · 23.11–29.11.2026', $report->body);
        $this->assertStringContainsString('Davomat: 1/2 dars (keldi 1, kelmadi 1)', $report->body);
        $this->assertStringContainsString('Kasrlar testi: 1/1', $report->body);
        $this->assertStringContainsString('Uy vazifasi 5', $report->body);

        // Qayta ishga tushirish takrorlamaydi.
        app(WeeklyReports::class)->send();
        $this->assertSame(1, UserNotification::where('idempotency_key', 'like', 'weekly-report-%')->count());

        // Faoliyatsiz hafta — xabar yo'q.
        $this->assertSame(0, app(WeeklyReports::class)->send(CarbonImmutable::parse('2027-03-01')));
    }

    public function test_pending_or_rejected_links_get_no_report(): void
    {
        $center = $this->tenant();
        $teacher = $this->member($center, User::ROLE_TEACHER);
        $course = $this->publishedCourse($center, $teacher);
        $student = User::factory()->create();
        ParentChildLink::create(['parent_user_id' => User::factory()->create()->id, 'child_user_id' => $student->id, 'relationship' => 'ona', 'status' => 'pending']);
        $this->actingAs($student)->postJson("/api/v1/courses/{$course->uuid}/enroll")->assertCreated();

        $this->assertSame(0, app(WeeklyReports::class)->send());
    }
}
