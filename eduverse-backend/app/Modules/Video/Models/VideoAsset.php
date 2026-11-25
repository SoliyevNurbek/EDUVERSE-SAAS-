<?php

namespace App\Modules\Video\Models;

use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;

class VideoAsset extends Model
{
    use UsesUuidKey;

    protected $fillable = [
        'tenant_id', 'provider', 'external_id', 'title', 'author_name', 'author_url',
        'thumbnail_url', 'duration_seconds', 'status',
    ];

    protected $hidden = ['id', 'tenant_id'];

    public function watchUrl(): ?string
    {
        return $this->provider === 'youtube' && $this->external_id
            ? 'https://www.youtube.com/watch?v='.$this->external_id
            : null;
    }

    public function embedUrl(): ?string
    {
        return $this->provider === 'youtube' && $this->external_id
            ? 'https://www.youtube-nocookie.com/embed/'.$this->external_id
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPlayback(): array
    {
        return [
            'id' => $this->uuid,
            'provider' => $this->provider,
            'youtube_id' => $this->provider === 'youtube' ? $this->external_id : null,
            'watch_url' => $this->watchUrl(),
            'embed_url' => $this->embedUrl(),
            'title' => $this->title,
            'author_name' => $this->author_name,
            'author_url' => $this->author_url,
            'thumbnail_url' => $this->thumbnail_url,
        ];
    }
}
