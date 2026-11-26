<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Click/Payme tomonidagi tranzaksiya. (provider, external_id) noyob — bir xil webhook
 * qayta kelsa, yangi yozuv yaratilmaydi (idempotentlik).
 */
class PaymentTransaction extends Model
{
    public const STATE_CREATED = 1;

    public const STATE_PERFORMED = 2;

    public const STATE_CANCELLED = -1;

    public const STATE_CANCELLED_AFTER_PERFORM = -2;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'state' => 'integer',
            'amount_minor' => 'integer',
            'provider_time' => 'integer',
            'cancel_reason' => 'integer',
            'performed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function paymentIntent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class);
    }
}
