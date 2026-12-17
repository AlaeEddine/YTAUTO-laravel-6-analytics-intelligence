<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrafficSourceMetric extends Model
{
    protected $table = 'l6_traffic_source_metrics';
    protected $guarded = [];
    protected function casts(): array { return ['captured_on' => 'date', 'raw' => 'array']; }
}
