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
        return [
            'approved_at' => 'datetime',
            'applied_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'evidence' => 'array',
            'hypothesis' => 'array',
            'action' => 'array',
            'evaluation' => 'array',
        ];
    }

    public function isExpired(?\Carbon\CarbonInterface $at = null): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte($at ?? now());
    }

    public function isRevoked(): bool
    {
        return $this->status === 'revoked' || $this->revoked_at !== null;
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(RecommendationEvaluation::class, 'recommendation_id');
    }
}
