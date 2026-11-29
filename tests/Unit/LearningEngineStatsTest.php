<?php

namespace Tests\Unit;

use App\Services\Learning\LearningEngine;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Statistiques deterministes du LearningEngine (§8.2) : Pearson, moyenne,
 * confiance — verifiees sur donnees construites, SANS base.
 */
class LearningEngineStatsTest extends TestCase
{
    private object $engine;
    private ReflectionMethod $pearson;

    protected function setUp(): void
    {
        $this->engine = new LearningEngine();
        $method = new ReflectionMethod(LearningEngine::class, 'pearson');
        $method->setAccessible(true);
        $this->pearson = $method;
    }

    private function r(array $xs, array $ys): float
    {
        return (float) $this->pearson->invoke($this->engine, $xs, $ys);
    }

    public function test_correlation_parfaite_positive(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->r([1, 2, 3, 4], [2, 4, 6, 8]), 0.0001);
    }

    public function test_correlation_parfaite_negative(): void
    {
        $this->assertEqualsWithDelta(-1.0, $this->r([1, 2, 3, 4], [8, 6, 4, 2]), 0.0001);
    }

    public function test_aucune_correlation(): void
    {
        $this->assertEqualsWithDelta(0.0, $this->r([1, 2, 3, 4], [1, 1, 1, 1]), 0.0001);
    }

    public function test_echantillon_insuffisant_renvoie_zero(): void
    {
        $this->assertSame(0.0, $this->r([1, 2], [1, 2]));
        $this->assertSame(0.0, $this->r([], []));
    }
}
