<?php

namespace App\Modules\Courses\Models;

use App\Modules\Shared\UsesUuidKey;
use App\Modules\Video\Models\VideoAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lesson extends Model
{
    use UsesUuidKey;

    protected $fillable = ['title', 'content', 'position', 'duration_seconds', 'is_preview'];

    protected $hidden = ['id', 'tenant_id', 'course_id', 'section_id', 'video_asset_id'];

    protected function casts(): array
    {
        return ['is_preview' => 'boolean'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(VideoAsset::class, 'video_asset_id');
    }
}
