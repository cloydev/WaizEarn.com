<?php
declare(strict_types=1);

/**
 * Server-side layout resolution.
 *
 * The stage presets live here as well as in layout.js so index.php can render a
 * correct, complete screen before any JavaScript runs (§15). JS re-runs the same
 * relaxation once it boots and takes over on resize.
 */

/** Normalised [x, y, scale] positions in 0..1 stage space, by app count. */
const WH_STAGE_PRESETS = [
    1 => [[0.50, 0.50, 1.00]],
    2 => [[0.30, 0.40, 0.94], [0.70, 0.62, 0.94]],
    3 => [[0.50, 0.22, 1.00], [0.21, 0.66, 0.88], [0.79, 0.70, 0.88]],
    4 => [[0.27, 0.24, 0.86], [0.73, 0.28, 0.86], [0.22, 0.70, 0.86], [0.77, 0.74, 0.86]],
    5 => [[0.50, 0.17, 0.94], [0.18, 0.44, 0.80], [0.82, 0.47, 0.80], [0.32, 0.79, 0.80], [0.70, 0.82, 0.80]],
    6 => [[0.26, 0.19, 0.78], [0.74, 0.21, 0.78], [0.15, 0.50, 0.78], [0.85, 0.53, 0.78], [0.34, 0.81, 0.78], [0.68, 0.84, 0.78]],
];

/**
 * Resolve positions for $count apps inside a stage of $w by $h.
 *
 * Mirrors layout.js exactly: preset lookup, twelve relaxation passes, clamp to
 * the stage on every pass. Returns ['mode' => 'constellation'|'rail', 'cards' => [...]].
 */
function whResolveStage(int $count, float $w = 360, float $h = 380, ?int $maxStage = null): array
{
    $maxStage = $maxStage ?? whSettingInt('max_stage_apps', 6);
    if ($count < 1) return ['mode' => 'constellation', 'cards' => []];
    // Past the preset ceiling the stage becomes a horizontal snap rail instead
    // of growing vertically, which is what would introduce a scrollbar.
    if ($count > $maxStage || $count > 6) return ['mode' => 'rail', 'cards' => []];

    $base = min($w * 0.30, $h * 0.24);
    $preset = WH_STAGE_PRESETS[$count] ?? WH_STAGE_PRESETS[6];

    $pts = [];
    foreach ($preset as $p) {
        $pts[] = ['x' => $p[0] * $w, 'y' => $p[1] * $h, 'r' => ($base * $p[2]) / 2 * 1.18];
    }

    $n = count($pts);
    for ($iteration = 0; $iteration < 12; $iteration++) {
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $dx = $pts[$j]['x'] - $pts[$i]['x'];
                $dy = $pts[$j]['y'] - $pts[$i]['y'];
                $d = sqrt($dx * $dx + $dy * $dy);
                if ($d <= 0) $d = 0.001;
                $min = $pts[$i]['r'] + $pts[$j]['r'];
                if ($d < $min) {
                    $push = ($min - $d) / 2;
                    $ux = $dx / $d;
                    $uy = $dy / $d;
                    $pts[$i]['x'] -= $ux * $push;
                    $pts[$i]['y'] -= $uy * $push;
                    $pts[$j]['x'] += $ux * $push;
                    $pts[$j]['y'] += $uy * $push;
                }
            }
        }
        foreach ($pts as &$p) {
            $p['x'] = min(max($p['x'], $p['r']), $w - $p['r']);
            $p['y'] = min(max($p['y'], $p['r']), $h - $p['r']);
        }
        unset($p);
    }

    $cards = [];
    foreach ($pts as $i => $p) {
        $size = $p['r'] * 2 / 1.18;
        $cards[] = [
            'size'  => round($size, 2),
            'left'  => round($p['x'] - $size / 2, 2),
            'top'   => round($p['y'] - $size / 2, 2),
            'delay' => round($i * 0.62, 2),
            'dur'   => round(5.2 + $i * 0.45, 2),
        ];
    }
    return ['mode' => 'constellation', 'cards' => $cards];
}

/**
 * Overlap and bounds audit for the dashboard's Layout Safety Check (§13.7).
 * Returns a list of problems; an empty list means the layout is clean.
 */
function whAuditStage(int $count, float $w = 360, float $h = 380): array
{
    $resolved = whResolveStage($count, $w, $h);
    $problems = [];
    if ($resolved['mode'] === 'rail') return $problems;

    $cards = $resolved['cards'];
    foreach ($cards as $i => $a) {
        if ($a['left'] < -0.5 || $a['top'] < -0.5
            || $a['left'] + $a['size'] > $w + 0.5
            || $a['top'] + $a['size'] > $h + 0.5) {
            $problems[] = 'Card ' . ($i + 1) . ' sits outside the stage.';
        }
        foreach ($cards as $j => $b) {
            if ($j <= $i) continue;
            $overlapX = $a['left'] < $b['left'] + $b['size'] && $b['left'] < $a['left'] + $a['size'];
            $overlapY = $a['top'] < $b['top'] + $b['size'] && $b['top'] < $a['top'] + $a['size'];
            if ($overlapX && $overlapY) {
                $problems[] = 'Cards ' . ($i + 1) . ' and ' . ($j + 1) . ' overlap.';
            }
        }
    }
    return $problems;
}

/** Relative luminance, for the contrast check the safety report runs. */
function whLuminance(string $hex): float
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) return 0.0;
    $channel = static function (float $c): float {
        $c /= 255;
        return $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * $channel((float) hexdec(substr($hex, 0, 2)))
         + 0.7152 * $channel((float) hexdec(substr($hex, 2, 2)))
         + 0.0722 * $channel((float) hexdec(substr($hex, 4, 2)));
}

function whContrastRatio(string $a, string $b): float
{
    $la = whLuminance($a);
    $lb = whLuminance($b);
    $hi = max($la, $lb);
    $lo = min($la, $lb);
    return round(($hi + 0.05) / ($lo + 0.05), 2);
}
