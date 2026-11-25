<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EDUVERSE MVP sxemasi: identifikatsiya, tenantlar, kurslar, video, o'qish,
 * to'lovlar, ota-ona bog'lanishi va Telegram.
 *
 * Statuslar ENUM o'rniga qisqa string ustunlarda saqlanadi — MySQL va
 * testlardagi SQLite bilan bir xil ishlashi uchun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_verifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('phone', 20)->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('slug', 100)->unique();
            $table->string('type', 20)->default('center'); // center | independent
            $table->string('status', 20)->default('active')->index(); // active | pending | suspended
            $table->text('description')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('telegram_url')->nullable();
            $table->string('website_url')->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('user_tenant_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30); // center_admin | teacher | student
            $table->timestamps();
            $table->unique(['user_id', 'tenant_id', 'role']);
            $table->index(['tenant_id', 'role']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('slug', 100)->unique();
            $table->string('icon', 50)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instructor_user_id')->constrained('users');
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 255);
            $table->string('slug', 255);
            $table->string('summary', 500)->nullable();
            $table->longText('description')->nullable();
            $table->string('thumbnail_url', 1000)->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->string('currency', 3)->default('UZS');
            $table->string('status', 20)->default('draft')->index(); // draft | published | archived
            $table->string('level', 20)->default('beginner'); // beginner | intermediate | advanced
            $table->string('language', 10)->default('uz');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('course_sections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'position']);
        });

        Schema::create('video_assets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('youtube'); // youtube | private (keyinchalik)
            $table->string('external_id', 64)->nullable();
            $table->string('title')->nullable();
            $table->string('author_name')->nullable();
            $table->string('author_url', 500)->nullable();
            $table->string('thumbnail_url', 1000)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status', 20)->default('ready');
            $table->timestamps();
            $table->index(['tenant_id', 'provider', 'external_id']);
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('course_sections')->cascadeOnDelete();
            $table->foreignId('video_asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('content')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->boolean('is_preview')->default(false);
            $table->timestamps();
            $table->index(['section_id', 'position']);
            $table->index('course_id');
        });

        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active'); // active | pending_payment | cancelled
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('watched_seconds')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['lesson_id', 'user_id']);
        });

        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('course_enrollments')->nullOnDelete();
            $table->string('provider', 20)->default('manual'); // manual | click | payme
            $table->unsignedBigInteger('amount_minor'); // tiyin
            $table->string('currency', 3)->default('UZS');
            $table->string('status', 20)->default('pending')->index(); // pending | paid | rejected | cancelled
            $table->string('payer_note', 1000)->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('parent_child_links', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('child_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('relationship', 30)->default('parent'); // ota | ona | vasiy
            $table->string('status', 20)->default('pending'); // pending | active | rejected
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['parent_user_id', 'child_user_id']);
        });

        Schema::create('telegram_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('chat_id', 64)->unique();
            $table->string('username')->nullable();
            $table->timestamp('linked_at');
            $table->timestamps();
        });

        Schema::create('telegram_link_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('telegram_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('chat_id', 64);
            $table->string('idempotency_key', 120)->unique();
            $table->text('text');
            $table->string('status', 20)->default('queued'); // queued | sent | failed | skipped
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'telegram_messages', 'telegram_link_tokens', 'telegram_accounts', 'parent_child_links',
            'payment_intents', 'lesson_progress', 'course_enrollments', 'lessons', 'video_assets',
            'course_sections', 'courses', 'categories', 'user_tenant_roles', 'tenants', 'phone_verifications',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
