<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Journal immuable des evenements L2 -> L6 (aucune ecriture hors l6_*). */
class StrategyFeedback extends Model
{
    protected $table = 'l6_strategy_feedback';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'event_payload' => 'array',
            'l2_occurred_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }
}
