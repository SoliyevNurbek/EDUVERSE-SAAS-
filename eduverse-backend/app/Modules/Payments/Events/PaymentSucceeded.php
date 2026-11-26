<?php

namespace App\Modules\Payments\Events;

use App\Modules\Payments\Models\PaymentIntent;
use Illuminate\Foundation\Events\Dispatchable;

/** To'lov tasdiqlandi (qo'lda, Click yoki Payme). Bildirishnoma/analitika shu hodisaga quloq soladi. */
class PaymentSucceeded
{
    use Dispatchable;

    public function __construct(public readonly PaymentIntent $payment) {}
}
