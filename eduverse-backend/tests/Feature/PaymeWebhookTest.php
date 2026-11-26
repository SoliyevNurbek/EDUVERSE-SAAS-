<?php

namespace Tests\Feature;

use App\Modules\Payments\Models\PaymentIntent;

class PaymeWebhookTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['eduverse.payments.payme' => [
            'enabled' => true, 'merchant_id' => 'merchant', 'key' => 'payme-key',
            'test_mode' => true, 'account_field' => 'order_id',
        ]]);
    }

    private function rpc(string $method, array $params, string $key = 'payme-key')
    {
        return $this->postJson('/api/v1/webhooks/payme', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params], [
            'Authorization' => 'Basic '.base64_encode('Paycom:'.$key),
        ])->assertOk();
    }

    private function account(PaymentIntent $p, int $amount = 25_000_000): array
    {
        return ['amount' => $amount, 'account' => ['order_id' => $p->uuid]];
    }

    public function test_full_flow_create_perform_activates_course(): void
    {
        $payment = $this->pendingPayment();
        $time = (int) (microtime(true) * 1000);

        $this->rpc('CheckPerformTransaction', $this->account($payment))->assertJsonPath('result.allow', true);

        $this->rpc('CreateTransaction', $this->account($payment) + ['id' => 'pm-1', 'time' => $time])
            ->assertJsonPath('result.state', 1)->assertJsonPath('result.create_time', $time);

        // Qayta CreateTransaction — o'sha tranzaksiya qaytadi.
        $this->rpc('CreateTransaction', $this->account($payment) + ['id' => 'pm-1', 'time' => $time])->assertJsonPath('result.state', 1);

        // Boshqa tranzaksiya kutilayotganda yangi tranzaksiya ochilmaydi.
        $this->rpc('CreateTransaction', $this->account($payment) + ['id' => 'pm-2', 'time' => $time])->assertJsonPath('error.code', -31052);

        $this->assertSame(403, $this->lockedLessonStatus());

        $this->rpc('PerformTransaction', ['id' => 'pm-1'])->assertJsonPath('result.state', 2);
        $this->assertSame('paid', $payment->refresh()->status);
        $this->assertSame(200, $this->lockedLessonStatus());

        // Qayta Perform — idempotent.
        $this->rpc('PerformTransaction', ['id' => 'pm-1'])->assertJsonPath('result.state', 2);
        $this->rpc('CheckTransaction', ['id' => 'pm-1'])->assertJsonPath('result.state', 2);
        $this->rpc('GetStatement', ['from' => $time - 1000, 'to' => $time + 1000])
            ->assertJsonPath('result.transactions.0.account.order_id', $payment->uuid);
    }

    public function test_cancel_after_perform_revokes_access(): void
    {
        $payment = $this->pendingPayment();
        $this->rpc('CreateTransaction', $this->account($payment) + ['id' => 'pm-1', 'time' => (int) (microtime(true) * 1000)]);
        $this->rpc('PerformTransaction', ['id' => 'pm-1']);

        $this->rpc('CancelTransaction', ['id' => 'pm-1', 'reason' => 5])->assertJsonPath('result.state', -2);

        $this->assertSame('cancelled', $payment->refresh()->status);
        $this->assertSame(403, $this->lockedLessonStatus());
    }

    public function test_cancel_before_perform(): void
    {
        $payment = $this->pendingPayment();
        $this->rpc('CreateTransaction', $this->account($payment) + ['id' => 'pm-1', 'time' => (int) (microtime(true) * 1000)]);

        $this->rpc('CancelTransaction', ['id' => 'pm-1', 'reason' => 3])->assertJsonPath('result.state', -1);
        $this->rpc('PerformTransaction', ['id' => 'pm-1'])->assertJsonPath('error.code', -31008);
        $this->assertSame('pending', $payment->refresh()->status);
    }

    public function test_errors(): void
    {
        $payment = $this->pendingPayment();

        $this->rpc('CheckPerformTransaction', $this->account($payment), key: 'notogri')->assertJsonPath('error.code', -32504);
        $this->rpc('CheckPerformTransaction', $this->account($payment, 100))->assertJsonPath('error.code', -31001);
        $this->rpc('CheckPerformTransaction', ['amount' => 1, 'account' => ['order_id' => 'yoq']])->assertJsonPath('error.code', -31050);
        $this->rpc('PerformTransaction', ['id' => 'yoq'])->assertJsonPath('error.code', -31003);
        $this->rpc('Nomalum', [])->assertJsonPath('error.code', -32601);
    }

    public function test_expired_transaction_is_cancelled(): void
    {
        $payment = $this->pendingPayment();
        $old = (int) (microtime(true) * 1000) - 43_200_001;
        $this->rpc('CreateTransaction', $this->account($payment) + ['id' => 'pm-old', 'time' => $old]);

        $this->rpc('PerformTransaction', ['id' => 'pm-old'])->assertJsonPath('error.code', -31008);
        $this->rpc('CheckTransaction', ['id' => 'pm-old'])->assertJsonPath('result.state', -1)->assertJsonPath('result.reason', 4);
    }
}
