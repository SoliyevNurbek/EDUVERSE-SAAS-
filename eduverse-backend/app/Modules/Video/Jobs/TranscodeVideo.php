<?php

namespace App\Modules\Video\Jobs;

use App\Modules\Notifications\Services\Notifier;
use App\Modules\Video\Models\VideoAsset;
use App\Modules\Video\Services\VideoRejected;
use App\Modules\Video\Services\VideoTranscoder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Yuklangan videoni HLS ga o'giradi. Alohida `video` navbatida (uzun timeout, katta retry_after) ishlaydi.
 * Natija: status ready (o'qituvchiga xabar) yoki failed (sababi bilan). Fayl yaroqsiz bo'lsa qayta urinilmaydi.
 */
class TranscodeVideo implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    /** `video` ulanishining retry_after (7500 s) qiymatidan kichik bo'lishi shart. */
    public int $timeout = 7200;

    public function __construct(public int $assetId)
    {
        $this->onConnection('video');
        $this->onQueue('video');
    }

    public function uniqueId(): string
    {
        return 'transcode-'.$this->assetId;
    }

    public function handle(VideoTranscoder $transcoder, Notifier $notifier): void
    {
        $asset = VideoAsset::find($this->assetId);

        if (! $asset || ! in_array($asset->status, [VideoAsset::STATUS_QUEUED, VideoAsset::STATUS_PROCESSING], true)) {
            return;
        }

        $disk = Storage::disk(config('eduverse.video.disk'));
        $source = $disk->path($asset->uploadDir().'/source');

        if (! is_file($source)) {
            $this->markFailed($asset, 'Manba fayl topilmadi. Videoni qayta yuklang.');

            return;
        }

        $asset->forceFill(['status' => VideoAsset::STATUS_PROCESSING, 'error' => null])->save();

        try {
            $probe = $transcoder->probe($source);
            $result = $transcoder->transcode($asset, $source, $probe);
        } catch (VideoRejected $e) {
            $this->markFailed($asset, $e->getMessage());

            return;
        }

        $asset->forceFill([
            'status' => VideoAsset::STATUS_READY,
            'duration_seconds' => (int) round($probe['duration']),
            'width' => $probe['width'],
            'height' => $probe['height'],
            'renditions' => $result['renditions'],
            'encryption_key' => base64_encode($result['key']),
            'thumbnail_url' => $disk->exists($asset->hlsDir().'/poster.jpg')
                ? URL::signedRoute('video.poster', ['video' => $asset->uuid], absolute: false)
                : null,
            'processed_at' => now(),
        ])->save();

        if (! config('eduverse.video.keep_source')) {
            File::deleteDirectory($disk->path($asset->uploadDir()));
        }

        if ($asset->uploader) {
            $notifier->notify($asset->uploader, "🎬 «{$asset->title}» videosi tayyor — endi uni darsga biriktirishingiz mumkin.", "video-ready-{$asset->uuid}", $asset->tenant_id, emailFallback: false);
        }
    }

    /** Barcha urinishlar tugadi (masalan, ffmpeg kutilmaganda yiqildi). */
    public function failed(?Throwable $e): void
    {
        Log::error('Video transkodlash muvaffaqiyatsiz', ['asset' => $this->assetId, 'error' => $e?->getMessage()]);

        if ($asset = VideoAsset::find($this->assetId)) {
            $this->markFailed($asset, 'Videoni qayta ishlashda xatolik. Boshqa formatda (MP4, H.264) qayta yuklab ko\'ring.');
        }
    }

    private function markFailed(VideoAsset $asset, string $message): void
    {
        $asset->forceFill(['status' => VideoAsset::STATUS_FAILED, 'error' => mb_substr($message, 0, 500)])->save();

        if ($asset->uploader) {
            app(Notifier::class)->notify($asset->uploader, "⚠️ «{$asset->title}» videosini qayta ishlab bo'lmadi: {$message}", "video-failed-{$asset->uuid}-".now()->timestamp, $asset->tenant_id, emailFallback: false);
        }
    }
}
