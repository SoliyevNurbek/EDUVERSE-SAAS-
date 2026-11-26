<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadval va davomat.
 *  schedules          — guruh (masalan "Matematika, 1-guruh, Du/Chor/Ju 14:00–15:30")
 *  schedule_students  — guruhdagi o'quvchilar ro'yxati
 *  schedule_sessions  — aniq dars sanalari (haftalik qoidadan oldindan yaratiladi, vaqt UTC)
 *  attendance_records — har bir dars uchun o'quvchi davomati
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('location')->nullable();
            $table->string('timezone', 64)->default('Asia/Tashkent');
            $table->string('weekdays', 20); // ISO hafta kunlari: "1,3,5" = Du, Chor, Ju
            $table->time('start_time');
            $table->time('end_time');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('active'); // active | archived
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'teacher_user_id']);
        });

        Schema::create('schedule_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['schedule_id', 'user_id']);
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('schedule_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('location')->nullable();
            $table->string('topic')->nullable();
            $table->string('status', 20)->default('scheduled'); // scheduled | cancelled
            // Qo'lda qo'shilgan yoki ko'chirilgan dars — jadval qayta generatsiya qilinganda o'chirilmaydi.
            $table->boolean('is_manual')->default(false);
            $table->timestamp('attendance_taken_at')->nullable();
            $table->foreignId('attendance_taken_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['schedule_id', 'starts_at']);
            $table->index(['tenant_id', 'starts_at']);
            $table->index(['status', 'reminded_at', 'starts_at']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20); // present | absent | late | excused
            $table->string('note', 500)->nullable();
            $table->foreignId('marked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marked_at');
            $table->timestamps();
            $table->unique(['schedule_session_id', 'student_user_id']);
            $table->index(['tenant_id', 'student_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('schedule_sessions');
        Schema::dropIfExists('schedule_students');
        Schema::dropIfExists('schedules');
    }
};
