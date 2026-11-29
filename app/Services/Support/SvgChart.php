<?php

namespace App\Services\Support;

/**
 * SvgChart — graphiques SVG generes cote serveur (aucune dependance JS/CDN :
 * environnement XAMPP potentiellement hors ligne). Courbes et barres.
 */
class SvgChart
{
    /** Courbe (x en 1..100, y en 0..1). */
    public function line(array $xs, array $ys, int $width = 640, int $height = 200): string
    {
        if (count($xs) < 2 || count($xs) !== count($ys)) {
            return '<div class="hint">Données insuffisantes pour tracer la courbe.</div>';
        }

        $padding = 28;
        $minX = min($xs);
        $maxX = max($xs);
        $minY = 0;
        $maxY = 1;
        $plotW = $width - 2 * $padding;
        $plotH = $height - 2 * $padding;

        $points = [];
        foreach ($xs as $i => $x) {
            $px = $padding + (($x - $minX) / max(0.0001, $maxX - $minX)) * $plotW;
            $py = ($height - $padding) - (($ys[$i] - $minY) / max(0.0001, $maxY - $minY)) * $plotH;
            $points[] = sprintf('%.1f,%.1f', $px, $py);
        }

        $grid = '';
        for ($g = 0; $g <= 4; $g++) {
            $y = $padding + ($g / 4) * $plotH;
            $label = sprintf('%.0f%%', (1 - $g / 4) * 100);
            $grid .= '<line x1="'.$padding.'" y2="'.$y.'" y1="'.$y.'" x2="'.($width - $padding).'" stroke="#26324f" stroke-width="1"/>';
            $grid .= '<text x="2" y="'.($y + 4).'" fill="#7f8ba6" font-size="10">'.$label.'</text>';
        }

        return sprintf(
            '<svg viewBox="0 0 %d %d" xmlns="http://www.w3.org/2000/svg" role="img" class="chart">'.
            '%s<polyline fill="none" stroke="#4f8cff" stroke-width="2.5" points="%s"/>'.
            '</svg>',
            $width,
            $height,
            $grid,
            implode(' ', $points)
        );
    }

    /** Barres horizontales (labels, valeurs). */
    public function bars(array $labels, array $values, int $width = 640): string
    {
        if ($labels === []) {
            return '<div class="hint">Aucune donnée.</div>';
        }
        $rowH = 26;
        $height = count($labels) * $rowH + 16;
        $max = max($values) ?: 1;
        $svg = '<svg viewBox="0 0 '.$width.' '.$height.'" xmlns="http://www.w3.org/2000/svg" role="img" class="chart">';
        foreach ($labels as $i => $label) {
            $y = 8 + $i * $rowH;
            $barW = ($values[$i] / $max) * ($width - 260);
            $svg .= '<text x="0" y="'.($y + 15).'" fill="#93a0bd" font-size="12">'.htmlspecialchars((string) $label, ENT_QUOTES).'</text>';
            $svg .= '<rect x="180" y="'.$y.'" width="'.max(2, $barW).'" height="18" rx="4" fill="#4f8cff" opacity="0.85"/>';
            $svg .= '<text x="'.(184 + max(2, $barW)).'" y="'.($y + 13).'" fill="#d9e6ff" font-size="12">'.$this->fmt($values[$i]).'</text>';
        }
        return $svg.'</svg>';
    }

    private function fmt(float|int $v): string
    {
        return $v >= 1000 ? number_format((float) $v, 0, ',', ' ') : (string) round((float) $v, 3);
    }
}
