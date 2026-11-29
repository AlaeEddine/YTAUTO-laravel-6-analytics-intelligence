<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mesures YouTube Analytics API par video/jour (valeurs API, jamais calculees). */
class AnalyticsSnapshot extends Model
{
    protected $table = 'l6_analytics_snapshots';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['captured_on' => 'date', 'raw' => 'array'];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(VideoRow::class, 'video_id');
    }
}
