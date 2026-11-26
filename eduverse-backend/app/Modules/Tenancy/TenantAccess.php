<?php

namespace App\Modules\Tenancy;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Scheduling\Models\Schedule;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant ichidagi ruxsatlar. Tenant har doim URL dagi slug orqali serverda aniqlanadi,
 * so'rov tanasidagi tenant_id hech qachon qabul qilinmaydi.
 */
class TenantAccess
{
    public static function requireRole(User $user, Tenant $tenant, string ...$roles): void
    {
        if ($user->is_platform_admin) {
            return;
        }

        abort_unless($tenant->isActive(), 403, 'Bu o\'quv markazi faol emas.');
        abort_unless($user->hasTenantRole($tenant, ...$roles), 403, 'Bu amal uchun sizda ruxsat yo\'q.');
    }

    public static function requireStaff(User $user, Tenant $tenant): void
    {
        self::requireRole($user, $tenant, User::ROLE_CENTER_ADMIN, User::ROLE_TEACHER);
    }

    public static function requireAdmin(User $user, Tenant $tenant): void
    {
        self::requireRole($user, $tenant, User::ROLE_CENTER_ADMIN);
    }

    /** Model boshqa tenantga tegishli bo'lsa — 404 (mavjudligini oshkor qilmaymiz). */
    public static function ensureBelongs(Model $model, Tenant $tenant): void
    {
        abort_unless((int) $model->getAttribute('tenant_id') === (int) $tenant->id, 404, 'Ma\'lumot topilmadi.');
    }

    /** Markaz admini markazdagi barcha guruhlarni, o'qituvchi faqat o'z guruhini boshqaradi. */
    public static function requireScheduleManager(User $user, Tenant $tenant, Schedule $schedule): void
    {
        self::ensureBelongs($schedule, $tenant);
        self::requireStaff($user, $tenant);

        if (! $user->is_platform_admin && ! $user->hasTenantRole($tenant, User::ROLE_CENTER_ADMIN)) {
            abort_unless($schedule->teacher_user_id === $user->id, 403, 'Faqat o\'z guruhingizni boshqara olasiz.');
        }
    }

    /** O'qituvchi faqat o'z kursini, markaz admini esa markazdagi barcha kurslarni boshqaradi. */
    public static function requireCourseManager(User $user, Course $course): void
    {
        $tenant = $course->tenant;

        if ($user->is_platform_admin || $user->hasTenantRole($tenant, User::ROLE_CENTER_ADMIN)) {
            return;
        }

        self::requireRole($user, $tenant, User::ROLE_TEACHER);
        abort_unless($course->instructor_user_id === $user->id, 403, 'Faqat o\'z kursingizni tahrirlay olasiz.');
    }
}
