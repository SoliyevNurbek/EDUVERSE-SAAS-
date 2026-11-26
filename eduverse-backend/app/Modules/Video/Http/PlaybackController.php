<?php

namespace App\Modules\Video\Http;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Video\Models\PlaybackSession;
use App\Modules\Video\Models\VideoAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Private video ko'rish.
 *   POST /lessons/{lesson}/playback         (kirish huquqi tekshiriladi) → { path, expires_at }
 *   GET  /video/{token}/master.m3u8
 *   GET  /video/{token}/{360p}/index.m3u8
 *   GET  /video/{token}/{360p}/seg-00001.ts
 *   GET  /video/{token}/key                 (AES-128 kalit; huquq qayta tekshiriladi)
 * Playlistlardagi URI'lar nisbiy, shuning uchun pleyer barcha so'rovlarni shu token bilan yuboradi.
 * Bu DRM emas: ruxsatli foydalanuvchi ekranni yozib olishi mumkin. Maqsad — havolani tarqatib bo'lmasligi.
 */
class PlaybackController extends Controller
{
    public function __construct(private readonly LearningService $learning) {}

    public function start(Request $request, Lesson $lesson): JsonResponse
    {
        $lesson->load(['course.tenant', 'video']);
        $user = $request->user('sanctum');

        abort_unless($this->learning->canViewLesson($user, $lesson), 403, 'Bu darsni ko\'rish uchun kursga yoziling.');

        $video = $lesson->video;
        abort_unless($video && $video->isPrivate(), 404, 'Bu darsda shaxsiy video yo\'q.');
        abort_unless($video->isReady(), 409, 'Video hali tayyor emas.');

        // Bir hisobdan bir vaqtda ko'p qurilmada ko'rishni cheklash: eng eskilari bekor qilinadi.
        if ($user) {
            $max = max(1, (int) config('eduverse.video.max_sessions_per_user'));
            $keep = PlaybackSession::where('user_id', $user->id)->where('expires_at', '>', now())
                ->latest('id')->limit($max - 1)->pluck('id');
            PlaybackSession::where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
        }

        $token = Str::random(48);
        $expires = now()->addMinutes((int) config('eduverse.video.session_ttl_minutes'));

        PlaybackSession::create([
            'token_hash' => PlaybackSession::hashToken($token),
            'video_asset_id' => $video->id,
            'lesson_id' => $lesson->id,
            'user_id' => $user?->id,
            'tenant_id' => $video->tenant_id,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'expires_at' => $expires,
        ]);

        return response()->json(['data' => [
            // API bazasiga nisbiy (frontend o'z API manziliga qo'shadi) — dev proksi va production'da bir xil ishlaydi.
            'path' => 'video/'.$token.'/master.m3u8',
            'expires_at' => $expires->toIso8601String(),
            'poster' => $video->thumbnail_url,
            'duration_seconds' => $video->duration_seconds,
        ]]);
    }

    public function master(string $token): Response
    {
        $session = $this->session($token);

        return $this->playlist($session->video->hlsDir().'/master.m3u8');
    }

    public function rendition(string $token, string $rendition): Response
    {
        $session = $this->session($token);
        $this->assertRendition($session->video, $rendition);

        return $this->playlist($session->video->hlsDir().'/'.$rendition.'/index.m3u8');
    }

    public function segment(string $token, string $rendition, string $segment): Response
    {
        $session = $this->session($token);
        $this->assertRendition($session->video, $rendition);

        $relative = $session->video->hlsDir().'/'.$rendition.'/'.$segment;
        $disk = Storage::disk(config('eduverse.video.disk'));
        abort_unless($disk->exists($relative), 404);

        $headers = ['Content-Type' => 'video/mp2t', 'Cache-Control' => 'private, max-age=3600'];

        // Production: faylni PHP emas, nginx o'zi beradi (internal location).
        if ($prefix = config('eduverse.video.x_accel_prefix')) {
            return response('', 200, $headers + ['X-Accel-Redirect' => rtrim($prefix, '/').'/'.$relative]);
        }

        return new BinaryFileResponse($disk->path($relative), 200, $headers, false);
    }

    public function key(Request $request, string $token): Response
    {
        $session = $this->session($token);

        // Kalit har playlist yuklanganda bir marta so'raladi: shu yerda huquq qayta tekshiriladi
        // (kursdan chiqarilgan / to'lov bekor qilingan foydalanuvchi davom eta olmaydi).
        if ($session->lesson) {
            $session->lesson->load('course.tenant');
            abort_unless($this->learning->canViewLesson($session->user, $session->lesson), 403);
        }

        $session->forceFill(['last_seen_at' => now()])->save();

        return response(base64_decode($session->video->encryption_key), 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function poster(Request $request, VideoAsset $video): Response
    {
        $relative = $video->hlsDir().'/poster.jpg';
        $disk = Storage::disk(config('eduverse.video.disk'));
        abort_unless($disk->exists($relative), 404);

        return new BinaryFileResponse($disk->path($relative), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ], false);
    }

    private function session(string $token): PlaybackSession
    {
        $session = PlaybackSession::with(['video', 'lesson', 'user'])
            ->where('token_hash', PlaybackSession::hashToken($token))
            ->first();

        abort_unless($session && $session->expires_at->isFuture(), 403, 'Ko\'rish muddati tugadi. Sahifani yangilang.');
        abort_unless($session->video && $session->video->isReady(), 404);
        abort_if($session->user && $session->user->status === 'suspended', 403);

        return $session;
    }

    private function assertRendition(VideoAsset $video, string $rendition): void
    {
        abort_unless(collect($video->renditions ?? [])->pluck('name')->contains($rendition), 404);
    }

    private function playlist(string $relative): Response
    {
        $disk = Storage::disk(config('eduverse.video.disk'));
        abort_unless($disk->exists($relative), 404);

        return response($disk->get($relative), 200, [
            'Content-Type' => 'application/vnd.apple.mpegurl',
            'Cache-Control' => 'no-store',
        ]);
    }
}
