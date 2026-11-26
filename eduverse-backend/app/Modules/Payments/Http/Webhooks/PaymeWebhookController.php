<?php

namespace App\Modules\Payments\Http\Webhooks;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Providers\PaymeProvider;
use App\Modules\Payments\Services\PaymentSettlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Payme Merchant API (JSON-RPC 2.0). Payme har doim HTTP 200 kutadi; xato "error" ichida.
 */
class PaymeWebhookController extends Controller
{
    private const ERR_AUTH = -32504;

    private const ERR_METHOD = -32601;

    private const ERR_PARSE = -32700;

    private const ERR_AMOUNT = -31001;

    private const ERR_TX_NOT_FOUND = -31003;

    private const ERR_CANNOT_PERFORM = -31008;

    private const ERR_ORDER_NOT_FOUND = -31050;

    private const ERR_ORDER_NOT_PAYABLE = -31051;

    private const ERR_ORDER_BUSY = -31052;

    private mixed $requestId = null;

    public function __construct(
        private readonly PaymeProvider $payme,
        private readonly PaymentSettlement $settlement,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->payme->isEnabled(), 404);

        $body = $request->json()->all();
        $this->requestId = $body['id'] ?? null;

        if (! $this->payme->authorizationIsValid($request->header('Authorization'))) {
            return $this->error(self::ERR_AUTH, 'Avtorizatsiya xatosi');
        }

        $method = $body['method'] ?? null;
        $params = is_array($body['params'] ?? null) ? $body['params'] : null;

        if (! is_string($method) || $params === null) {
            return $this->error(self::ERR_PARSE, 'So\'rov noto\'g\'ri');
        }

