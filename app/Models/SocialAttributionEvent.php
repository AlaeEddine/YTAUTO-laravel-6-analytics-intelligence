<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialAttributionEvent extends Model
{
    protected $table = 'l6_social_attribution_events';
    protected $guarded = [];
    protected $casts = [
        'metric_date' => 'date',
        'collected_at' => 'datetime',
        'ingested_at' => 'datetime',
        'payload' => 'array',
        'provenance' => 'array',
        'metric_value' => 'float',
    ];
}
