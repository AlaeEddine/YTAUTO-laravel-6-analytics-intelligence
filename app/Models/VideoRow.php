<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Univers video L6 (reference l4_uploads + correlation L1-L3). */
class VideoRow extends Model
{
    protected $table = 'l6_videos';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'features' => 'array',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(AnalyticsSnapshot::class, 'video_id');
    }

    public function retentionPoints(): HasMany
    {
        return $this->hasMany(RetentionPoint::class, 'video_id');
    }

    public function deviceMetrics(): HasMany
    {
        return $this->hasMany(DeviceMetric::class, 'video_id');
    }

    public function thumbnailAnalysis()
    {
        return $this->hasOne(ThumbnailAnalysis::class, 'video_id');
    }

    public function videoAnalysis()
    {
        return $this->hasOne(VideoAnalysis::class, 'video_id');
    }

    public function mobileQuality()
    {
        // Alias used by autonomy asset checks; mobile readability is stored as a versioned score.
        return $this->hasOne(VideoScore::class, 'video_id')
            ->where('score_key', 'mobile_readability')
            ->where('version', (string) config('ytauto.learning.score_version', '1.0'));
    }

    public function scores(): HasMany
    {
        return $this->hasMany(VideoScore::class, 'video_id');
    }
}
