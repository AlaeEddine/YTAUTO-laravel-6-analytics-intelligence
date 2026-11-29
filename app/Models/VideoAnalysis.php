<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Analyses technique (ffprobe optionnel) + editoriale (script L2 reel). */
class VideoAnalysis extends Model
{
    protected $table = 'l6_video_analyses';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['analyzed_at' => 'datetime', 'technical' => 'array', 'editorial' => 'array', 'score' => 'array'];
    }
}
