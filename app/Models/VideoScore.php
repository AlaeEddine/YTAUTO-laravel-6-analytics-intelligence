<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Score versionne, recalculable : facteurs + pondérations exposes, base (measured/calculated/simulation) declaree. */
class VideoScore extends Model
{
    protected $table = 'l6_video_scores';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['calculated_at' => 'datetime', 'factors' => 'array', 'weights' => 'array'];
    }
}
