<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Har bir o'quv markazi o'z Telegram botini ulay oladi. Foydalanuvchi bir nechta botga
 * (platforma boti + markaz botlari) ulanishi mumkin, shuning uchun telegram_accounts
 * endi (user_id, bot_key) bo'yicha noyob. bot_key: "platform" yoki "tenant:{id}".
 * Mavjud yozuvlar "platform" kaliti bilan saqlanadi — ma'lumot yo'qolmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_telegram_bots', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('bot_token'); // shifrlangan (APP_KEY)
            $table->unsignedBigInteger('bot_telegram_id')->unique(); // bitta bot faqat bitta markazga
            $table->string('bot_username', 64);
            $table->string('bot_name')->nullable();
            $table->text('webhook_secret'); // shifrlangan
            $table->string('delivery_mode', 10)->default('polling'); // webhook | polling
            $table->string('status', 20)->default('active'); // active | error
            $table->string('last_error', 500)->nullable();
            $table->unsignedBigInteger('update_offset')->default(0); // polling uchun
            $table->foreignId('connected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->string('bot_key', 40)->default('platform')->after('user_id');
            $table->foreignId('tenant_id')->nullable()->after('bot_key')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'bot_key']);
            $table->unique(['bot_key', 'chat_id']);
        });

        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropUnique(['chat_id']);
        });

        Schema::table('telegram_link_tokens', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('telegram_messages', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('bot_key', 40)->default('platform')->after('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn('bot_key');
        });

        Schema::table('telegram_link_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
        });

        // Markaz botlari orqali ulangan yozuvlar eski sxemaga sig'maydi.
        DB::table('telegram_accounts')->where('bot_key', '!=', 'platform')->delete();

        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->unique('user_id');
            $table->unique('chat_id');
        });

        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'bot_key']);
            $table->dropUnique(['bot_key', 'chat_id']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn('bot_key');
        });

        Schema::dropIfExists('tenant_telegram_bots');
    }
};
