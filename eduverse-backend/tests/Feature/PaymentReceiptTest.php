<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PaymentReceiptTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(User $as, string $paymentUuid, UploadedFile $file)
    {
        return $this->actingAs($as)->post("/api/v1/payments/{$paymentUuid}/receipt", ['receipt' => $file], ['Accept' => 'application/json']);
    }

    public function test_student_uploads_receipt_and_admin_confirms(): void
    {
        $payment = $this->pendingPayment();

        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->image('chek.jpg'))
            ->assertOk()
            ->assertJsonPath('data.receipt.name', 'chek.jpg')
            ->assertJsonMissingPath('data.receipt.path');

        $payment->refresh();
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->assertStringNotContainsString('chek.jpg', $payment->receipt_path);

        // Admin chekni ko'radi va tasdiqlaydi.
        $this->actingAs($this->admin)->get("/api/v1/payments/{$payment->uuid}/receipt")->assertOk();
        $this->postJson("/api/v1/t/markaz/admin/payments/{$payment->uuid}/confirm")->assertOk();

        $this->assertSame(200, $this->lockedLessonStatus());

        // Tasdiqlangandan keyin chekni almashtirib bo'lmaydi.
        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->image('yangi.jpg'))->assertUnprocessable();
    }

    public function test_reupload_replaces_old_file(): void
    {
        $payment = $this->pendingPayment();
        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->image('a.png'))->assertOk();
        $first = $payment->refresh()->receipt_path;

        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->create('b.pdf', 100, 'application/pdf'))->assertOk();

        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($payment->refresh()->receipt_path);
    }

    public function test_rejects_bad_files(): void
    {
        $payment = $this->pendingPayment();

        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->create('virus.exe', 10))->assertUnprocessable();
        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->create('shell.php', 10, 'text/x-php'))->assertUnprocessable();
        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->image('katta.jpg')->size(6000))->assertUnprocessable();
    }

    public function test_strangers_cannot_upload_or_view(): void
    {
        $payment = $this->pendingPayment();
        $this->upload($this->student, $payment->uuid, UploadedFile::fake()->image('chek.jpg'))->assertOk();

        $stranger = User::factory()->create();
        $this->upload($stranger, $payment->uuid, UploadedFile::fake()->image('x.jpg'))->assertNotFound();
        $this->actingAs($stranger)->get("/api/v1/payments/{$payment->uuid}/receipt", ['Accept' => 'application/json'])->assertNotFound();

        // Boshqa markaz admini ham ko'ra olmaydi.
        $other = $this->tenant('boshqa');
        $otherAdmin = $this->member($other, User::ROLE_CENTER_ADMIN);
        $this->actingAs($otherAdmin)->get("/api/v1/payments/{$payment->uuid}/receipt", ['Accept' => 'application/json'])->assertNotFound();
        $this->postJson("/api/v1/t/boshqa/admin/payments/{$payment->uuid}/confirm")->assertNotFound();

        // To'lovchining o'zi ko'ra oladi.
        $this->actingAs($this->student)->get("/api/v1/payments/{$payment->uuid}/receipt")->assertOk();
    }

    public function test_confirm_without_receipt_allowed_when_config_disabled(): void
    {
        config(['eduverse.payments.require_receipt' => false]);
        $payment = $this->pendingPayment();

        $this->actingAs($this->admin)->postJson("/api/v1/t/markaz/admin/payments/{$payment->uuid}/confirm")->assertOk();
    }

    public function test_tenant_payment_instructions_are_shown(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/v1/t/markaz/admin/settings', ['payment_instructions' => 'Karta: 8600 0000 0000 0000 (Bilim MChJ)'])
            ->assertOk();

        $this->actingAs($this->student)
            ->postJson("/api/v1/courses/{$this->course->uuid}/enroll")
            ->assertJsonPath('data.payment_instructions', 'Karta: 8600 0000 0000 0000 (Bilim MChJ)')
            ->assertJsonPath('data.payment_methods.0.key', 'manual')
            ->assertJsonCount(1, 'data.payment_methods');
    }

    public function test_checkout_rejected_while_providers_disabled(): void
    {
        $payment = $this->pendingPayment();

        $this->postJson("/api/v1/payments/{$payment->uuid}/checkout", ['provider' => 'click'])->assertUnprocessable();
        $this->postJson('/api/v1/webhooks/click/prepare')->assertNotFound();
        $this->postJson('/api/v1/webhooks/payme')->assertNotFound();
    }
}
