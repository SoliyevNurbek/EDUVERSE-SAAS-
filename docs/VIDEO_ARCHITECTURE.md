# EDUVERSE — Video Architecture

> **Scope:** Initial provider-independent video design | **Status:** Draft for review; CDN/encoder not selected

---

## 1. Design Goal

A **provider-independent video management layer** that works with:
- YouTube (embed, unlisted, public)
- Private uploaded videos (HLS + CDN)
- Future providers (Vimeo, Cloudflare Stream, Mux, etc.)

The lesson model never references a provider directly — it references a `VideoAsset` record, and the `VideoAsset` holds provider-specific details.

---

## 2. Provider Abstraction

```php
interface VideoProviderInterface
{
    public function store(UploadedFile $file, array $options): VideoAsset;
    public function delete(VideoAsset $asset): bool;
    public function getPlaybackUrl(VideoAsset $asset, string $token): string;
    public function getStatus(VideoAsset $asset): string;
    public function getMetadata(VideoAsset $asset): array;
}
```

Implementations:
- `YouTubeVideoProvider` — wraps YouTube Data API v3
- `PrivateVideoProvider` — local/S3 upload → encoding pipeline
- Future: `CloudflareStreamProvider`, `MuxProvider`

The `VideoProviderFactory` resolves the correct provider based on `VideoAsset::provider`.

---

## 3. YouTube Integration

### What YouTube Provides
| Feature | Available | Notes |
|---|---|---|
| Embed player | ✅ | Via iframe embed URL |
| Unlisted video | ✅ | Link-based access; anyone with link can view |
| Private video | ⚠️ | Requires OAuth; viewer must be added to authorized list |
| View tracking | ✅ | Via JS postMessage API events |
| Download prevention | ❌ | Cannot prevent download by determined users |
| Token-gated access | ❌ | YouTube does not support server-enforced access tokens |

> [!WARNING]
> **YouTube Unlisted videos are NOT private.** Anyone who obtains the URL can watch the video. For true access control, use the private video pipeline.
> **YouTube Private videos** require the viewer to have a Google account added to the authorized list — not suitable for most student use cases.

### YouTube Embed Implementation
```
1. Instructor provides YouTube video URL
2. Backend extracts video ID, validates it
3. Stores VideoAsset { provider: 'youtube', external_id: 'VIDEO_ID' }
4. Frontend renders YouTube iframe embed with player parameters:
   - autoplay, modestbranding, rel=0
   - JS API enabled for progress tracking via postMessage
5. Progress events captured and sent to POST /lessons/{id}/progress
```

---

## 4. Private Video Pipeline

```
Upload → Storage → Processing Queue → HLS Encoding → CDN Push → Ready

Step 1: UPLOAD
  POST /api/v1/videos/upload
  - Multipart upload accepted by backend
  - Stored temporarily in local/S3 storage
  - VideoAsset record created { status: 'pending' }

Step 2: QUEUE
  - ProcessVideoUpload job dispatched
  - Job picks up raw file from temp storage

Step 3: ENCODE
  - EncodeVideoToHls job:
    - Calls FFmpeg (or external encoder API)
    - Produces HLS segments + master playlist (.m3u8)
    - Multiple quality renditions (360p, 480p, 720p, 1080p if source allows)
  - VideoAsset updated { status: 'processing' }

Step 4: CDN PUSH
  - PushVideoToCdn job:
    - Uploads HLS segments to CDN origin
    - Updates VideoAsset { status: 'ready', hls_playlist_url: '...', cdn_url: '...' }

Step 5: NOTIFICATION
  - VideoProcessingComplete event fired
  - Instructor notified
  - Lesson becomes playable
```

---

## 5. Signed Playback Session

```
Illustrative playback capability (signed format is not yet selected):
{
  "sub": "user_uuid",
  "vid": "video_uuid",
  "tid": "tenant_uuid",
  "iat": 1700000000,
  "exp": 1700000900,    ← 15 minute window
  "jti": "unique_session_id"
}

Signing key management, rotation, token format, and CDN verification method must be selected before implementation.

Validation on playback request:
1. Verify signature
2. Check exp not passed
3. Check expiry, audience, session binding, and revocation policy
4. Recheck user access at session issuance and apply the approved revalidation policy
5. Authorize the manifest and all referenced segments for the same short-lived session
6. Log playback activity without recording bearer tokens
7. Serve the manifest or issue CDN authorization compatible with HLS segment requests
```

---

## 6. Video Access Logs Schema

Every playback attempt is logged:

```sql
video_access_logs:
  id, tenant_id, video_asset_id, user_id,
  playback_session_id, ip_address, user_agent,
  event_type ENUM('token_issued','playback_started','playback_ended','access_denied'),
  created_at
```

---

## 7. Progress Tracking

```
Client-side player fires events every 30 seconds:
  POST /api/v1/lessons/{id}/progress
  { watched_seconds: 450, completed: false }

Server:
  - Updates lesson_progress.watch_seconds
  - If watch_seconds >= threshold (e.g., 80% of duration):
    - Sets is_completed = true
    - Fires LessonCompleted event
```

---

## 8. FFmpeg Availability Note

> [!IMPORTANT]
> FFmpeg availability in the current OpenServer setup was not verified. For local development:
> - Install FFmpeg separately on Windows
> - Or defer private video encoding to a simple "mark as ready after upload" stub
> - Or use an external encoding service (Cloudflare Stream, AWS Elastic Transcoder)
>
> On production Ubuntu: `apt install ffmpeg` is straightforward.

---

## 9. CDN Integration

The CDN layer is **provider-abstracted**. Configuration drives behavior:

```env
VIDEO_CDN_DRIVER=local          # illustrative local setting
VIDEO_CDN_DRIVER=bunnycdn       # illustrative candidate
VIDEO_CDN_DRIVER=cloudflare     # illustrative candidate
VIDEO_CDN_DRIVER=s3             # illustrative candidate
```

The `StorageDriverInterface` handles upload/delete. The `PlaybackTokenService` generates CDN-specific signed URLs where the CDN supports it (e.g., BunnyCDN signed URLs, CloudFront signed cookies).

---

## 10. Provider Decision Guide

| Use Case | Recommended Provider |
|---|---|
| Public promotional content | YouTube (public) |
| Course preview clips | YouTube (unlisted) + note to instructors |
| Paid course lessons | Private video pipeline |
| Live streaming | Out of scope v1 (future: Agora / Jitsi) |
| Downloadable resources | File Management module (not Video) |
