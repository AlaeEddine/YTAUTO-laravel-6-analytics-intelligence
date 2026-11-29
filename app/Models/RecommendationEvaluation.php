<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Evaluation d'une recommandation (baseline vs productions posterieures). */
class RecommendationEvaluation extends Model
{
    protected $table = 'l6_recommendation_evaluations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['measured_at' => 'datetime', 'period_start' => 'date', 'period_end' => 'date', 'baseline' => 'array', 'variant' => 'array', 'metrics' => 'array'];
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class, 'recommendation_id');
    }
}
