# EDUVERSE — Video Architecture

> **Scope:** Provider-independent video design | **Status:** Phase 3/4 draft; CDN/encoder and retention decisions remain open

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

> Amalga oshirilgan (2026-11-27): `App\Modules\Video` — `VideoUploadController`, `TranscodeVideo`, `VideoTranscoder`, `PlaybackController`.

```
Studiya → «Videolar»                                   (markaz admini — hammasi, o'qituvchi — o'zinikini)
  POST /t/{tenant}/studio/videos {title, filename, size}  → status uploading, 5 MB bo'laklar soni
  POST .../videos/{id}/chunks/{i}  (multipart, ketma-ket; uzilsa qayta yuboriladi; GET .../videos/{id} — qaysilari bor)
  POST .../videos/{id}/complete    → bo'laklar raqam tartibida yig'iladi, hajm tekshiriladi → status queued
        ↓ `video` navbati (alohida ulanish: retry_after 7500 s, worker --timeout=7200, nice 10)
  TranscodeVideo:
    ffprobe → video oqimi bormi, davomiylik ≤ 240 daq, burilish (telefon)
    ffmpeg  → har sifat uchun H.264/AAC, 6 s TS segment, AES-128 (har videoga alohida 16 baytli kalit)
              sifatlar: 360p (800k), 720p (2500k); manbadan balandi qilinmaydi
    master.m3u8 (nisbiy URI'lar), poster.jpg; kalit DB'da `encrypted` cast bilan, diskda kalit fayli qolmaydi
    → ready + o'qituvchiga xabar  |  yaroqsiz fayl → failed + sabab (qayta urinilmaydi, «Qayta ishlash» tugmasi)
  Manba (VIDEO_KEEP_SOURCE=false) tayyor bo'lgach o'chiriladi.
Darsga biriktirish: PATCH studio/lessons/{id} { video_id } (faqat shu markazning videosi).
Tozalash: eduverse:video-cleanup (har kuni 04:10) — eskirgan sessiyalar, 48 soatdan eski tugallanmagan yuklashlar.
```

Fayllar: `storage/app/private/videos/{uuid}/{master.m3u8, 360p/index.m3u8, 360p/seg-00000.ts, poster.jpg}` — ommaga ochiq emas.
CDN yo'q (bitta server); kerak bo'lsa segmentlarni signed-URL CDN'ga ko'chirish 9-bo'limda.

---

## 5. Signed Playback Session

```
POST /lessons/{id}/playback        → { path: "video/{token}/master.m3u8", expires_at, poster }
  canViewLesson (preview / yozilgan / markaz xodimi) tekshiriladi; token 48 belgi, faqat sha256 xeshi saqlanadi,
  muddati 4 soat; bitta foydalanuvchida ≤ 3 faol sessiya (eng eskisi bekor qilinadi).
GET  video/{token}/master.m3u8, {360p}/index.m3u8   — Laravel (no-store)
GET  video/{token}/key                              — Laravel; HUQUQ QAYTA TEKSHIRILADI (kursdan chiqarilsa → 403)
GET  video/{token}/{360p}/seg-NNNNN.ts             — Laravel token/sifat/nomni tekshiradi →
                                                      production: X-Accel-Redirect → nginx `internal` location beradi
```

- URI'lar nisbiy, shuning uchun playlistni qayta yozish shart emas; marshrutlarda qat'iy regex (yo'l bo'ylab chiqish yo'q).
- HLS pleyer Authorization header yubormaydi — token URL'da. U faqat shu video va 4 soatga yaroqli.
- Frontend: hls.js 1.7.4 (dinamik chunk), iOS Safari — native HLS. Har 30 s ko'rilgan vaqt `progress` ga yoziladi.
- **Bu DRM emas.** Ruxsati bor odam ekranni yozib olishi mumkin; maqsad — havola/faylni tarqatib bo'lmasligi va
  kursdan chiqarilgan foydalanuvchi davom eta olmasligi. Widevine/FairPlay kerak bo'lsa — tashqi provayder (10-bo'lim).

---

## 6. Video Access Logs Schema

Every playback attempt is logged:

```sql
video_access_logs:
  id, tenant_id, video_asset_id, lesson_id, user_id,
  playback_session_id, ip_address, user_agent_hash,
  event_type, occurred_at
```

---

## 7. Progress Tracking

```
Client-side player fires events every 30 seconds:
  POST /api/v1/lessons/{id}/progress
  { watched_seconds: 450, completed: false }

Server:
  - Updates cumulative lesson_progress.watched_seconds and last_position_seconds
  - Applies a server-owned completion rule; any threshold is configurable and must be approved
  - Sets is_completed and fires LessonCompleted only after the rule is satisfied
```

---

## 8. FFmpeg

- Production (Ubuntu 24.04): `provision.sh` `ffmpeg` paketini o'rnatadi; `eduverse:doctor` ffmpeg/ffprobe va `VIDEO_X_ACCEL_PREFIX` ni tekshiradi.
- Lokal (Windows): ffmpeg PATH'da bo'lsin yoki `.env` da `VIDEO_FFMPEG_BIN` / `VIDEO_FFPROBE_BIN`.
  Worker: `php artisan queue:work video --queue=video --timeout=7200`.
- Testlar haqiqiy ffmpeg bilan ishlaydi (`PrivateVideoTest`), topilmasa transkodlash testlari skip bo'ladi.
- Brauzer E2E: `npm run e2e:video` (backend, frontend va video worker yoqilgan bo'lsin).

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
