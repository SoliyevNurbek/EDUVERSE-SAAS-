<?php

namespace App\Modules\Payments\Services;

use App\Models\User;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Payments\Models\PaymentIntent;
use Illuminate\Support\Facades\DB;

/**
 * To'lovni "to'landi" holatiga o'tkazishning YAGONA yo'li. Qo'lda tasdiqlash ham,
 * Click/Payme webhooklari ham shu yerdan o'tadi — kurs faqat server tomonida tekshirilgan
 * to'lovdan keyin ochiladi.
 */
class PaymentSettlement
{
    public function __construct(private readonly LearningService $learning) {}

    /**
     * Idempotent: to'lov allaqachon to'langan bo'lsa, hech narsa o'zgarmaydi va false qaytadi.
     * Chaqiruvchi tranzaksiya ichida bo'lishi shart emas — o'zi qulflaydi.
     */
    public function markPaid(PaymentIntent $payment, string $provider, ?User $reviewer = null, ?string $note = null): bool
    {
        $changed = DB::transaction(function () use ($payment, $provider, $reviewer, $note) {
            $locked = PaymentIntent::lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === PaymentIntent::STATUS_PAID) {
                return false;
            }

            $locked->forceFill([
                'status' => PaymentIntent::STATUS_PAID,
                'provider' => $provider,
                'paid_at' => now(),
                'review_note' => $note ?? $locked->review_note,
                'reviewed_by_user_id' => $reviewer?->id,
            ])->save();

            if ($locked->enrollment) {
                $this->learning->activate($locked->enrollment);
            }

            return true;
        });

        $payment->refresh();

        if ($changed) {
            PaymentSucceeded::dispatch($payment);
        }

        return $changed;
    }

    /** Provayder to'lovni bekor qilganda (masalan, Payme refund). Kursga kirish yopiladi. */
    public function markCancelled(PaymentIntent $payment, string $note): void
    {
        DB::transaction(function () use ($payment, $note) {
            $locked = PaymentIntent::lockForUpdate()->findOrFail($payment->id);
            $wasPaid = $locked->status === PaymentIntent::STATUS_PAID;

            $locked->forceFill(['status' => PaymentIntent::STATUS_CANCELLED, 'review_note' => $note])->save();

            if ($wasPaid && $locked->enrollment) {
                $this->learning->deactivate($locked->enrollment);
            }
        });

        $payment->refresh();
    }
}
