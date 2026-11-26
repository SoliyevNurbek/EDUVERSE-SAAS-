<?php

namespace App\Modules\Video\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use App\Modules\Video\Jobs\TranscodeVideo;
use App\Modules\Video\Models\VideoAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Shaxsiy videoni bo'laklab yuklash (markaz admini va o'qituvchi).
 *   POST   studio/videos                    {title, filename, size}      → {video, chunk_size, total_chunks}
 *   POST   studio/videos/{video}/chunks/{i} multipart `chunk`            → yuklangan bo'laklar soni
 *   GET    studio/videos/{video}                                          → holat + qaysi bo'laklar bor (davom ettirish)
 *   POST   studio/videos/{video}/complete                                → bo'laklar yig'iladi, navbatga qo'yiladi
 *   POST   studio/videos/{video}/retry                                   → failed bo'lsa qayta ishlash
 *   DELETE studio/videos/{video}
 * O'qituvchi faqat o'zi yuklagan videoni boshqaradi, markaz admini — hammasini.
 */
class VideoUploadController extends Controller
{
    public function index(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireStaff($request->user(), $tenant);

        $videos = $this->scope($request->user(), $tenant)
            ->withCount('lessons')
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (VideoAsset $v) => $v->toStudio());

        return response()->json(['data' => $videos]);
    }

    public function store(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireStaff($request->user(), $tenant);

        $max = config('eduverse.video.max_upload_mb');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'filename' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1', 'max:'.($max * 1024 * 1024)],
        ], [
            'size.max' => "Fayl juda katta (ko'pi bilan {$max} MB).",
        ]);

        $ext = strtolower(pathinfo($data['filename'], PATHINFO_EXTENSION));

        if (! in_array($ext, config('eduverse.video.extensions'), true)) {
            throw ValidationException::withMessages(['filename' => 'Bu format qabul qilinmaydi. MP4, MOV, MKV, WEBM yoki AVI yuklang.']);
        }

        // Tugallanmay qolgan yuklashlar disk to'ldirmasligi uchun.
        $pending = VideoAsset::where('tenant_id', $tenant->id)->where('uploaded_by_user_id', $request->user()->id)
            ->where('status', VideoAsset::STATUS_UPLOADING)->count();

        if ($pending >= 5) {
            throw ValidationException::withMessages(['filename' => 'Tugallanmagan yuklashlar ko\'p. Avval ularni yakunlang yoki o\'chiring.']);
        }

        $asset = new VideoAsset(['title' => $data['title'], 'provider' => VideoAsset::PROVIDER_PRIVATE, 'status' => VideoAsset::STATUS_UPLOADING]);
        $asset->tenant_id = $tenant->id;
        $asset->forceFill([
            'uploaded_by_user_id' => $request->user()->id,
            'original_name' => mb_substr(basename($data['filename']), 0, 255),
            'source_size' => $data['size'],
            'chunk_size' => (int) (config('eduverse.video.chunk_mb') * 1024 * 1024),
        ])->save();

        return response()->json(['data' => $this->uploadState($asset)], 201);
    }

    public function show(Request $request, Tenant $tenant, VideoAsset $video): JsonResponse
    {
        $this->authorizeVideo($request->user(), $tenant, $video);

        return response()->json(['data' => $this->uploadState($video)]);
    }

    public function chunk(Request $request, Tenant $tenant, VideoAsset $video, int $index): JsonResponse
    {
        $this->authorizeVideo($request->user(), $tenant, $video);
        abort_unless($video->status === VideoAsset::STATUS_UPLOADING, 409, 'Bu video uchun yuklash yakunlangan.');
        abort_unless($index >= 0 && $index < $video->totalChunks(), 422, 'Bo\'lak raqami noto\'g\'ri.');

        $request->validate(['chunk' => ['required', 'file']]);
        $file = $request->file('chunk');

        $last = $index === $video->totalChunks() - 1;
        $expected = $last ? $video->source_size - $index * $video->chunk_size : $video->chunk_size;

        if ($file->getSize() !== $expected) {
            throw ValidationException::withMessages(['chunk' => 'Bo\'lak hajmi noto\'g\'ri. Qayta yuboring.']);
        }

        $disk = Storage::disk(config('eduverse.video.disk'));
        $disk->putFileAs($video->uploadDir().'/chunks', $file, sprintf('%05d', $index));

        return response()->json(['data' => ['index' => $index, 'uploaded' => count($this->uploadedChunks($video))]]);
    }

    public function complete(Request $request, Tenant $tenant, VideoAsset $video): JsonResponse
    {
        $this->authorizeVideo($request->user(), $tenant, $video);

        // Ikki marta bosilsa ham bitta yig'ish bo'ladi.
        $claimed = VideoAsset::whereKey($video->id)->where('status', VideoAsset::STATUS_UPLOADING)
            ->update(['status' => VideoAsset::STATUS_QUEUED]);
        abort_unless($claimed === 1, 409, 'Bu video allaqachon yuborilgan.');

        $disk = Storage::disk(config('eduverse.video.disk'));
        $dir = $disk->path($video->uploadDir());
        $missing = array_diff(range(0, $video->totalChunks() - 1), $this->uploadedChunks($video));

        if ($missing) {
            $this->reopen($video);

            throw ValidationException::withMessages(['chunks' => 'Hamma bo\'laklar yuklanmagan ('.count($missing).' ta qoldi).']);
        }

        $target = fopen($dir.'/source', 'wb');

        foreach (range(0, $video->totalChunks() - 1) as $i) {
            $in = fopen($dir.'/chunks/'.sprintf('%05d', $i), 'rb');
            stream_copy_to_stream($in, $target);
            fclose($in);
        }

        fclose($target);
        clearstatcache();

        if (filesize($dir.'/source') !== $video->source_size) {
            File::delete($dir.'/source');
            $this->reopen($video);

            throw ValidationException::withMessages(['chunks' => 'Fayl hajmi mos kelmadi. Qayta yuklang.']);
        }

        File::deleteDirectory($dir.'/chunks');
        $video->refresh();
        TranscodeVideo::dispatch($video->id);

        return response()->json(['data' => $video->refresh()->toStudio(), 'message' => 'Video yuklandi. Qayta ishlanmoqda — tayyor bo\'lganda xabar beramiz.']);
    }

    public function retry(Request $request, Tenant $tenant, VideoAsset $video): JsonResponse
    {
        $this->authorizeVideo($request->user(), $tenant, $video);
        abort_unless($video->status === VideoAsset::STATUS_FAILED, 409, 'Faqat xato bilan tugagan videoni qayta ishlash mumkin.');
        abort_unless(Storage::disk(config('eduverse.video.disk'))->exists($video->uploadDir().'/source'), 422, 'Manba fayl saqlanmagan. Videoni qayta yuklang.');

        $video->forceFill(['status' => VideoAsset::STATUS_QUEUED, 'error' => null])->save();
        TranscodeVideo::dispatch($video->id);

        return response()->json(['data' => $video->toStudio(), 'message' => 'Qayta ishlashga yuborildi.']);
    }

    public function destroy(Request $request, Tenant $tenant, VideoAsset $video): JsonResponse
    {
        $this->authorizeVideo($request->user(), $tenant, $video);
        abort_if($video->status === VideoAsset::STATUS_PROCESSING, 409, 'Video hozir qayta ishlanmoqda. Tugagach o\'chiring.');

        DB::transaction(function () use ($video) {
            $video->lessons()->update(['video_asset_id' => null]);
            $video->playbackSessions()->delete();
            $video->delete();
        });

        $disk = Storage::disk(config('eduverse.video.disk'));
        File::deleteDirectory($disk->path($video->uploadDir()));
        File::deleteDirectory($disk->path($video->hlsDir()));

        return response()->json(['message' => 'Video o\'chirildi.']);
    }

    /** complete() statusni so'rov bilan o'zgartirgan — model eski, shuning uchun to'g'ridan-to'g'ri yangilanadi. */
    private function reopen(VideoAsset $video): void
    {
        VideoAsset::whereKey($video->id)->update(['status' => VideoAsset::STATUS_UPLOADING]);
    }

    private function scope(User $user, Tenant $tenant)
    {
        $query = VideoAsset::where('tenant_id', $tenant->id)->where('provider', VideoAsset::PROVIDER_PRIVATE);

        if (! $user->is_platform_admin && ! $user->hasTenantRole($tenant, User::ROLE_CENTER_ADMIN)) {
            $query->where('uploaded_by_user_id', $user->id);
        }

        return $query;
    }

    private function authorizeVideo(User $user, Tenant $tenant, VideoAsset $video): void
    {
        TenantAccess::requireStaff($user, $tenant);
        abort_unless($this->scope($user, $tenant)->whereKey($video->id)->exists(), 404);
    }

    /** @return list<int> */
    private function uploadedChunks(VideoAsset $video): array
    {
        $dir = Storage::disk(config('eduverse.video.disk'))->path($video->uploadDir().'/chunks');

        if (! is_dir($dir)) {
            return [];
        }

        return collect(scandir($dir))->filter(fn ($f) => preg_match('/^\d{5}$/', $f))->map(fn ($f) => (int) $f)->sort()->values()->all();
    }

    private function uploadState(VideoAsset $video): array
    {
        return [
            'video' => $video->toStudio(),
            'chunk_size' => $video->chunk_size,
            'total_chunks' => $video->totalChunks(),
            'uploaded_chunks' => $video->status === VideoAsset::STATUS_UPLOADING ? $this->uploadedChunks($video) : [],
        ];
    }
}
