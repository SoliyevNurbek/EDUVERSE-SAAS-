<?php

namespace App\Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Passkey;
use App\Modules\Identity\Services\PasskeyService;
use App\Modules\Notifications\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Passkey (WebAuthn): kirish — ochiq endpointlar; boshqarish — faqat tizimga kirgan foydalanuvchi o'z kalitlari bilan.
 */
class PasskeyController extends Controller
{
    public function __construct(private readonly PasskeyService $passkeys) {}

    public function loginOptions(): JsonResponse
    {
        return response()->json(['data' => $this->passkeys->loginOptions()]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:64'],
            'credential' => ['required', 'array'],
        ]);

        $user = $this->passkeys->login($data['challenge_id'], $data['credential']);

        abort_if($user->status === 'suspended', 403, 'Hisobingiz bloklangan. Administratorga murojaat qiling.');

        return AuthController::tokenResponse($user, $request, 'Passkey bilan tizimga kirdingiz.');
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->passkeys()->latest()->get()->map->present()->values(),
        ]);
    }

    public function registrationOptions(Request $request): JsonResponse
    {
        abort_if($request->user()->passkeys()->count() >= (int) config('eduverse.passkeys.max_per_user', 10), 422,
            'Passkeylar soni chegarasiga yetdingiz. Keraksizini o\'chiring.');

        return response()->json(['data' => $this->passkeys->registrationOptions($request->user())]);
    }

    public function store(Request $request, Notifier $notifier): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:64'],
            'credential' => ['required', 'array'],
            'name' => ['nullable', 'string', 'max:80'],
        ]);

        $user = $request->user();
        $passkey = $this->passkeys->register($user, $data['challenge_id'], $data['credential'], $data['name'] ?? null);

        // Token o'g'irlangan bo'lsa ham egasi bilib qolsin.
        $notifier->notify($user,
            "🔐 Hisobingizga yangi passkey qo'shildi: «{$passkey->name}». Bu siz bo'lmasangiz, uni Profil → Xavfsizlik bo'limida o'chiring va parolni almashtiring.",
            "passkey-added-{$passkey->uuid}");

        return response()->json(['data' => $passkey->present(), 'message' => 'Passkey qo\'shildi.'], 201);
    }

    public function update(Request $request, Passkey $passkey): JsonResponse
    {
        $this->ensureOwner($request, $passkey);
        $passkey->update($request->validate(['name' => ['required', 'string', 'max:80']]));

        return response()->json(['data' => $passkey->present()]);
    }

    public function destroy(Request $request, Passkey $passkey): JsonResponse
    {
        $this->ensureOwner($request, $passkey);
        $passkey->delete();

        return response()->json(['message' => 'Passkey o\'chirildi.']);
    }

    private function ensureOwner(Request $request, Passkey $passkey): void
    {
        abort_unless($passkey->user_id === $request->user()->id, 404);
    }
}
