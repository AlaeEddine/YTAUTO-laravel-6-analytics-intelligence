<?php

namespace Tests\Unit;

use App\Services\Support\SvgChart;
use PHPUnit\Framework\TestCase;

/**
 * Scores et graphiques : bases declarees (measured/calculated/simulation),
 * aucun graphique fabrique sans donnees.
 */
class ScoresBasisTest extends TestCase
{
    public function test_courbe_svg_requiert_au_moins_deux_points(): void
    {
        $svg = (new SvgChart())->line([1], [0.5]);
        $this->assertStringContainsString('insuffisantes', $svg);
    }

    public function test_courbe_svg_tracable(): void
    {
        $svg = (new SvgChart())->line([1, 50, 100], [1.0, 0.5, 0.2]);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('polyline', $svg);
    }

    public function test_barres_vides_declarent_absence(): void
    {
        $svg = (new SvgChart())->bars([], []);
        $this->assertStringContainsString('Aucune donnée', $svg);
    }

    public function test_barres_generees(): void
    {
        $svg = (new SvgChart())->bars(['MOBILE', 'DESKTOP'], [800, 200]);
        $this->assertStringContainsString('<rect', $svg);
    }
}
