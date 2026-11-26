<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sayt ichidagi bildirishnomalar. Har bir hodisa (davomat, dars eslatmasi, kursga yozilish...)
 * shu yerga yoziladi; Telegram va email faqat yetkazish kanallari.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 191)->unique();
            $table->text('body');
            $table->json('channels')->nullable(); // ['telegram' => 'platform'|'tenant:1', 'email' => true]
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
