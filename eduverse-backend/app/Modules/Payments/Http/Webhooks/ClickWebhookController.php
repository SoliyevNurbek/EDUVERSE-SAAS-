<?php

namespace App\Modules\Payments\Http\Webhooks;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Providers\ClickProvider;
use App\Modules\Payments\Services\PaymentSettlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Click SHOP API: Prepare (action=0) va Complete (action=1).
 * Click har doim HTTP 200 kutadi; natija "error" maydonida qaytariladi.
 */
class ClickWebhookController extends Controller
{
    private const OK = 0;

    private const SIGN_FAILED = -1;

    private const BAD_AMOUNT = -2;

    private const ACTION_NOT_FOUND = -3;

    private const ALREADY_PAID = -4;

    private const ORDER_NOT_FOUND = -5;

    private const TRANSACTION_NOT_FOUND = -6;

    private const BAD_REQUEST = -8;

    private const CANCELLED = -9;

    private const REQUIRED = ['click_trans_id', 'service_id', 'merchant_trans_id', 'amount', 'action', 'error', 'sign_time', 'sign_string'];

    public function __construct(
        private readonly ClickProvider $click,
        private readonly PaymentSettlement $settlement,
    ) {}

    public function prepare(Request $request): JsonResponse
    {
        abort_unless($this->click->isEnabled(), 404);
        $in = $request->all();

        if ($error = $this->validateCommon($in, '0')) {
            return $error;
        }

        $payment = PaymentIntent::where('uuid', $in['merchant_trans_id'])->first();

        if ($error = $this->validatePayment($in, $payment)) {
            return $error;
        }

        $transaction = PaymentTransaction::firstOrCreate(
            ['provider' => 'click', 'external_id' => (string) $in['click_trans_id']],
            [
                'payment_intent_id' => $payment->id,
                'tenant_id' => $payment->tenant_id,
                'state' => PaymentTransaction::STATE_CREATED,
                'amount_minor' => $payment->amount_minor,
                'payload' => ['prepare' => $this->safePayload($in)],
            ],
        );

        if ($transaction->payment_intent_id !== $payment->id) {
            return $this->reply($in, self::TRANSACTION_NOT_FOUND, 'Transaction does not match order');
        }

        return $this->reply($in, self::OK, 'Success', ['merchant_prepare_id' => $transaction->id]);
    }

    public function complete(Request $request): JsonResponse
    {
        abort_unless($this->click->isEnabled(), 404);
        $in = $request->all();

        if (! isset($in['merchant_prepare_id'])) {
            return $this->reply($in, self::BAD_REQUEST, 'Error in request from click');
        }

        if ($error = $this->validateCommon($in, '1')) {
            return $error;
        }

        return DB::transaction(function () use ($in) {
            $transaction = PaymentTransaction::lockForUpdate()
                ->where('provider', 'click')
                ->where('id', $in['merchant_prepare_id'])
                ->where('external_id', (string) $in['click_trans_id'])
                ->first();

            if (! $transaction) {
                return $this->reply($in, self::TRANSACTION_NOT_FOUND, 'Transaction does not exist');
            }

            $payment = $transaction->paymentIntent;
            $extra = ['merchant_confirm_id' => $transaction->id];

            if ($transaction->state === PaymentTransaction::STATE_PERFORMED) {
                return $this->reply($in, self::ALREADY_PAID, 'Already paid', $extra);
            }

            if ($transaction->state === PaymentTransaction::STATE_CANCELLED) {
                return $this->reply($in, self::CANCELLED, 'Transaction cancelled', $extra);
            }

            // Click to'lov amalga oshmaganini bildirdi (error < 0) — tranzaksiyani bekor qilamiz.
            if ((int) $in['error'] < 0) {
                $transaction->forceFill(['state' => PaymentTransaction::STATE_CANCELLED, 'cancelled_at' => now()])->save();

                return $this->reply($in, self::CANCELLED, 'Transaction cancelled', $extra);
            }

            if ($error = $this->validatePayment($in, $payment)) {
                return $error;
            }

            $transaction->forceFill([
                'state' => PaymentTransaction::STATE_PERFORMED,
                'performed_at' => now(),
                'payload' => ($transaction->payload ?? []) + ['complete' => $this->safePayload($in)],
            ])->save();

            $this->settlement->markPaid($payment, 'click');

            return $this->reply($in, self::OK, 'Success', $extra);
        });
    }

    private function validateCommon(array $in, string $action): ?JsonResponse
    {
        foreach (self::REQUIRED as $field) {
            if (! isset($in[$field])) {
                return $this->reply($in, self::BAD_REQUEST, 'Error in request from click');
            }
        }

        if (! $this->click->signatureIsValid($in)
            || (string) $in['service_id'] !== (string) config('eduverse.payments.click.service_id')) {
            return $this->reply($in, self::SIGN_FAILED, 'SIGN CHECK FAILED!');
        }

        if ((string) $in['action'] !== $action) {
            return $this->reply($in, self::ACTION_NOT_FOUND, 'Action not found');
        }

        return null;
    }

    private function validatePayment(array $in, ?PaymentIntent $payment): ?JsonResponse
    {
        if (! $payment) {
            return $this->reply($in, self::ORDER_NOT_FOUND, 'Order does not exist');
        }

        if ($payment->status === PaymentIntent::STATUS_PAID) {
            return $this->reply($in, self::ALREADY_PAID, 'Already paid');
        }

        if (! $payment->isPending()) {
            return $this->reply($in, self::CANCELLED, 'Transaction cancelled');
        }

        // Click summani so'mda yuboradi ("250000" yoki "250000.00"); tiyinga o'girib solishtiramiz.
        if (! is_numeric($in['amount']) || (int) round((float) $in['amount'] * 100) !== $payment->amount_minor) {
            return $this->reply($in, self::BAD_AMOUNT, 'Incorrect parameter amount');
        }

        return null;
    }

    private function reply(array $in, int $error, string $note, array $extra = []): JsonResponse
    {
        return response()->json([
            'click_trans_id' => $in['click_trans_id'] ?? null,
            'merchant_trans_id' => $in['merchant_trans_id'] ?? null,
            'error' => $error,
            'error_note' => $note,
        ] + $extra);
    }

    private function safePayload(array $in): array
    {
        unset($in['sign_string']);

        return $in;
    }
}
