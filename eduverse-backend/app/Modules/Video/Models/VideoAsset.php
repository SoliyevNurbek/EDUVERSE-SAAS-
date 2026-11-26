<?php

namespace App\Modules\Video\Models;

use App\Models\User;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Shared\UsesUuidKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoAsset extends Model
{
    use UsesUuidKey;

    public const PROVIDER_YOUTUBE = 'youtube';

    public const PROVIDER_PRIVATE = 'private';

    public const STATUS_UPLOADING = 'uploading';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'tenant_id', 'provider', 'external_id', 'title', 'author_name', 'author_url',
        'thumbnail_url', 'duration_seconds', 'status',
    ];

    protected $hidden = ['id', 'tenant_id', 'uploaded_by_user_id', 'encryption_key'];

    protected function casts(): array
    {
        return [
            'renditions' => 'array',
            'encryption_key' => 'encrypted',
            'processed_at' => 'datetime',
            'source_size' => 'integer',
        ];
    }

    public function isPrivate(): bool
    {
        return $this->provider === self::PROVIDER_PRIVATE;
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'video_asset_id');
    }

    public function playbackSessions(): HasMany
    {
        return $this->hasMany(PlaybackSession::class);
    }

    /** Manba bo'laklari va yig'ilgan fayl (private disk ichida). */
    public function uploadDir(): string
    {
        return 'video-uploads/'.$this->uuid;
    }

    /** Tayyor HLS fayllari (private disk ichida). */
    public function hlsDir(): string
    {
        return 'videos/'.$this->uuid;
    }

    public function totalChunks(): int
    {
        return $this->chunk_size ? (int) ceil($this->source_size / $this->chunk_size) : 0;
    }

    public function watchUrl(): ?string
    {
        return $this->provider === self::PROVIDER_YOUTUBE && $this->external_id
            ? 'https://www.youtube.com/watch?v='.$this->external_id
            : null;
    }

    public function embedUrl(): ?string
    {
        return $this->provider === self::PROVIDER_YOUTUBE && $this->external_id
            ? 'https://www.youtube-nocookie.com/embed/'.$this->external_id
            : null;
    }

    /**
     * Dars sahifasi uchun. Private video manzili bu yerda YO'Q — uni `POST /lessons/{id}/playback` beradi.
     *
     * @return array<string, mixed>
     */
    public function toPlayback(): array
    {
        return [
            'id' => $this->uuid,
            'provider' => $this->provider,
            'status' => $this->status,
            'youtube_id' => $this->provider === self::PROVIDER_YOUTUBE ? $this->external_id : null,
            'watch_url' => $this->watchUrl(),
            'embed_url' => $this->embedUrl(),
            'title' => $this->title,
            'author_name' => $this->author_name,
            'author_url' => $this->author_url,
            'thumbnail_url' => $this->thumbnail_url,
            'duration_seconds' => $this->duration_seconds,
        ];
    }

    /** Studiya (o'qituvchi) uchun. */
    public function toStudio(): array
    {
        return [
            'id' => $this->uuid,
            'title' => $this->title,
            'original_name' => $this->original_name,
            'status' => $this->status,
            'error' => $this->error,
            'size' => $this->source_size,
            'duration_seconds' => $this->duration_seconds,
            'height' => $this->height,
            'renditions' => collect($this->renditions ?? [])->pluck('name')->values()->all(),
            'thumbnail_url' => $this->thumbnail_url,
            'lessons_count' => $this->lessons_count ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
            'processed_at' => $this->processed_at?->toIso8601String(),
        ];
    }
}
