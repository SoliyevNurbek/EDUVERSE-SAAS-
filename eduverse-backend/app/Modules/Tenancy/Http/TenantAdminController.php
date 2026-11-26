<?php

namespace App\Modules\Tenancy\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Markaz administratori: xodimlar, o'quvchilar, sozlamalar va statistika.
 */
class TenantAdminController extends Controller
{
    private const MANAGEABLE_ROLES = [User::ROLE_CENTER_ADMIN, User::ROLE_TEACHER, User::ROLE_STUDENT];

    public function overview(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $paid = PaymentIntent::where('tenant_id', $tenant->id)->where('status', PaymentIntent::STATUS_PAID)->sum('amount_minor');

        return response()->json([
            'data' => [
                'tenant' => Present::tenant($tenant, true),
                'stats' => [
                    'courses' => $tenant->courses()->count(),
                    'published_courses' => $tenant->courses()->where('status', Course::STATUS_PUBLISHED)->count(),
                    'teachers' => $tenant->members()->wherePivot('role', User::ROLE_TEACHER)->count(),
                    'students' => Enrollment::where('tenant_id', $tenant->id)->where('status', Enrollment::STATUS_ACTIVE)->distinct('user_id')->count('user_id'),
                    'pending_payments' => PaymentIntent::where('tenant_id', $tenant->id)->where('status', PaymentIntent::STATUS_PENDING)->count(),
                    'revenue' => intdiv((int) $paid, 100).'.'.str_pad((string) ((int) $paid % 100), 2, '0', STR_PAD_LEFT),
                    'currency' => 'UZS',
                ],
            ],
        ]);
    }

    public function updateSettings(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'telegram_url' => ['nullable', 'url:https', 'max:255'],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $tenant->update($data);

        return response()->json(['data' => Present::tenant($tenant, true), 'message' => 'Sozlamalar saqlandi.']);
    }

    public function members(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $rows = $tenant->members()->orderBy('name')->get()
            ->groupBy('id')
            ->map(fn ($rows) => Present::user($rows->first(), true) + [
                'roles' => $rows->pluck('pivot.role')->unique()->values()->all(),
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function addMember(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'role' => ['required', Rule::in(self::MANAGEABLE_ROLES)],
        ]);

        $phone = User::normalizePhone($data['phone']);

        if (! preg_match('/^\+998\d{9}$/', $phone)) {
            throw ValidationException::withMessages(['phone' => 'Telefon raqami +998XXXXXXXXX formatida bo\'lishi kerak.']);
        }

        $user = User::firstOrCreate(['phone' => $phone], ['name' => $data['name'] ?? 'Foydalanuvchi']);

        if (! $user->hasTenantRole($tenant, $data['role'])) {
            $tenant->members()->attach($user->id, ['role' => $data['role']]);
        }

        return response()->json(['message' => 'Foydalanuvchi qo\'shildi.'], 201);
    }

    public function removeMember(Request $request, Tenant $tenant, User $user, string $role): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);
        abort_unless(in_array($role, self::MANAGEABLE_ROLES, true), 404);

        if ($role === User::ROLE_CENTER_ADMIN) {
            $admins = $tenant->members()->wherePivot('role', User::ROLE_CENTER_ADMIN)->count();

            if ($admins <= 1 && $user->hasTenantRole($tenant, User::ROLE_CENTER_ADMIN)) {
                throw ValidationException::withMessages(['role' => 'Markazda kamida bitta administrator qolishi kerak.']);
            }
        }

        $tenant->members()->wherePivot('role', $role)->detach($user->id);

        return response()->json(['message' => 'Rol olib tashlandi.']);
    }
}
