<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * To'lov bosqichi:
 *  - markaz o'z to'lov rekvizitlarini (karta/kassa) yozadi;
 *  - o'quvchi to'lov chekini yuklaydi, markaz admini chekni ko'rib tasdiqlaydi;
 *  - Click/Payme tranzaksiyalari uchun alohida jadval (provayder + tashqi ID bo'yicha idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->text('payment_instructions')->nullable()->after('website_url');
        });

        Schema::table('payment_intents', function (Blueprint $table) {
            $table->string('receipt_path')->nullable()->after('payer_note');
            $table->string('receipt_name')->nullable()->after('receipt_path');
            $table->string('receipt_mime', 100)->nullable()->after('receipt_name');
            $table->unsignedInteger('receipt_size')->nullable()->after('receipt_mime');
            $table->timestamp('receipt_uploaded_at')->nullable()->after('receipt_size');
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_intent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // click | payme
            $table->string('external_id', 100); // Click: click_trans_id, Payme: transaction id
            // Payme holatlari: 1 yaratilgan, 2 bajarilgan, -1 bajarilmasdan bekor, -2 bajarilgandan keyin bekor.
            // Click: 1 prepare, 2 complete, -1 bekor.
            $table->smallInteger('state');
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('provider_time')->nullable(); // provayder vaqti, millisekund
            $table->timestamp('performed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->smallInteger('cancel_reason')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
            $table->index(['payment_intent_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');

        Schema::table('payment_intents', function (Blueprint $table) {
            $table->dropColumn(['receipt_path', 'receipt_name', 'receipt_mime', 'receipt_size', 'receipt_uploaded_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('payment_instructions');
        });
    }
};
