<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WebAuthn / passkey kalitlari. `record` — kutubxonaning CredentialRecord obyekti (JSON):
 * ochiq kalit, sign counter, backup bitlari. Maxfiy kalit hech qachon serverga kelmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('credential_id', 512)->unique(); // base64url(rawId)
            $table->string('name', 80);
            $table->json('record');
            $table->json('transports')->nullable();
            $table->boolean('backed_up')->default(false); // sinxronlanadigan passkey (iCloud, Google)
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
