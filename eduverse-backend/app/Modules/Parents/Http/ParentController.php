<?php

namespace App\Modules\Parents\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Shared\Present;
use App\Modules\Telegram\Services\TelegramNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ota-ona portali. Bog'lanish faqat farzand (o'quvchi) roziligi bilan faollashadi.
 */
class ParentController extends Controller
{
    public function children(Request $request): JsonResponse
    {
        $links = ParentChildLink::where('parent_user_id', $request->user()->id)
            ->with('child')
            ->latest()
            ->get()
            ->map(fn (ParentChildLink $link) => [
                'id' => $link->uuid,
                'status' => $link->status,
                'relationship' => $link->relationship,
                'child' => Present::user($link->child, $link->status === ParentChildLink::STATUS_ACTIVE),
                'summary' => $link->status === ParentChildLink::STATUS_ACTIVE ? $this->summary($link->child) : null,
            ]);

        return response()->json(['data' => $links]);
    }

    public function requestLink(Request $request, TelegramNotifier $telegram): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'relationship' => ['required', Rule::in(ParentChildLink::RELATIONSHIPS)],
        ]);

        $parent = $request->user();
        $child = User::where('email', User::normalizeEmail($data['email']))->first();

        // Hisob mavjudligini oshkor qilmaslik uchun bir xil xabar qaytaramiz.
        $generic = 'So\'rov yuborildi. Farzandingiz o\'z kabinetida tasdiqlashi kerak.';

        if (! $child) {
            return response()->json(['message' => $generic], 202);
        }

        if ($child->id === $parent->id) {
            throw ValidationException::withMessages(['email' => 'O\'zingizni farzand sifatida bog\'lay olmaysiz.']);
        }

        $link = ParentChildLink::firstOrNew(['parent_user_id' => $parent->id, 'child_user_id' => $child->id]);

        if (! $link->exists || $link->status === ParentChildLink::STATUS_REJECTED) {
            $link->relationship = $data['relationship'];
            $link->status = ParentChildLink::STATUS_PENDING;
            $link->save();

            $telegram->notify(
                $child,
                "🔔 {$parent->name} sizni farzandi sifatida bog'lamoqchi. EDUVERSE kabinetingizda tasdiqlang yoki rad eting.",
                'parent-link-request-'.$link->uuid.'-'.$link->updated_at?->timestamp,
            );
        }

        return response()->json(['message' => $generic], 202);
    }

    public function childProgress(Request $request, ParentChildLink $link): JsonResponse
    {
        abort_unless(
            $link->parent_user_id === $request->user()->id && $link->status === ParentChildLink::STATUS_ACTIVE,
            404,
            'Ma\'lumot topilmadi.',
        );

        $child = $link->child;

        $courses = $child->enrollments()
            ->with(['course' => fn ($q) => $q->withCount('lessons')->with(['tenant', 'instructor', 'category'])])
            ->latest()
            ->get()
            ->filter(fn (Enrollment $e) => $e->course !== null)
            ->map(fn (Enrollment $e) => Present::enrollment($e) + ['course' => Present::courseSummary($e->course)])
            ->values();

        return response()->json([
            'data' => [
                'child' => Present::user($child, true),
                'summary' => $this->summary($child),
                'courses' => $courses,
            ],
        ]);
    }

    public function incoming(Request $request): JsonResponse
    {
        $rows = ParentChildLink::where('child_user_id', $request->user()->id)
            ->with('parent')
            ->latest()
            ->get()
            ->map(fn (ParentChildLink $link) => [
                'id' => $link->uuid,
                'status' => $link->status,
                'relationship' => $link->relationship,
                'parent' => Present::user($link->parent, true),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function respond(Request $request, ParentChildLink $link, TelegramNotifier $telegram): JsonResponse
    {
        abort_unless($link->child_user_id === $request->user()->id, 404, 'Ma\'lumot topilmadi.');

        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'reject'])]]);

        $accepted = $data['decision'] === 'accept';
        $link->forceFill([
            'status' => $accepted ? ParentChildLink::STATUS_ACTIVE : ParentChildLink::STATUS_REJECTED,
            'confirmed_at' => $accepted ? now() : null,
        ])->save();

        if ($accepted) {
            $telegram->notify(
                $link->parent,
                "✅ {$link->child->name} bog'lanishni tasdiqladi. Endi uning o'qish natijalarini kuzatishingiz mumkin.",
                'parent-link-accepted-'.$link->uuid.'-'.$link->updated_at?->timestamp,
            );
        }

        return response()->json(['message' => $accepted ? 'Bog\'lanish tasdiqlandi.' : 'So\'rov rad etildi.']);
    }

    private function summary(User $child): array
    {
        $enrollments = $child->enrollments()->where('status', Enrollment::STATUS_ACTIVE)->get();

        return [
            'active_courses' => $enrollments->count(),
            'completed_courses' => $enrollments->whereNotNull('completed_at')->count(),
            'average_progress' => $enrollments->count() ? (int) round($enrollments->avg('progress_percent')) : 0,
        ];
    }
}
