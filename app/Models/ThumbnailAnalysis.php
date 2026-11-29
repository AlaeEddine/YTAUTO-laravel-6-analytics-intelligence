<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Analyse de miniature (SIMULATION technique, jamais presentee comme mesure YouTube). */
class ThumbnailAnalysis extends Model
{
    protected $table = 'l6_thumbnail_analyses';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['analyzed_at' => 'datetime', 'metrics' => 'array', 'downscale_scores' => 'array', 'ocr_text' => 'array', 'score' => 'array'];
    }
}
