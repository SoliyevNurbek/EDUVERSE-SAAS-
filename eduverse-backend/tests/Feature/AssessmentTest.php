<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Assessment\Models\AssignmentSubmission;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;

class AssessmentTest extends EduverseTestCase
{
    private Tenant $center;

    private User $admin;

    private User $teacher;

    private User $student;

    private User $parent;

    private string $scheduleId;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->center = $this->tenant();
        $this->admin = $this->member($this->center, User::ROLE_CENTER_ADMIN);
        $this->teacher = $this->member($this->center, User::ROLE_TEACHER);
        $this->student = User::factory()->create();
        $this->parent = User::factory()->create();
        ParentChildLink::create(['parent_user_id' => $this->parent->id, 'child_user_id' => $this->student->id, 'relationship' => 'ota', 'status' => 'active']);

        $this->scheduleId = $this->actingAs($this->admin)->postJson('/api/v1/t/markaz/schedules', [
            'title' => 'Matematika 1-guruh', 'weekdays' => [1, 3], 'start_time' => '14:00', 'end_time' => '15:30',
            'starts_on' => now()->toDateString(), 'teacher_id' => $this->teacher->uuid,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/t/markaz/schedules/{$this->scheduleId}/students", ['email' => $this->student->email])->assertOk();
    }

    private function quiz(): array
    {
        return [
            'type' => 'quiz',
            'title' => 'Kasrlar testi',
            'questions' => [
                ['prompt' => '1/2 + 1/2 = ?', 'options' => ['1', '2', '1/4'], 'correct_option' => 0, 'points' => 2],
                ['prompt' => '3/4 nechchi foiz?', 'options' => ['34%', '75%'], 'correct_option' => 1],
            ],
        ];
    }

    public function test_quiz_hides_answers_scores_on_server_and_notifies(): void
    {
        $base = "/api/v1/t/markaz/schedules/{$this->scheduleId}/assignments";
        $created = $this->actingAs($this->teacher)->postJson($base, $this->quiz())
            ->assertCreated()->assertJsonPath('data.max_score', 3)->assertJsonPath('data.status', 'draft')->json('data');
        $id = $created['id'];

        // Qoralama o'quvchiga ko'rinmaydi.
        $this->actingAs($this->student)->getJson("/api/v1/assignments/{$id}")->assertNotFound();
        $this->actingAs($this->student)->getJson('/api/v1/student/assignments')->assertJsonCount(0, 'data');

        $this->actingAs($this->teacher)->postJson("/api/v1/t/markaz/assignments/{$id}/publish")->assertOk();
        $this->assertTrue(UserNotification::where('user_id', $this->student->id)->where('body', 'like', '%Kasrlar testi%')->exists());

        // Topshirishdan oldin to'g'ri javob yuborilmaydi.
        $before = $this->actingAs($this->student)->getJson("/api/v1/assignments/{$id}")->assertOk();
        $this->assertArrayNotHasKey('correct_option', $before->json('data.questions.0'));
        $this->assertNull($before->json('data.submission'));

        // Mijoz yuborgan «ball» e'tiborga olinmaydi — server o'zi hisoblaydi.
        $this->postJson("/api/v1/assignments/{$id}/submit", ['answers' => [0, 0], 'score' => 999])
            ->assertOk()->assertJsonPath('data.score', 2)->assertJsonPath('data.status', 'graded');
        $this->postJson("/api/v1/assignments/{$id}/submit", ['answers' => [0, 1]])->assertUnprocessable();

        $after = $this->getJson("/api/v1/assignments/{$id}")->assertOk();
        $this->assertSame(1, $after->json('data.questions.1.correct_option'));

        // Ota-onaga natija haqida xabar.
        $this->assertTrue(UserNotification::where('user_id', $this->parent->id)->where('body', 'like', '%2/3%')->exists());

        // Savollarni topshirilgandan keyin o'zgartirib bo'lmaydi, o'chirib ham bo'lmaydi.
        $this->actingAs($this->teacher)->patchJson("/api/v1/t/markaz/assignments/{$id}", ['questions' => $this->quiz()['questions']])->assertUnprocessable();
        $this->deleteJson("/api/v1/t/markaz/assignments/{$id}")->assertUnprocessable();
    }

    public function test_homework_submit_resubmit_grade(): void
    {
        $id = $this->actingAs($this->teacher)->postJson("/api/v1/t/markaz/schedules/{$this->scheduleId}/assignments", [
            'type' => 'homework', 'title' => 'Insho', 'max_score' => 10, 'due_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/t/markaz/assignments/{$id}/publish")->assertOk();

        $this->actingAs($this->student)->postJson("/api/v1/assignments/{$id}/submit", ['answer_text' => '  '])->assertUnprocessable();
        $this->postJson("/api/v1/assignments/{$id}/submit", ['answer_text' => 'Birinchi'])->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->postJson("/api/v1/assignments/{$id}/submit", ['answer_text' => 'Tuzatilgan javob'])->assertOk();
        $this->assertSame(1, AssignmentSubmission::count());

        $roster = $this->actingAs($this->teacher)->getJson("/api/v1/t/markaz/assignments/{$id}")->assertOk()
            ->assertJsonPath('data.roster.0.submission.answer_text', 'Tuzatilgan javob');
        $submissionId = $roster->json('data.roster.0.submission.id');

        $this->putJson("/api/v1/t/markaz/submissions/{$submissionId}/grade", ['score' => 11])->assertUnprocessable();
        $this->putJson("/api/v1/t/markaz/submissions/{$submissionId}/grade", ['score' => 9, 'feedback' => 'Yaxshi'])
            ->assertOk()->assertJsonPath('data.score', 9);

        $this->assertTrue(UserNotification::where('user_id', $this->student->id)->where('body', 'like', '%9/10%Yaxshi%')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->parent->id)->where('body', 'like', '%9/10%')->exists());

        // Baholangandan keyin qayta topshirib bo'lmaydi.
        $this->actingAs($this->student)->postJson("/api/v1/assignments/{$id}/submit", ['answer_text' => 'Yana'])->assertUnprocessable();

        // Ota-ona farzandining natijasini ko'radi, begona ota-ona ko'rmaydi.
        $link = ParentChildLink::first();
        $this->actingAs($this->parent)->getJson("/api/v1/parent/children/{$link->uuid}/assignments")
            ->assertOk()->assertJsonPath('data.0.submission.score', 9);
        $this->actingAs(User::factory()->create())->getJson("/api/v1/parent/children/{$link->uuid}/assignments")->assertNotFound();
    }

    public function test_access_is_limited_to_group_and_tenant(): void
    {
        $id = $this->actingAs($this->admin)->postJson("/api/v1/t/markaz/schedules/{$this->scheduleId}/assignments", $this->quiz())
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/t/markaz/assignments/{$id}/publish")->assertOk();

        // Boshqa o'qituvchi (o'z guruhi emas) boshqara olmaydi.
        $otherTeacher = $this->member($this->center, User::ROLE_TEACHER);
        $this->actingAs($otherTeacher)->getJson("/api/v1/t/markaz/assignments/{$id}")->assertForbidden();

        // Boshqa markaz admini o'z slugi orqali ham ko'ra olmaydi.
        $this->tenant('boshqa');
        $foreignAdmin = $this->member(Tenant::where('slug', 'boshqa')->first(), User::ROLE_CENTER_ADMIN);
        $this->actingAs($foreignAdmin)->getJson("/api/v1/t/boshqa/assignments/{$id}")->assertNotFound();

        // Guruhda bo'lmagan o'quvchi topshira olmaydi.
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->postJson("/api/v1/assignments/{$id}/submit", ['answers' => [0, 1]])->assertNotFound();

        // Validatsiya: to'g'ri javob variantlardan tashqarida.
        $bad = $this->quiz();
        $bad['questions'][1]['correct_option'] = 5;
        $this->actingAs($this->admin)->postJson("/api/v1/t/markaz/schedules/{$this->scheduleId}/assignments", $bad)->assertUnprocessable();
    }
}