        return match ($method) {
            'CheckPerformTransaction' => $this->checkPerform($params),
            'CreateTransaction' => $this->create($params),
            'PerformTransaction' => $this->perform($params),
            'CancelTransaction' => $this->cancel($params),
            'CheckTransaction' => $this->check($params),
            'GetStatement' => $this->statement($params),
            default => $this->error(self::ERR_METHOD, 'Metod topilmadi'),
        };
    }

    private function checkPerform(array $params): JsonResponse
    {
        [$payment, $error] = $this->resolvePayment($params);

        return $error ?? $this->result(['allow' => true]);
    }

    private function create(array $params): JsonResponse
    {
        $externalId = (string) ($params['id'] ?? '');
        $time = (int) ($params['time'] ?? 0);

        if ($externalId === '' || $time <= 0) {
            return $this->error(self::ERR_PARSE, 'So\'rov noto\'g\'ri');
        }

        return DB::transaction(function () use ($params, $externalId, $time) {
            $existing = PaymentTransaction::lockForUpdate()->where('provider', 'payme')->where('external_id', $externalId)->first();

            if ($existing) {
                if ($existing->state !== PaymentTransaction::STATE_CREATED) {
                    return $this->error(self::ERR_CANNOT_PERFORM, 'Tranzaksiyani bajarib bo\'lmaydi');
                }

                if ($this->expired($existing)) {
                    $this->cancelTransaction($existing, 4);

                    return $this->error(self::ERR_CANNOT_PERFORM, 'Tranzaksiya muddati tugagan');
                }

                return $this->result($this->createdView($existing));
            }

            [$payment, $error] = $this->resolvePayment($params);

            if ($error) {
                return $error;
            }

            $busy = PaymentTransaction::where('payment_intent_id', $payment->id)
                ->where('provider', 'payme')
                ->where('state', PaymentTransaction::STATE_CREATED)
                ->exists();

            if ($busy) {
                return $this->error(self::ERR_ORDER_BUSY, 'Bu buyurtma uchun boshqa tranzaksiya kutilmoqda', 'order_id');
            }

            $transaction = PaymentTransaction::create([
                'payment_intent_id' => $payment->id,
                'tenant_id' => $payment->tenant_id,
                'provider' => 'payme',
                'external_id' => $externalId,
                'state' => PaymentTransaction::STATE_CREATED,
                'amount_minor' => (int) $params['amount'],
                'provider_time' => $time,
                'payload' => ['create' => $params],
            ]);

            return $this->result($this->createdView($transaction));
        });
    }

    private function perform(array $params): JsonResponse
    {
        return DB::transaction(function () use ($params) {
            $transaction = $this->findTransaction($params, lock: true);

            if (! $transaction) {
                return $this->error(self::ERR_TX_NOT_FOUND, 'Tranzaksiya topilmadi');
            }

            if ($transaction->state === PaymentTransaction::STATE_PERFORMED) {
                return $this->result($this->performedView($transaction));
            }

            if ($transaction->state !== PaymentTransaction::STATE_CREATED) {
                return $this->error(self::ERR_CANNOT_PERFORM, 'Tranzaksiyani bajarib bo\'lmaydi');
            }

            if ($this->expired($transaction)) {
                $this->cancelTransaction($transaction, 4);

                return $this->error(self::ERR_CANNOT_PERFORM, 'Tranzaksiya muddati tugagan');
            }

            $payment = $transaction->paymentIntent;

            if (! $payment->isPending() && $payment->status !== PaymentIntent::STATUS_PAID) {
                return $this->error(self::ERR_CANNOT_PERFORM, 'Buyurtma bekor qilingan');
            }

            $transaction->forceFill(['state' => PaymentTransaction::STATE_PERFORMED, 'performed_at' => now()])->save();
            $this->settlement->markPaid($payment, 'payme');

            return $this->result($this->performedView($transaction));
        });
    }

    private function cancel(array $params): JsonResponse
    {
        return DB::transaction(function () use ($params) {
            $transaction = $this->findTransaction($params, lock: true);

            if (! $transaction) {
                return $this->error(self::ERR_TX_NOT_FOUND, 'Tranzaksiya topilmadi');
            }

            if ($transaction->state > 0) {
                $reason = isset($params['reason']) ? (int) $params['reason'] : null;

                if ($transaction->state === PaymentTransaction::STATE_PERFORMED) {
                    // Kurs xizmati darhol taqdim etiladi, lekin pul qaytarilsa kirish yopiladi.
                    $transaction->forceFill([
                        'state' => PaymentTransaction::STATE_CANCELLED_AFTER_PERFORM,
                        'cancelled_at' => now(),
                        'cancel_reason' => $reason,
                    ])->save();
                    $this->settlement->markCancelled($transaction->paymentIntent, 'Payme orqali pul qaytarildi.');
                } else {
                    $this->cancelTransaction($transaction, $reason);
                }
            }

            return $this->result([
                'transaction' => (string) $transaction->id,
                'cancel_time' => $this->ms($transaction->cancelled_at),
                'state' => $transaction->state,
            ]);
        });
    }

    private function check(array $params): JsonResponse
    {
        $transaction = $this->findTransaction($params);

        return $transaction
            ? $this->result($this->fullView($transaction))
            : $this->error(self::ERR_TX_NOT_FOUND, 'Tranzaksiya topilmadi');
    }

    private function statement(array $params): JsonResponse
    {
        $rows = PaymentTransaction::with('paymentIntent')
            ->where('provider', 'payme')
            ->whereBetween('provider_time', [(int) ($params['from'] ?? 0), (int) ($params['to'] ?? 0)])
            ->orderBy('provider_time')
            ->get()
            ->map(fn (PaymentTransaction $t) => [
                'id' => $t->external_id,
                'time' => $t->provider_time,
                'amount' => $t->amount_minor,
                'account' => [$this->accountField() => $t->paymentIntent?->uuid],
            ] + $this->fullView($t))
            ->values();

        return $this->result(['transactions' => $rows]);
    }

    /** @return array{0: ?PaymentIntent, 1: ?JsonResponse} */
    private function resolvePayment(array $params): array
    {
        $orderId = $params['account'][$this->accountField()] ?? null;
        $payment = is_string($orderId) ? PaymentIntent::where('uuid', $orderId)->first() : null;

        if (! $payment) {
            return [null, $this->error(self::ERR_ORDER_NOT_FOUND, 'Buyurtma topilmadi', $this->accountField())];
        }

        if (! $payment->isPending()) {
            return [null, $this->error(self::ERR_ORDER_NOT_PAYABLE, 'Buyurtma to\'lanib bo\'lgan yoki bekor qilingan', $this->accountField())];
        }

        if ((int) ($params['amount'] ?? -1) !== $payment->amount_minor) {
            return [null, $this->error(self::ERR_AMOUNT, 'Summa noto\'g\'ri', 'amount')];
        }

        return [$payment, null];
    }

    private function findTransaction(array $params, bool $lock = false): ?PaymentTransaction
    {
        $query = PaymentTransaction::where('provider', 'payme')->where('external_id', (string) ($params['id'] ?? ''));

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function expired(PaymentTransaction $t): bool
    {
        return $t->provider_time !== null && (int) (microtime(true) * 1000) - $t->provider_time > PaymeProvider::TIMEOUT_MS;
    }

    private function cancelTransaction(PaymentTransaction $t, ?int $reason): void
    {
        $t->forceFill(['state' => PaymentTransaction::STATE_CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
    }

    private function createdView(PaymentTransaction $t): array
    {
        return ['create_time' => $t->provider_time, 'transaction' => (string) $t->id, 'state' => $t->state];
    }

    private function performedView(PaymentTransaction $t): array
    {
        return ['transaction' => (string) $t->id, 'perform_time' => $this->ms($t->performed_at), 'state' => $t->state];
    }

    private function fullView(PaymentTransaction $t): array
    {
        return [
            'create_time' => $t->provider_time,
            'perform_time' => $this->ms($t->performed_at),
            'cancel_time' => $this->ms($t->cancelled_at),
            'transaction' => (string) $t->id,
            'state' => $t->state,
            'reason' => $t->cancel_reason,
        ];
    }

    private function ms(?\DateTimeInterface $at): int
    {
        return $at ? (int) ($at->format('U') * 1000 + (int) $at->format('v')) : 0;
    }

    private function accountField(): string
    {
        return (string) config('eduverse.payments.payme.account_field');
    }

    private function result(array $result): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $this->requestId, 'result' => $result]);
    }

    private function error(int $code, string $message, ?string $data = null): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $this->requestId, 'error' => array_filter([
            'code' => $code,
            'message' => ['uz' => $message, 'ru' => $message, 'en' => $message],
            'data' => $data,
        ], fn ($v) => $v !== null)]);
    }
}
