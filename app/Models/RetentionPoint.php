<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Point d'une courbe de retention (dimension elapsedVideoTimeRatio, 1..100). */
class RetentionPoint extends Model
{
    protected $table = 'l6_retention_points';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['captured_on' => 'date'];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(VideoRow::class, 'video_id');
    }
}
