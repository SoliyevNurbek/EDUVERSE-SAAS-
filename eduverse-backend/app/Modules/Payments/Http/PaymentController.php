<?php

namespace App\Modules\Payments\Http;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $rows = PaymentIntent::where('user_id', $request->user()->id)
            ->with(['course', 'user'])
            ->latest()
            ->get()
            ->map(fn (PaymentIntent $p) => Present::payment($p));

        return response()->json(['data' => $rows]);
    }

    public function index(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $status = $request->validate(['status' => ['nullable', 'in:pending,paid,rejected']])['status'] ?? null;

        $rows = PaymentIntent::where('tenant_id', $tenant->id)
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->with(['course', 'user'])
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (PaymentIntent $p) => Present::payment($p));

        return response()->json(['data' => $rows]);
    }

    public function confirm(Request $request, Tenant $tenant, PaymentIntent $payment, LearningService $learning): JsonResponse
    {
        TenantAccess::ensureBelongs($payment, $tenant);
        TenantAccess::requireAdmin($request->user(), $tenant);

        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        DB::transaction(function () use ($payment, $request, $note, $learning) {
            $payment = PaymentIntent::lockForUpdate()->findOrFail($payment->id);
            $this->ensurePending($payment);

            $payment->forceFill([
                'status' => PaymentIntent::STATUS_PAID,
                'paid_at' => now(),
                'review_note' => $note,
                'reviewed_by_user_id' => $request->user()->id,
            ])->save();

            if ($payment->enrollment) {
                $learning->activate($payment->enrollment);
            }
        });

        return response()->json([
            'data' => Present::payment($payment->refresh()->load('course', 'user')),
            'message' => 'To\'lov tasdiqlandi, o\'quvchiga kurs ochildi.',
        ]);
    }

    public function reject(Request $request, Tenant $tenant, PaymentIntent $payment): JsonResponse
    {
        TenantAccess::ensureBelongs($payment, $tenant);
        TenantAccess::requireAdmin($request->user(), $tenant);

        $note = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']])['note'];

        DB::transaction(function () use ($payment, $request, $note) {
            $payment = PaymentIntent::lockForUpdate()->findOrFail($payment->id);
            $this->ensurePending($payment);

            $payment->forceFill([
                'status' => PaymentIntent::STATUS_REJECTED,
                'review_note' => $note,
                'reviewed_by_user_id' => $request->user()->id,
            ])->save();
        });

        return response()->json([
            'data' => Present::payment($payment->refresh()->load('course', 'user')),
            'message' => 'To\'lov rad etildi.',
        ]);
    }

    private function ensurePending(PaymentIntent $payment): void
    {
        if ($payment->status !== PaymentIntent::STATUS_PENDING) {
            throw ValidationException::withMessages(['payment' => 'Bu to\'lov allaqachon ko\'rib chiqilgan.']);
        }
    }
}
