<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telegram yetkazishni kuzatish: urinishlar soni, oxirgi urinish vaqti.
 * Foydalanuvchi botni bloklasa — telegram_accounts.blocked_at; qayta ulanganda tozalanadi.
 * telegram_messages.status: queued | retrying | sent | failed | undeliverable | skipped
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_messages', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0)->after('status');
            $table->timestamp('last_attempt_at')->nullable()->after('attempts');
            $table->index(['status', 'updated_at']);
        });

        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable()->after('linked_at');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->dropColumn('blocked_at');
        });

        Schema::table('telegram_messages', function (Blueprint $table) {
            $table->dropIndex(['status', 'updated_at']);
            $table->dropColumn(['attempts', 'last_attempt_at']);
        });
    }
};
