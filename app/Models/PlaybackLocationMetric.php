<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlaybackLocationMetric extends Model
{
    protected $table = 'l6_playback_location_metrics';
    protected $guarded = [];
    protected function casts(): array { return ['captured_on' => 'date', 'raw' => 'array']; }
}
