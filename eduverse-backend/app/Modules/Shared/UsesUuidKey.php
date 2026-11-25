<?php

namespace App\Modules\Shared;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * Ochiq API'da faqat UUID ko'rsatiladi; ichki raqamli ID yashiriladi.
 */
trait UsesUuidKey
{
    use HasUuids;

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
