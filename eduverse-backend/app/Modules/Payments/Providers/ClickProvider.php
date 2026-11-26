<?php

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Models\PaymentIntent;

class ClickProvider implements PaymentProvider
{
    public function key(): string
    {
        return 'click';
    }

    public function label(): string
    {
        return 'Click';
    }

    public function isEnabled(): bool
    {
        $c = config('eduverse.payments.click');

        return $c['enabled'] && $c['service_id'] && $c['merchant_id'] && $c['secret_key'];
    }

    public function checkoutUrl(PaymentIntent $payment, string $returnUrl): string
    {
        return 'https://my.click.uz/services/pay?'.http_build_query([
            'service_id' => config('eduverse.payments.click.service_id'),
            'merchant_id' => config('eduverse.payments.click.merchant_id'),
            'amount' => $payment->amountDecimal(),
            'transaction_param' => $payment->uuid,
            'return_url' => $returnUrl,
        ]);
    }

    /** Click SHOP API imzosi: md5(click_trans_id + service_id + SECRET + merchant_trans_id [+ merchant_prepare_id] + amount + action + sign_time). */
    public function signatureIsValid(array $in): bool
    {
        $parts = [
            $in['click_trans_id'] ?? '',
            $in['service_id'] ?? '',
            (string) config('eduverse.payments.click.secret_key'),
            $in['merchant_trans_id'] ?? '',
        ];

        if ((string) ($in['action'] ?? '') === '1') {
            $parts[] = $in['merchant_prepare_id'] ?? '';
        }

        array_push($parts, $in['amount'] ?? '', $in['action'] ?? '', $in['sign_time'] ?? '');

        return is_string($in['sign_string'] ?? null) && hash_equals(md5(implode('', $parts)), strtolower($in['sign_string']));
    }
}
