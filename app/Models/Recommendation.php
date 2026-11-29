<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Recommandation versionnee : problem -> evidence -> hypothesis -> action -> approbation -> evaluation. */
class Recommendation extends Model
{
    protected $table = 'l6_recommendations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'applied_at' => 'datetime', 'evidence' => 'array', 'hypothesis' => 'array', 'action' => 'array', 'evaluation' => 'array'];
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(RecommendationEvaluation::class, 'recommendation_id');
    }
}
