<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Video\Jobs\TranscodeVideo;
use App\Modules\Video\Models\PlaybackSession;
use App\Modules\Video\Models\VideoAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Haqiqiy ffmpeg bilan: kichik test video → bo'laklab yuklash → HLS (AES-128) → token bilan ko'rish.
 * ffmpeg topilmasa (VIDEO_FFMPEG_BIN / PATH) transkodlash testlari o'tkazib yuboriladi.
 */
class PrivateVideoTest extends EduverseTestCase
{
    private static ?string $sample = null;

    private Tenant $tenant;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['eduverse.video.chunk_mb' => 0.0625]); // 64 KB — bir nechta bo'lak bo'lishi uchun

        $this->tenant = $this->tenant();
        $this->teacher = $this->member($this->tenant, User::ROLE_TEACHER);
    }

    public function test_full_pipeline_upload_transcode_and_protected_playback(): void
    {
        $this->requireFfmpeg();
        $course = $this->publishedCourse($this->tenant, $this->teacher);
        $lesson = $course->lessons()->where('is_preview', false)->first();

        $video = $this->upload($this->teacher, file_get_contents($this->sample()));
        Queue::assertPushed(TranscodeVideo::class, fn ($job) => $job->assetId === $video->id);
        $this->assertSame(VideoAsset::STATUS_QUEUED, $video->refresh()->status);

        $this->runJob($video);
        $video->refresh();
        $this->assertSame(VideoAsset::STATUS_READY, $video->status, (string) $video->error);
        $this->assertSame(['360p'], collect($video->renditions)->pluck('name')->all()); // 480p manba → 720p yo'q
        $this->assertSame(4, $video->duration_seconds);
        $this->assertFalse(Storage::disk('local')->exists($video->uploadDir()), 'manba o\'chirilishi kerak');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->teacher->id]);

        // Kalit DB'da shifrlangan, diskda kalit fayli yo'q.
        $raw = (string) DB::table('video_assets')->where('id', $video->id)->value('encryption_key');
        $this->assertNotSame($video->encryption_key, $raw);
        $this->assertSame(16, strlen(base64_decode(Crypt::decryptString($raw))));
        $this->assertEmpty(array_filter(Storage::disk('local')->allFiles($video->hlsDir()), fn ($f) => str_ends_with($f, '.key')));

        // Darsga biriktirish.
        $this->actingAs($this->teacher)->patchJson("/api/v1/t/markaz/studio/lessons/{$lesson->uuid}", ['video_id' => $video->uuid])->assertOk();
        $this->assertSame($video->id, $lesson->refresh()->video_asset_id);

        // Yozilmagan o'quvchi — ruxsat yo'q.
        $student = User::factory()->create();
        $this->actingAs($student)->postJson("/api/v1/lessons/{$lesson->uuid}/playback")->assertForbidden();

        $this->postJson("/api/v1/courses/{$course->uuid}/enroll")->assertCreated();
        $this->getJson("/api/v1/lessons/{$lesson->uuid}")->assertOk()
            ->assertJsonPath('data.video.provider', 'private')
            ->assertJsonMissingPath('data.video.path');

        $path = $this->postJson("/api/v1/lessons/{$lesson->uuid}/playback")->assertOk()->json('data.path');
        $base = '/api/v1/'.dirname($path);

        // Playlistlar nisbiy URI bilan — token yo'lda, kalit `../key`.
        $master = $this->get('/api/v1/'.$path)->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')->getContent();
        $this->assertStringContainsString('360p/index.m3u8', $master);
        $media = $this->get($base.'/360p/index.m3u8')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/#EXT-X-KEY:METHOD=AES-128,URI="\.\.\/key",IV=0x[0-9a-f]{32}/i', $media);
        preg_match('/IV=0x([0-9a-f]{32})/i', $media, $iv);
        preg_match('/^(seg-\d{5}\.ts)$/m', $media, $seg);

        $key = $this->get($base.'/key')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertSame(16, strlen($key));

        $encrypted = $this->get($base.'/360p/'.$seg[1])->assertOk()->streamedContent();
        $this->assertNotSame("\x47", $encrypted[0], 'segment shifrlangan bo\'lishi kerak');
        $plain = openssl_decrypt($encrypted, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, hex2bin($iv[1]));
        $this->assertSame("\x47", $plain[0], 'shifr ochilgandan keyin MPEG-TS sync bayti');

        // Yo'l bo'ylab chiqib ketish va mavjud bo'lmagan sifat.
        $this->get($base.'/720p/index.m3u8')->assertNotFound();
        $this->get($base.'/360p/..%2F..%2Fmaster.m3u8')->assertNotFound();

        // Kursdan chiqarilsa kalit endi berilmaydi (segmentlar foydasiz).
        Enrollment::where('user_id', $student->id)->update(['status' => 'cancelled']);
        $this->get($base.'/key')->assertForbidden();

        // Muddat tugasa — hech narsa yo'q.
        $this->travel(5)->hours();
        $this->get('/api/v1/'.$path)->assertForbidden();
    }

    public function test_wrong_or_missing_token_is_rejected(): void
    {
        $this->get('/api/v1/video/'.str_repeat('a', 48).'/master.m3u8')->assertForbidden();
        $this->get('/api/v1/video/short/master.m3u8')->assertNotFound();
    }

    public function test_session_limit_per_user(): void
    {
        config(['eduverse.video.max_sessions_per_user' => 2]);
        [$course, $lesson] = $this->readyVideoLesson();
        $student = User::factory()->create();
        $this->actingAs($student)->postJson("/api/v1/courses/{$course->uuid}/enroll")->assertCreated();

        $paths = collect(range(1, 3))->map(fn () => $this->postJson("/api/v1/lessons/{$lesson->uuid}/playback")->assertOk()->json('data.path'));

        $this->assertSame(2, PlaybackSession::where('user_id', $student->id)->count());
        $this->get('/api/v1/'.$paths[0])->assertForbidden(); // eng eskisi bekor qilindi
        $this->get('/api/v1/'.$paths[2])->assertOk();
    }

    public function test_segments_are_handed_to_nginx_when_x_accel_is_configured(): void
    {
        config(['eduverse.video.x_accel_prefix' => '/_protected_video']);
        [$course, $lesson, $video] = $this->readyVideoLesson();
        Storage::disk('local')->put($video->hlsDir().'/360p/seg-00000.ts', 'TS');
        $this->actingAs(User::factory()->create())->postJson("/api/v1/courses/{$course->uuid}/enroll")->assertCreated();

        $path = $this->postJson("/api/v1/lessons/{$lesson->uuid}/playback")->assertOk()->json('data.path');
        $this->get('/api/v1/'.dirname($path).'/360p/seg-00000.ts')
            ->assertOk()
            ->assertHeader('X-Accel-Redirect', "/_protected_video/{$video->hlsDir()}/360p/seg-00000.ts")
            ->assertHeader('Content-Type', 'video/mp2t');
    }

    public function test_upload_validation_and_ownership(): void
    {
        $this->actingAs($this->teacher)->postJson('/api/v1/t/markaz/studio/videos', ['title' => 'X', 'filename' => 'virus.exe', 'size' => 100])
            ->assertJsonValidationErrors('filename');
        $this->postJson('/api/v1/t/markaz/studio/videos', ['title' => 'X', 'filename' => 'a.mp4', 'size' => 5 * 1024 * 1024 * 1024])
            ->assertJsonValidationErrors('size');

        $init = $this->postJson('/api/v1/t/markaz/studio/videos', ['title' => 'Dars', 'filename' => 'a.mp4', 'size' => 100_000])->assertCreated();
        $id = $init->json('data.video.id');
        $this->assertSame(2, $init->json('data.total_chunks'));

        // Noto'g'ri hajmdagi bo'lak, chegaradan tashqari raqam, yakunlanmagan yuklash.
        $this->post("/api/v1/t/markaz/studio/videos/{$id}/chunks/0", ['chunk' => UploadedFile::fake()->createWithContent('c', str_repeat('x', 10))], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('chunk');
        $this->post("/api/v1/t/markaz/studio/videos/{$id}/chunks/7", ['chunk' => UploadedFile::fake()->createWithContent('c', 'x')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->postJson("/api/v1/t/markaz/studio/videos/{$id}/complete")->assertJsonValidationErrors('chunks');
        $this->assertSame(VideoAsset::STATUS_UPLOADING, VideoAsset::where('uuid', $id)->value('status'));

        // Boshqa o'qituvchi ko'rmaydi, markaz admini ko'radi, o'quvchi — umuman yo'q, boshqa markaz — yo'q.
        $other = $this->member($this->tenant, User::ROLE_TEACHER);
        $this->actingAs($other)->getJson("/api/v1/t/markaz/studio/videos/{$id}")->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/t/markaz/studio/videos')->assertOk()->assertJsonCount(0, 'data');
        $admin = $this->member($this->tenant, User::ROLE_CENTER_ADMIN);
        $this->actingAs($admin)->getJson("/api/v1/t/markaz/studio/videos/{$id}")->assertOk();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/t/markaz/studio/videos')->assertForbidden();
        $foreign = $this->tenant('boshqa');
        $this->actingAs($this->member($foreign, User::ROLE_CENTER_ADMIN))->getJson("/api/v1/t/boshqa/studio/videos/{$id}")->assertNotFound();

        // Boshqa markaz o'z darsiga bu markazning videosini biriktira olmaydi.
        $foreignTeacher = $this->member($foreign, User::ROLE_TEACHER);
        $foreignLesson = $this->publishedCourse($foreign, $foreignTeacher)->lessons()->first();
        $this->actingAs($foreignTeacher)->patchJson("/api/v1/t/boshqa/studio/lessons/{$foreignLesson->uuid}", ['video_id' => $id])
            ->assertJsonValidationErrors('video_id');
    }

    public function test_non_video_file_fails_with_reason(): void
    {
        $this->requireFfmpeg();
        $video = $this->upload($this->teacher, random_bytes(150_000), 'fake.mp4');
        $this->runJob($video);

        $video->refresh();
        $this->assertSame(VideoAsset::STATUS_FAILED, $video->status);
        $this->assertStringContainsString('video sifatida', $video->error);

        // Manba saqlanib qoladi — retry mumkin (yana rad etiladi, lekin endpoint ishlaydi).
        $this->actingAs($this->teacher)->postJson("/api/v1/t/markaz/studio/videos/{$video->uuid}/retry")->assertOk();
        $this->assertSame(VideoAsset::STATUS_QUEUED, $video->refresh()->status);
    }

    public function test_delete_detaches_lessons_and_files(): void
    {
        [$course, $lesson, $video] = $this->readyVideoLesson();
        Storage::disk('local')->put($video->hlsDir().'/master.m3u8', '#EXTM3U');

        $this->actingAs($this->teacher)->deleteJson("/api/v1/t/markaz/studio/videos/{$video->uuid}")->assertOk();

        $this->assertNull($lesson->refresh()->video_asset_id);
        $this->assertModelMissing($video);
        $this->assertFalse(Storage::disk('local')->exists($video->hlsDir()));
    }

    private function upload(User $user, string $bytes, string $name = 'dars.mp4'): VideoAsset
    {
        $init = $this->actingAs($user)->postJson('/api/v1/t/markaz/studio/videos', ['title' => 'Sinov darsi', 'filename' => $name, 'size' => strlen($bytes)])
            ->assertCreated()->json('data');
        $chunks = str_split($bytes, $init['chunk_size']);
        $this->assertCount($init['total_chunks'], $chunks);

        // Teskari tartibda va bittasini ikki marta — yig'ish raqam bo'yicha bo'ladi.
        foreach ([...array_reverse(array_keys($chunks)), 0] as $i) {
            $this->post("/api/v1/t/markaz/studio/videos/{$init['video']['id']}/chunks/{$i}", [
                'chunk' => UploadedFile::fake()->createWithContent('chunk', $chunks[$i]),
            ], ['Accept' => 'application/json'])->assertOk();
        }

        $this->getJson("/api/v1/t/markaz/studio/videos/{$init['video']['id']}")->assertJsonCount(count($chunks), 'data.uploaded_chunks');
        $this->postJson("/api/v1/t/markaz/studio/videos/{$init['video']['id']}/complete")->assertOk();
        $this->postJson("/api/v1/t/markaz/studio/videos/{$init['video']['id']}/complete")->assertStatus(409);

        return VideoAsset::where('uuid', $init['video']['id'])->firstOrFail();
    }

    private function runJob(VideoAsset $video): void
    {
        app()->call([new TranscodeVideo($video->id), 'handle']);
    }

    /** @return array{0: Course, 1: Lesson, 2: VideoAsset} */
    private function readyVideoLesson(): array
    {
        $course = $this->publishedCourse($this->tenant, $this->teacher);
        $lesson = $course->lessons()->where('is_preview', false)->first();
        $video = new VideoAsset(['provider' => VideoAsset::PROVIDER_PRIVATE, 'status' => VideoAsset::STATUS_READY, 'title' => 'V']);
        $video->tenant_id = $this->tenant->id;
        $video->forceFill(['uploaded_by_user_id' => $this->teacher->id, 'renditions' => [['name' => '360p']], 'encryption_key' => base64_encode(random_bytes(16))])->save();
        Storage::disk('local')->put($video->hlsDir().'/master.m3u8', "#EXTM3U\n");
        $lesson->forceFill(['video_asset_id' => $video->id])->save();

        return [$course, $lesson, $video];
    }

    private function requireFfmpeg(): void
    {
        foreach (['ffmpeg' => 'VIDEO_FFMPEG_BIN', 'ffprobe' => 'VIDEO_FFPROBE_BIN'] as $bin => $env) {
            $path = getenv($env) ?: $bin;

            if (! Process::run([$path, '-version'])->successful()) {
                $this->markTestSkipped("{$bin} topilmadi ({$env} ni bering).");
            }

            config(["eduverse.video.{$bin}" => $path]);
        }
    }

    /** 4 soniyalik 640x480 test video (ovozli), bir marta yaratiladi. */
    private function sample(): string
    {
        if (self::$sample && is_file(self::$sample)) {
            return self::$sample;
        }

        $target = sys_get_temp_dir().'/eduverse-test-'.getmypid().'.mp4';
        Process::run([
            config('eduverse.video.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y',
            '-f', 'lavfi', '-i', 'testsrc=size=640x480:rate=25:duration=4',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=4',
            '-c:v', 'libx264', '-preset', 'ultrafast', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', $target,
        ])->throw();

        return self::$sample = $target;
    }
}
