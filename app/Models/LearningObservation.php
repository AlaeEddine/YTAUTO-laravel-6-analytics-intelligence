<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Observation deterministe issue de l'analyse des donnees reelles. */
class LearningObservation extends Model
{
    protected $table = 'l6_learning_observations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['observed_at' => 'datetime', 'data' => 'array'];
    }
}
