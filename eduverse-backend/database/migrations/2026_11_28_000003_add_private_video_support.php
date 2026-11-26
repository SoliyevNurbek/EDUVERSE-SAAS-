<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shaxsiy (private) video: o'qituvchi faylni bo'laklab yuklaydi → ffmpeg HLS (AES-128) ga o'giradi.
 * video_assets.status: uploading | queued | processing | ready | failed  (YouTube — doim ready)
 * Fayllar private diskda: video-uploads/{uuid}/ (manba), videos/{uuid}/ (HLS). Kalit DB'da shifrlangan.
 *
 * video_playback_sessions: ko'rish ruxsatnomasi. Token (faqat sha256 xeshi saqlanadi) playlist, segment va
 * kalit URL'larida ishlatiladi — HLS pleyer Authorization header yubora olmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_assets', function (Blueprint $table) {
            $table->foreignId('uploaded_by_user_id')->nullable()->after('tenant_id')->constrained('users')->nullOnDelete();
            $table->string('original_name')->nullable()->after('title');
            $table->unsignedBigInteger('source_size')->nullable()->after('original_name');
            $table->unsignedInteger('chunk_size')->nullable()->after('source_size');
            $table->unsignedSmallInteger('width')->nullable()->after('duration_seconds');
            $table->unsignedSmallInteger('height')->nullable()->after('width');
            $table->json('renditions')->nullable()->after('height');
            $table->text('encryption_key')->nullable()->after('renditions'); // Crypt bilan shifrlangan 16 bayt
            $table->string('error', 500)->nullable()->after('status');
            $table->timestamp('processed_at')->nullable()->after('error');
        });

        Schema::create('video_playback_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('video_asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // preview darsda mehmon
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_playback_sessions');

        Schema::table('video_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('uploaded_by_user_id');
            $table->dropColumn(['original_name', 'source_size', 'chunk_size', 'width', 'height', 'renditions', 'encryption_key', 'error', 'processed_at']);
        });
    }
};
