<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeographyMetric extends Model
{
    protected $table = 'l6_geography_metrics';
    protected $guarded = [];
    protected function casts(): array { return ['window_start' => 'date', 'window_end' => 'date', 'raw' => 'array']; }
}
