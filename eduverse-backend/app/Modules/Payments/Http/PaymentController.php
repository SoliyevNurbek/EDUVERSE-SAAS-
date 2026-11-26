<?php

namespace App\Modules\Payments\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\PaymentProviderRegistry;
use App\Modules\Payments\Services\PaymentSettlement;
use App\Modules\Shared\Present;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    private const RECEIPT_MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public function mine(Request $request): JsonResponse
    {
        $rows = PaymentIntent::where('user_id', $request->user()->id)
            ->with(['course', 'user', 'tenant'])
            ->latest()
            ->get()
            ->map(fn (PaymentIntent $p) => Present::payment($p, withInstructions: true));

        return response()->json(['data' => $rows]);
    }

    public function index(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $status = $request->validate(['status' => ['nullable', 'in:pending,paid,rejected,cancelled']])['status'] ?? null;

        $rows = PaymentIntent::where('tenant_id', $tenant->id)
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->with(['course', 'user'])
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (PaymentIntent $p) => Present::payment($p));

        return response()->json(['data' => $rows]);
    }

    /** O'quvchi to'lov chekini yuklaydi (yoki almashtiradi). Faqat kutilayotgan to'lov uchun. */
    public function uploadReceipt(Request $request, PaymentIntent $payment): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 404, 'Ma\'lumot topilmadi.');

        $data = $request->validate([
            'receipt' => ['required', 'file', 'mimes:'.implode(',', self::RECEIPT_MIMES), 'max:'.config('eduverse.payments.receipt_max_kb')],
            'payer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $disk = Storage::disk(config('eduverse.payments.receipt_disk'));
        $file = $data['receipt'];
        // Fayl nomi foydalanuvchidan olinmaydi — faqat tasodifiy nom va tekshirilgan kengaytma.
        $path = sprintf('receipts/%s/%s/%s.%s', $payment->tenant->uuid, $payment->uuid, Str::random(32), $file->guessExtension() ?: 'bin');

        $old = DB::transaction(function () use ($payment, $file, $path, $disk, $data) {
            $locked = PaymentIntent::lockForUpdate()->findOrFail($payment->id);

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['receipt' => 'Bu to\'lov allaqachon ko\'rib chiqilgan, chekni o\'zgartirib bo\'lmaydi.']);
            }

            $disk->putFileAs(dirname($path), $file, basename($path));
            $old = $locked->receipt_path;

            $locked->forceFill([
                'receipt_path' => $path,
                'receipt_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'receipt_mime' => $file->getMimeType(),
                'receipt_size' => $file->getSize(),
                'receipt_uploaded_at' => now(),
                'payer_note' => array_key_exists('payer_note', $data) ? $data['payer_note'] : $locked->payer_note,
            ])->save();

            return $old;
        });

        if ($old && $old !== $path) {
            $disk->delete($old);
        }

        return response()->json([
            'data' => Present::payment($payment->refresh()->load('course', 'user', 'tenant'), withInstructions: true),
            'message' => 'Chek yuklandi. O\'quv markazi tekshirib tasdiqlaydi.',
        ]);
    }

    /** Chekni faqat to'lovchi o'zi va shu markaz admini (yoki platforma admini) ko'ra oladi. */
    public function receipt(Request $request, PaymentIntent $payment): StreamedResponse
    {
        $user = $request->user();
        $allowed = $payment->user_id === $user->id
            || $user->is_platform_admin
            || $user->hasTenantRole($payment->tenant, User::ROLE_CENTER_ADMIN);

        abort_unless($allowed && $payment->hasReceipt(), 404, 'Chek topilmadi.');

        $disk = Storage::disk(config('eduverse.payments.receipt_disk'));
        abort_unless($disk->exists($payment->receipt_path), 404, 'Chek topilmadi.');

        $name = 'chek-'.substr($payment->uuid, 0, 8).'.'.pathinfo($payment->receipt_path, PATHINFO_EXTENSION);

        return $disk->response($payment->receipt_path, $name, [
            'Content-Type' => $payment->receipt_mime ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    /** Click/Payme sahifasiga yo'naltirish. Provayder o'chiq bo'lsa 422. */
    public function checkout(Request $request, PaymentIntent $payment, PaymentProviderRegistry $providers): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 404, 'Ma\'lumot topilmadi.');

        $key = $request->validate(['provider' => ['required', 'string', 'max:20']])['provider'];
        $provider = $providers->find($key);

        if (! $provider) {
            throw ValidationException::withMessages(['provider' => 'Bu to\'lov usuli hozircha ulanmagan. Chek orqali to\'lang.']);
        }

        if (! $payment->isPending()) {
            throw ValidationException::withMessages(['provider' => 'Bu to\'lov allaqachon ko\'rib chiqilgan.']);
        }

        $returnUrl = rtrim(config('eduverse.frontend_url'), '/').'/courses/'.$payment->course->uuid;

        return response()->json(['data' => ['redirect_url' => $provider->checkoutUrl($payment, $returnUrl)]]);
    }

    public function confirm(Request $request, Tenant $tenant, PaymentIntent $payment, PaymentSettlement $settlement): JsonResponse
    {
        TenantAccess::ensureBelongs($payment, $tenant);
        TenantAccess::requireAdmin($request->user(), $tenant);

        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        $this->ensurePending($payment);

        if (config('eduverse.payments.require_receipt') && ! $payment->hasReceipt()) {
            throw ValidationException::withMessages(['payment' => 'O\'quvchi hali to\'lov chekini yuklamagan.']);
        }

        if (! $settlement->markPaid($payment, 'manual', $request->user(), $note)) {
            throw ValidationException::withMessages(['payment' => 'Bu to\'lov allaqachon ko\'rib chiqilgan.']);
        }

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
        if (! $payment->isPending()) {
            throw ValidationException::withMessages(['payment' => 'Bu to\'lov allaqachon ko\'rib chiqilgan.']);
        }
    }
}
