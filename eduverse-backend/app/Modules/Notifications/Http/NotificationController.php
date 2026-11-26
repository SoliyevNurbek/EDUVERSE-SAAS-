<?php

namespace App\Modules\Notifications\Http;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Shared\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Foydalanuvchining sayt ichidagi bildirishnomalari (faqat o'ziniki). */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $rows = UserNotification::where('user_id', $user->id)
            ->with('tenant')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (UserNotification $n) => [
                'id' => $n->uuid,
                'body' => $n->body,
                'tenant' => $n->tenant ? Present::tenant($n->tenant) : null,
                'channels' => array_keys($n->channels ?? []),
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at->toIso8601String(),
            ]);

        return response()->json([
            'data' => $rows,
            'meta' => ['unread' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count()],
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        UserNotification::where('user_id', $request->user()->id)
            ->where('uuid', $notification)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'O\'qildi.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        UserNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'Barchasi o\'qildi.']);
    }
}
