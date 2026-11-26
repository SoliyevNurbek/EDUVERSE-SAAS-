<?php

namespace App\Modules\Video\Services;

use App\Modules\Video\Models\VideoAsset;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Manba video → shifrlangan HLS (AES-128, TS segmentlar) + master playlist + muqova.
 *
 * Playlistdagi barcha URI'lar NISBIY yoziladi: `360p/index.m3u8`, `seg-00001.ts`, kalit `../key`.
 * Shuning uchun ularni ko'rish vaqtida qayta yozish shart emas — pleyer ularni
 * `/api/v1/video/{token}/...` ga nisbatan o'zi hal qiladi va token har so'rovda bo'ladi.
 * ffmpeg/ffprobe massiv argumentlar bilan chaqiriladi (shell yo'q — fayl nomi orqali injeksiya mumkin emas).
 */
class VideoTranscoder
{
    /** @return array{duration: float, width: int, height: int, has_audio: bool} */
    public function probe(string $path): array
    {
        $result = Process::timeout(120)->run([
            config('eduverse.video.ffprobe'), '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $path,
        ]);

        if (! $result->successful()) {
            throw new VideoRejected('Fayl video sifatida o\'qilmadi. MP4 (H.264) yoki MOV yuklang.');
        }

        $info = json_decode($result->output(), true) ?: [];
        $streams = collect($info['streams'] ?? []);
        $video = $streams->first(fn ($s) => ($s['codec_type'] ?? null) === 'video' && ! (($s['disposition']['attached_pic'] ?? 0) === 1));

        if (! $video || empty($video['width']) || empty($video['height'])) {
            throw new VideoRejected('Faylda video oqimi topilmadi.');
        }

        $duration = (float) ($info['format']['duration'] ?? $video['duration'] ?? 0);

        if ($duration <= 0) {
            throw new VideoRejected('Video davomiyligini aniqlab bo\'lmadi.');
        }

        if ($duration > config('eduverse.video.max_duration_minutes') * 60) {
            throw new VideoRejected('Video juda uzun (ko\'pi bilan '.config('eduverse.video.max_duration_minutes').' daqiqa).');
        }

        // Telefon videolari: 90/270 gradusga burilgan bo'lsa en va bo'y almashadi.
        $rotation = abs((int) ($video['tags']['rotate'] ?? collect($video['side_data_list'] ?? [])->firstWhere('rotation')['rotation'] ?? 0));
        [$w, $h] = in_array($rotation % 180, [90], true) ? [$video['height'], $video['width']] : [$video['width'], $video['height']];

        return [
            'duration' => $duration,
            'width' => (int) $w,
            'height' => (int) $h,
            'has_audio' => $streams->contains(fn ($s) => ($s['codec_type'] ?? null) === 'audio'),
        ];
    }

    /**
     * @return array{renditions: list<array>, key: string}
     */
    public function transcode(VideoAsset $asset, string $source, array $probe): array
    {
        $disk = Storage::disk(config('eduverse.video.disk'));
        $outDir = $disk->path($asset->hlsDir());
        File::deleteDirectory($outDir);
        File::ensureDirectoryExists($outDir);

        // Har bir video uchun alohida kalit. Kalit fayli faqat ffmpeg ishlayotgan vaqtda diskda bo'ladi.
        $key = random_bytes(16);
        $work = storage_path('app/tmp/video-'.$asset->uuid.'-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($work);
        $keyFile = $work.'/enc.key';
        file_put_contents($keyFile, $key);
        // 1-qator: playlistga yoziladigan URI, 2-qator: kalit fayli, 3-qator: IV.
        file_put_contents($work.'/enc.keyinfo', "../key\n{$keyFile}\n".bin2hex(random_bytes(16))."\n");

        try {
            $renditions = [];
            foreach ($this->plan($probe['height']) as $r) {
                $name = $r['height'].'p';
                $dir = $outDir.'/'.$name;
                File::ensureDirectoryExists($dir);
                $this->encodeRendition($source, $dir, $r, $probe['has_audio'], $work.'/enc.keyinfo');

                $width = (int) (round($probe['width'] * $r['height'] / $probe['height'] / 2) * 2);
                $renditions[] = [
                    'name' => $name,
                    'width' => $width,
                    'height' => $r['height'],
                    'bandwidth' => ($r['video_kbps'] + ($probe['has_audio'] ? $r['audio_kbps'] : 0)) * 1000 * 11 / 10,
                ];
            }

            $this->writeMaster($outDir, $renditions, $probe['has_audio']);
            $this->thumbnail($source, $outDir.'/poster.jpg', $probe['duration']);
        } catch (\Throwable $e) {
            File::deleteDirectory($outDir);
            throw $e;
        } finally {
            File::deleteDirectory($work); // kalit faylini diskda qoldirmaymiz
        }

        return ['renditions' => $renditions, 'key' => $key];
    }

    /** Manbadan baland sifatlar tashlanadi; eng kichigi doim bo'ladi (kichik manba kattalashtirilmaydi). */
    private function plan(int $sourceHeight): array
    {
        $all = collect(config('eduverse.video.renditions'))->sortBy('height')->values();
        $fit = $all->filter(fn ($r) => $r['height'] <= $sourceHeight)->values();

        if ($fit->isEmpty()) {
            $smallest = $all->first();
            $smallest['height'] = max(2, intdiv($sourceHeight, 2) * 2);

            return [$smallest];
        }

        return $fit->all();
    }

    private function encodeRendition(string $source, string $dir, array $r, bool $hasAudio, string $keyInfo): void
    {
        $seg = (int) config('eduverse.video.segment_seconds');
        $args = [
            config('eduverse.video.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y',
            '-i', $source,
            '-map', '0:v:0',
            ...($hasAudio ? ['-map', '0:a:0'] : []),
            '-vf', "scale=-2:{$r['height']}:flags=lanczos,format=yuv420p",
            '-c:v', 'libx264', '-preset', config('eduverse.video.preset'), '-profile:v', 'main', '-crf', '23',
            '-maxrate', $r['video_kbps'].'k', '-bufsize', ($r['video_kbps'] * 2).'k',
            // Segment chegarasida kalit kadr bo'lishi uchun.
            '-force_key_frames', "expr:gte(t,n_forced*{$seg})", '-sc_threshold', '0',
            ...($hasAudio ? ['-c:a', 'aac', '-b:a', $r['audio_kbps'].'k', '-ac', '2'] : []),
            '-f', 'hls', '-hls_time', (string) $seg, '-hls_playlist_type', 'vod',
            '-hls_segment_type', 'mpegts',
            '-hls_segment_filename', $dir.'/seg-%05d.ts',
            '-hls_key_info_file', $keyInfo,
            $dir.'/index.m3u8',
        ];

        $result = Process::timeout(config('eduverse.video.transcode_timeout_minutes') * 60)->run($args);

        if (! $result->successful()) {
            throw new RuntimeException('ffmpeg xatosi: '.mb_substr(trim($result->errorOutput()), -400));
        }
    }

    private function writeMaster(string $outDir, array $renditions, bool $hasAudio): void
    {
        $codecs = $hasAudio ? 'avc1.4d401f,mp4a.40.2' : 'avc1.4d401f';
        $lines = ['#EXTM3U', '#EXT-X-VERSION:3'];

        foreach ($renditions as $r) {
            $lines[] = sprintf('#EXT-X-STREAM-INF:BANDWIDTH=%d,RESOLUTION=%dx%d,CODECS="%s"', $r['bandwidth'], $r['width'], $r['height'], $codecs);
            $lines[] = $r['name'].'/index.m3u8';
        }

        file_put_contents($outDir.'/master.m3u8', implode("\n", $lines)."\n");
    }

    private function thumbnail(string $source, string $target, float $duration): void
    {
        $at = (string) round(min(max($duration * 0.1, 0), 30), 2);
        Process::timeout(120)->run([
            config('eduverse.video.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y',
            '-ss', $at, '-i', $source, '-frames:v', '1', '-vf', 'scale=-2:480', '-q:v', '4', $target,
        ]);
    }
}
