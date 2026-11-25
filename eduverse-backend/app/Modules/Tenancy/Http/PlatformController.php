<?php

namespace App\Modules\Tenancy\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Platforma administratori: barcha o'quv markazlari va umumiy statistika.
 */
class PlatformController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json([
            'data' => [
                'tenants' => Tenant::count(),
                'active_tenants' => Tenant::where('status', Tenant::STATUS_ACTIVE)->count(),
                'users' => User::count(),
                'courses' => Course::count(),
                'published_courses' => Course::where('status', Course::STATUS_PUBLISHED)->count(),
                'active_enrollments' => Enrollment::where('status', Enrollment::STATUS_ACTIVE)->count(),
                'pending_payments' => PaymentIntent::where('status', PaymentIntent::STATUS_PENDING)->count(),
            ],
        ]);
    }

    public function tenants(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        $rows = Tenant::with('owner')->withCount('courses')->latest()->get()
            ->map(fn (Tenant $t) => Present::tenant($t, true) + [
                'courses_count' => $t->courses_count,
                'owner' => $t->owner ? Present::user($t->owner, true) : null,
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function storeTenant(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('tenants', 'slug')],
            'type' => ['required', Rule::in(Tenant::TYPES)],
            'city' => ['nullable', 'string', 'max:100'],
            'owner_phone' => ['required', 'string', 'max:20'],
            'owner_name' => ['nullable', 'string', 'min:2', 'max:120'],
        ]);

        $phone = User::normalizePhone($data['owner_phone']);

        if (! preg_match('/^\+998\d{9}$/', $phone)) {
            throw ValidationException::withMessages(['owner_phone' => 'Telefon raqami +998XXXXXXXXX formatida bo\'lishi kerak.']);
        }

        $tenant = DB::transaction(function () use ($data, $phone) {
            $owner = User::firstOrCreate(['phone' => $phone], ['name' => $data['owner_name'] ?? 'Markaz egasi']);

            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'type' => $data['type'],
                'city' => $data['city'] ?? null,
                'status' => Tenant::STATUS_ACTIVE,
                'owner_user_id' => $owner->id,
            ]);

            $tenant->members()->attach($owner->id, ['role' => User::ROLE_CENTER_ADMIN]);

            if ($data['type'] === 'independent') {
                $tenant->members()->attach($owner->id, ['role' => User::ROLE_TEACHER]);
            }

            return $tenant;
        });

        return response()->json(['data' => Present::tenant($tenant, true), 'message' => 'O\'quv markazi yaratildi.'], 201);
    }

    public function updateTenantStatus(Request $request, Tenant $tenant): JsonResponse
    {
        $this->authorizePlatform($request);

        $data = $request->validate(['status' => ['required', Rule::in(Tenant::STATUSES)]]);
        $tenant->update($data);

        return response()->json(['data' => Present::tenant($tenant, true), 'message' => 'Holat yangilandi.']);
    }

    private function authorizePlatform(Request $request): void
    {
        abort_unless($request->user()->is_platform_admin, 403, 'Faqat platforma administratori uchun.');
    }
}
