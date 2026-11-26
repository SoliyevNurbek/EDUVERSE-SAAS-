<?php

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Models\PaymentIntent;

/**
 * To'lov provayderi adapteri. Yangi provayder qo'shish = shu interfeysni yozish va
 * PaymentProviderRegistry ga ro'yxatdan o'tkazish; boshqa modullar o'zgarmaydi.
 */
interface PaymentProvider
{
    public function key(): string;

    public function label(): string;

    /** Kalitlar sozlangan va CLICK_ENABLED/PAYME_ENABLED yoqilgan bo'lsa true. */
    public function isEnabled(): bool;

    /** O'quvchini provayderning to'lov sahifasiga yo'naltirish uchun manzil. */
    public function checkoutUrl(PaymentIntent $payment, string $returnUrl): string;
}
