<?php

namespace Tests\Feature;

use App\Modules\Payments\Models\PaymentIntent;

class ClickWebhookTest extends PaymentsTestCase
{
    private const SECRET = 'click-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['eduverse.payments.click' => [
            'enabled' => true, 'service_id' => '111', 'merchant_id' => '222',
            'merchant_user_id' => '333', 'secret_key' => self::SECRET,
        ]]);
    }

    private function params(PaymentIntent $p, int $action, array $over = [], ?int $prepareId = null): array
    {
        $in = $over + [
            'click_trans_id' => '987654', 'service_id' => '111', 'click_paydoc_id' => '1',
            'merchant_trans_id' => $p->uuid, 'amount' => '250000', 'action' => (string) $action,
            'error' => '0', 'error_note' => 'Success', 'sign_time' => '2026-11-26 12:00:00',
        ];

        if ($prepareId !== null) {
            $in['merchant_prepare_id'] = (string) $prepareId;
        }

        $in['sign_string'] ??= md5($in['click_trans_id'].$in['service_id'].self::SECRET.$in['merchant_trans_id']
            .($action === 1 ? $in['merchant_prepare_id'] : '').$in['amount'].$in['action'].$in['sign_time']);

        return $in;
    }

    public function test_prepare_and_complete_activate_course_idempotently(): void
    {
        $payment = $this->pendingPayment();

        $prepareId = $this->post('/api/v1/webhooks/click/prepare', $this->params($payment, 0))
            ->assertOk()->assertJsonPath('error', 0)->json('merchant_prepare_id');

        $this->assertSame(403, $this->lockedLessonStatus());

        $this->post('/api/v1/webhooks/click/complete', $this->params($payment, 1, [], $prepareId))
            ->assertOk()->assertJsonPath('error', 0)->assertJsonPath('merchant_confirm_id', $prepareId);

        $this->assertSame('paid', $payment->refresh()->status);
        $this->assertSame('click', $payment->provider);
        $this->assertSame(200, $this->lockedLessonStatus());

        // Click qayta yuborsa — ikkinchi marta hisoblanmaydi.
        $this->post('/api/v1/webhooks/click/complete', $this->params($payment, 1, [], $prepareId))->assertJsonPath('error', -4);
    }

    public function test_bad_signature_is_rejected(): void
    {
        $payment = $this->pendingPayment();

        $this->post('/api/v1/webhooks/click/prepare', $this->params($payment, 0, ['sign_string' => md5('soxta')]))
            ->assertOk()->assertJsonPath('error', -1);
    }

    public function test_wrong_amount_and_unknown_order(): void
    {
        $payment = $this->pendingPayment();

        $this->post('/api/v1/webhooks/click/prepare', $this->params($payment, 0, ['amount' => '1000']))->assertJsonPath('error', -2);
        $this->post('/api/v1/webhooks/click/prepare', $this->params($payment, 0, ['merchant_trans_id' => 'yoq']))->assertJsonPath('error', -5);
    }

    public function test_failed_payment_from_click_cancels_transaction(): void
    {
        $payment = $this->pendingPayment();
        $prepareId = $this->post('/api/v1/webhooks/click/prepare', $this->params($payment, 0))->json('merchant_prepare_id');

        $this->post('/api/v1/webhooks/click/complete', $this->params($payment, 1, ['error' => '-5017'], $prepareId))
            ->assertJsonPath('error', -9);

        $this->assertSame('pending', $payment->refresh()->status);
        $this->assertSame(403, $this->lockedLessonStatus());
    }

    public function test_checkout_url_when_enabled(): void
    {
        $payment = $this->pendingPayment();

        $url = $this->postJson("/api/v1/payments/{$payment->uuid}/checkout", ['provider' => 'click'])
            ->assertOk()->json('data.redirect_url');

        $this->assertStringStartsWith('https://my.click.uz/services/pay?', $url);
        $this->assertStringContainsString('transaction_param='.$payment->uuid, $url);
        $this->assertStringContainsString('amount=250000.00', $url);
    }
}
