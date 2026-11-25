<?php

namespace App\Modules\Video\Services;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Video\Models\VideoAsset;
use Illuminate\Support\Facades\Http;
use Throwable;

class YouTubeService
{
    /**
     * youtube.com/watch?v=, youtu.be/, /embed/, /shorts/, /live/ havolalaridan yoki
     * to'g'ridan-to'g'ri 11 belgili ID dan video ID ni ajratadi.
     */
    public static function parseId(string $input): ?string
    {
        $input = trim($input);

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $input)) {
            return $input;
        }

        $pattern = '~^(?:https?://)?(?:www\.|m\.|music\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/|youtube-nocookie\.com/embed/)([A-Za-z0-9_-]{11})~i';

        return preg_match($pattern, $input, $m) ? $m[1] : null;
    }

    /**
     * YouTube oEmbed orqali sarlavha va muallifni oladi. Xato bo'lsa null.
     *
     * @return array{title: string, author_name: ?string, author_url: ?string}|null
     */
    public function metadata(string $videoId): ?array
    {
        if (! config('eduverse.youtube.oembed_enabled')) {
            return null;
        }

        try {
            $response = Http::timeout(8)->get('https://www.youtube.com/oembed', [
                'url' => 'https://www.youtube.com/watch?v='.$videoId,
                'format' => 'json',
            ]);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful() || ! is_string($response->json('title'))) {
            return null;
        }

        return [
            'title' => $response->json('title'),
            'author_name' => $response->json('author_name'),
            'author_url' => $response->json('author_url'),
        ];
    }

    public function createAsset(Tenant $tenant, string $videoId, ?array $known = null): VideoAsset
    {
        $meta = $known ?? $this->metadata($videoId);

        return VideoAsset::create([
            'tenant_id' => $tenant->id,
            'provider' => 'youtube',
            'external_id' => $videoId,
            'title' => $meta['title'] ?? null,
            'author_name' => $meta['author_name'] ?? null,
            'author_url' => $meta['author_url'] ?? null,
            'thumbnail_url' => 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg',
            'status' => 'ready',
        ]);
    }
}
