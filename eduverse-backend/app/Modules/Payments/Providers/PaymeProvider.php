<?php

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Models\PaymentIntent;

class PaymeProvider implements PaymentProvider
{
    /** Payme talabi: yaratilgan tranzaksiya 12 soat ichida bajarilmasa bekor qilinadi. */
    public const TIMEOUT_MS = 43_200_000;

    public function key(): string
    {
        return 'payme';
    }

    public function label(): string
    {
        return 'Payme';
    }

    public function isEnabled(): bool
    {
        $c = config('eduverse.payments.payme');

        return $c['enabled'] && $c['merchant_id'] && $c['key'];
    }

    public function checkoutUrl(PaymentIntent $payment, string $returnUrl): string
    {
        $base = config('eduverse.payments.payme.test_mode') ? 'https://test.paycom.uz' : 'https://checkout.paycom.uz';
        $params = sprintf(
            'm=%s;ac.%s=%s;a=%d;c=%s',
            config('eduverse.payments.payme.merchant_id'),
            config('eduverse.payments.payme.account_field'),
            $payment->uuid,
            $payment->amount_minor,
            $returnUrl,
        );

        return $base.'/'.base64_encode($params);
    }

    /** Payme Merchant API: "Authorization: Basic base64(Paycom:KEY)". */
    public function authorizationIsValid(?string $header): bool
    {
        if (! $header || ! str_starts_with($header, 'Basic ')) {
            return false;
        }

        $decoded = base64_decode(substr($header, 6), true);

        return $decoded !== false && hash_equals('Paycom:'.config('eduverse.payments.payme.key'), $decoded);
    }
}
