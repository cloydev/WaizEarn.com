<?php
declare(strict_types=1);
/**
 * Ranking pictures (owner, 2026-11-29): "every sunday morning … waizearn_bot a Image sized 4:3 which is the top 1 to 3 and
 * top 4 top 30 users in the ranking from learnify, hearnify, paldearn global … like the actual image of the app … it show
 * users profile and their usernames like j***l and score and rewards" — and Saturday's Pald Raffle reminder carries "that
 * box in pald raffle page which is the users inside and the claw".
 *
 *   wzriEngine()                 can this server draw them (GD + FreeType + JPEG + the fonts)?
 *   wzriMakeRankings([apps])     the Sunday pictures: Pald Earn (Global), Learnify, Hearnify — files + public addresses
 *   wzriMakeRaffle($data, $dir)  the Pald Raffle crystal box (data: RaffleService::picture())
 *
 * Each picture is the face of that app's own ranking page: the top three on a podium (crown, gold / silver / bronze
 * rings, photo, masked name, score and the prize of the place), places 4–30 in three columns with the same details.
 * The numbers come from the very functions the apps draw their pages from — wlrBoard (Learnify), PulseService::board
 * (Hearnify), RankingService::view (Pald Earn, Global board) — read as a viewer who is nobody, so every name is masked
 * by that app's own rule. A place nobody holds yet still shows its prize ("Open spot · Be the first").
 *
 * Drawn on the server with PHP's GD (the host has no browser) at twice the size, then scaled down so every curve is
 * smooth. Fonts in shared/fonts (SIL Open Font License): Inter for Learnify and Hearnify, Pald Earn's own Manrope and
 * Space Grotesk for Pald Earn. A letter no font has (an emoji, Chinese …) becomes "*", like the rest of a masked name.
 * Photos: the players' own (a file of ours, or Telegram / Google picture addresses, fetched together with a short
 * time limit); anyone without one gets the app's initial-letter avatar.
 *
 * Files: uploads/auto-updates/rank-<app>-<time>-<random>.jpg (public by address, never listed), the newest WZRI_KEEP of
 * each kind kept. Nothing here writes to any database.
 */

if (!function_exists('wzriEngine')) {

define('WZRI_W', 1600);             // 4:3
define('WZRI_H', 1200);
define('WZRI_SS', 2);               // drawn at 2×, scaled down
define('WZRI_DIR', 'uploads/auto-updates');
define('WZRI_KEEP', 12);            // pictures kept per kind — live pictures (shared/live-media.php) are drawn at most every
                                    // 10 minutes, so a queued send always still finds its file
define('WZRI_FONTS', [
    'inter' => ['semi' => 'Inter-SemiBold.ttf', 'bold' => 'Inter-Bold.ttf', 'xbold' => 'Inter-ExtraBold.ttf', 'black' => 'Inter-Black.ttf'],
    'pald'  => ['semi' => 'Manrope-SemiBold.ttf', 'bold' => 'Manrope-Bold.ttf', 'xbold' => 'Manrope-ExtraBold.ttf', 'black' => 'SpaceGrotesk-Bold.ttf'],
]);

/** The site's folder (public_html). */
function wzriRoot(): string { return dirname(__DIR__); }

/** Can this server draw the pictures? ['ok' => bool, 'why' => what is missing]. */
function wzriEngine(): array
{
    if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) return ['ok' => false, 'why' => 'The PHP image library (GD) is off on this server. Turn on the "gd" extension in the hosting panel › PHP extensions.'];
    if (!function_exists('imagettftext') || !function_exists('imagettfbbox')) return ['ok' => false, 'why' => 'The PHP image library on this server cannot write text (GD without FreeType).'];
    if (!function_exists('imagejpeg')) return ['ok' => false, 'why' => 'The PHP image library on this server cannot write JPEG pictures.'];
    foreach (WZRI_FONTS as $set) foreach ($set as $f) if (!is_file(__DIR__ . '/fonts/' . $f)) return ['ok' => false, 'why' => 'A font file is missing: shared/fonts/' . $f . '.'];
    $info = function_exists('gd_info') ? gd_info() : [];
    return ['ok' => true, 'why' => '', 'gd' => (string) ($info['GD Version'] ?? ''), 'webp' => function_exists('imagecreatefromwebp')];
}

/** A font file of a set ('inter' | 'pald') and weight ('semi' | 'bold' | 'xbold' | 'black'). */
function wzriFont(string $set, string $weight): string
{
    $f = WZRI_FONTS[$set][$weight] ?? WZRI_FONTS['inter']['bold'];
    return __DIR__ . '/fonts/' . $f;
}

/** Text the fonts can draw: fancy letters become plain ones where Unicode says so (𝐉 → J); any other character none of
 *  the fonts has (emoji, Chinese, Thai …) becomes "*" — masked names are stars in the middle anyway. */
function wzriSafe(string $s): string
{
    if (class_exists('Normalizer')) { $n = Normalizer::normalize($s, Normalizer::FORM_KC); if (is_string($n)) $s = $n; }
    // Invisible marks: zero-width characters, direction marks, variation selectors, the Hangul filler, private use.
    $s = (string) preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FE00}-\x{FE0F}\x{3164}\x{E000}-\x{F8FF}\x{FFF0}-\x{FFFF}]/u', '', $s);
    $out = '';
    foreach (mb_str_split($s) as $ch) {
        $cp = mb_ord($ch);
        $ok = ($cp >= 0x20 && $cp <= 0x7E) || ($cp >= 0xA0 && $cp <= 0x24F) || ($cp >= 0x370 && $cp <= 0x52F) || ($cp >= 0x1E00 && $cp <= 0x1EFF)
            || ($cp >= 0x2010 && $cp <= 0x2027) || ($cp >= 0x20A0 && $cp <= 0x20BF);
        $out .= $ok ? $ch : '*';
    }
    return $out;
}

function wzriNum(float|int $n, int $decimals = 0): string { return number_format((float) $n, $decimals); }

/** Hearnify's own short numbers (waizCompact in its app.js): 950 · 12.5k · 1.2M. */
function wzriCompact(float|int $n): string
{
    $n = (float) $n;
    $trim = static function (float $v): string { $v = floor($v * 100 + 1e-7) / 100; return (string) preg_replace('/\.?0+$/', '', number_format($v, 2)); };
    $a = abs($n);
    if ($a < 1e3) return number_format((float) (int) $n);
    if ($a < 1e6) return $trim($n / 1e3) . 'k';
    if ($a < 1e9) return $trim($n / 1e6) . 'M';
    return $trim($n / 1e9) . 'B';
}

/* ======================================================================================================== the canvas */

/** One picture being drawn: every coordinate is in final pixels, scaled by WZRI_SS inside. */
final class WzriCanvas
{
    public \GdImage $im;
    private array $colors = [];
    private static array $files = [];

    public function __construct(public int $w = WZRI_W, public int $h = WZRI_H, public int $s = WZRI_SS)
    {
        $im = imagecreatetruecolor($w * $s, $h * $s);
        if (!$im) throw new RuntimeException('The picture could not be started (memory).');
        $this->im = $im;
        imagealphablending($this->im, true);
    }

    private function k(float $v): int { return (int) round($v * $this->s); }

    /** '#RRGGBB' (+ opacity 0…1) as a GD colour. */
    public function c(string $hex, float $a = 1.0): int
    {
        $key = $hex . '|' . round($a, 3);
        if (isset($this->colors[$key])) return $this->colors[$key];
        $h = ltrim($hex, '#');
        $r = hexdec(substr($h, 0, 2)); $g = hexdec(substr($h, 2, 2)); $b = hexdec(substr($h, 4, 2));
        return $this->colors[$key] = imagecolorallocatealpha($this->im, (int) $r, (int) $g, (int) $b, (int) round(127 - max(0.0, min(1.0, $a)) * 127));
    }

    /** A colour between two, for gradients. */
    private function mix(string $a, string $b, float $t, float $alpha): int
    {
        $p = static fn(string $h): array => [hexdec(substr(ltrim($h, '#'), 0, 2)), hexdec(substr(ltrim($h, '#'), 2, 2)), hexdec(substr(ltrim($h, '#'), 4, 2))];
        [$r1, $g1, $b1] = $p($a); [$r2, $g2, $b2] = $p($b);
        $t = max(0.0, min(1.0, $t));
        $hex = sprintf('#%02X%02X%02X', (int) round($r1 + ($r2 - $r1) * $t), (int) round($g1 + ($g2 - $g1) * $t), (int) round($b1 + ($b2 - $b1) * $t));
        return $this->c($hex, $alpha);
    }

    /** A vertical gradient over the whole picture. */
    public function background(string $top, string $bottom): void
    {
        $H = $this->h * $this->s; $W = $this->w * $this->s;
        imagealphablending($this->im, false);
        for ($y = 0; $y < $H; $y++) imageline($this->im, 0, $y, $W - 1, $y, $this->mix($top, $bottom, $y / max(1, $H - 1), 1.0));
        imagealphablending($this->im, true);
    }

    /** A soft light: stacked translucent ellipses, brightest in the middle. */
    public function glow(float $cx, float $cy, float $rx, float $ry, string $hex, float $peak = 0.35, int $steps = 26): void
    {
        $each = 1 - pow(1 - $peak, 1 / $steps);
        for ($i = $steps; $i >= 1; $i--) {
            $f = $i / $steps;
            imagefilledellipse($this->im, $this->k($cx), $this->k($cy), $this->k($rx * 2 * $f), $this->k($ry * 2 * $f), $this->c($hex, $each));
        }
    }

    /** Horizontal span of a rounded rectangle at row $y (scaled px), or null outside it. */
    private static function span(int $x0, int $y0, int $x1, int $y1, int $r, int $y): ?array
    {
        if ($y < $y0 || $y > $y1) return null;
        $dx = 0;
        if ($r > 0) {
            $dy = $y < $y0 + $r ? ($y0 + $r) - $y : ($y > $y1 - $r ? $y - ($y1 - $r) : 0);
            if ($dy > 0) $dx = $r - sqrt(max(0, $r * $r - $dy * $dy));
        }
        return [(int) round($x0 + $dx), (int) round($x1 - $dx)];
    }

    /** A rounded rectangle, one colour or a vertical gradient ($to), with opacity (and $toA for the bottom). */
    public function rect(float $x, float $y, float $w, float $h, float $r, string $fill, float $a = 1.0, ?string $to = null, ?float $toA = null): void
    {
        $x0 = $this->k($x); $y0 = $this->k($y); $x1 = $this->k($x + $w) - 1; $y1 = $this->k($y + $h) - 1;
        $rr = min($this->k($r), (int) floor(($x1 - $x0) / 2), (int) floor(($y1 - $y0) / 2));
        $n = max(1, $y1 - $y0);
        for ($yy = $y0; $yy <= $y1; $yy++) {
            $sp = self::span($x0, $y0, $x1, $y1, $rr, $yy);
            if (!$sp || $sp[1] < $sp[0]) continue;
            $t = ($yy - $y0) / $n;
            $col = $to !== null || $toA !== null ? $this->mix($fill, $to ?? $fill, $t, $a + (($toA ?? $a) - $a) * $t) : $this->c($fill, $a);
            imageline($this->im, $sp[0], $yy, $sp[1], $yy, $col);
        }
    }

    /** The outline of a rounded rectangle, $width thick (inside the box). */
    public function stroke(float $x, float $y, float $w, float $h, float $r, float $width, string $hex, float $a = 1.0, ?string $to = null, ?float $toA = null): void
    {
        $x0 = $this->k($x); $y0 = $this->k($y); $x1 = $this->k($x + $w) - 1; $y1 = $this->k($y + $h) - 1;
        $rr = min($this->k($r), (int) floor(($x1 - $x0) / 2), (int) floor(($y1 - $y0) / 2));
        $t = max(1, $this->k($width));
        $ix0 = $x0 + $t; $iy0 = $y0 + $t; $ix1 = $x1 - $t; $iy1 = $y1 - $t; $ir = max(0, $rr - $t);
        $n = max(1, $y1 - $y0);
        for ($yy = $y0; $yy <= $y1; $yy++) {
            $o = self::span($x0, $y0, $x1, $y1, $rr, $yy);
            if (!$o) continue;
            $f = ($yy - $y0) / $n;
            $col = $to !== null || $toA !== null ? $this->mix($hex, $to ?? $hex, $f, $a + (($toA ?? $a) - $a) * $f) : $this->c($hex, $a);
            $in = ($ix1 > $ix0 && $iy1 > $iy0) ? self::span($ix0, $iy0, $ix1, $iy1, $ir, $yy) : null;
            if (!$in) { imageline($this->im, $o[0], $yy, $o[1], $yy, $col); continue; }
            if ($in[0] - 1 >= $o[0]) imageline($this->im, $o[0], $yy, $in[0] - 1, $yy, $col);
            if ($in[1] + 1 <= $o[1]) imageline($this->im, $in[1] + 1, $yy, $o[1], $yy, $col);
        }
    }

    /** A filled circle, one colour or a vertical gradient from $hex (top) to $to (bottom). */
    public function circle(float $cx, float $cy, float $r, string $hex, float $a = 1.0, ?string $to = null): void
    {
        if ($to === null) { imagefilledellipse($this->im, $this->k($cx), $this->k($cy), $this->k($r * 2), $this->k($r * 2), $this->c($hex, $a)); return; }
        $R = $r * $this->s; $X = $cx * $this->s; $Y = $cy * $this->s;
        for ($yy = (int) floor($Y - $R); $yy <= (int) ceil($Y + $R); $yy++) {
            $dy = $yy - $Y; if (abs($dy) > $R) continue;
            $dx = sqrt($R * $R - $dy * $dy);
            imageline($this->im, (int) round($X - $dx), $yy, (int) round($X + $dx), $yy, $this->mix($hex, $to, ($yy - ($Y - $R)) / max(1, 2 * $R), $a));
        }
    }

    /** A ring: the band between radius $r and $r - $width. */
    public function ring(float $cx, float $cy, float $r, float $width, string $hex, float $a = 1.0, ?string $to = null): void
    {
        $R = $r * $this->s; $Ri = max(0, ($r - $width) * $this->s); $X = $cx * $this->s; $Y = $cy * $this->s;
        for ($yy = (int) floor($Y - $R); $yy <= (int) ceil($Y + $R); $yy++) {
            $dy = $yy - $Y; if (abs($dy) > $R) continue;
            $o = sqrt($R * $R - $dy * $dy);
            $col = $to === null ? $this->c($hex, $a) : $this->mix($hex, $to, ($yy - ($Y - $R)) / max(1, 2 * $R), $a);
            if (abs($dy) >= $Ri) { imageline($this->im, (int) round($X - $o), $yy, (int) round($X + $o), $yy, $col); continue; }
            $i = sqrt($Ri * $Ri - $dy * $dy);
            imageline($this->im, (int) round($X - $o), $yy, (int) round($X - $i), $yy, $col);
            imageline($this->im, (int) round($X + $i), $yy, (int) round($X + $o), $yy, $col);
        }
    }

    /** A thick line with round ends. */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width, string $hex, float $a = 1.0): void
    {
        $len = hypot($x2 - $x1, $y2 - $y1); if ($len <= 0) return;
        $nx = -($y2 - $y1) / $len * $width / 2; $ny = ($x2 - $x1) / $len * $width / 2;
        $pts = [$this->k($x1 + $nx), $this->k($y1 + $ny), $this->k($x2 + $nx), $this->k($y2 + $ny), $this->k($x2 - $nx), $this->k($y2 - $ny), $this->k($x1 - $nx), $this->k($y1 - $ny)];
        $col = $this->c($hex, $a);
        imagefilledpolygon($this->im, $pts, $col);
        imagefilledellipse($this->im, $this->k($x1), $this->k($y1), $this->k($width), $this->k($width), $col);
        imagefilledellipse($this->im, $this->k($x2), $this->k($y2), $this->k($width), $this->k($width), $col);
    }

    /** A filled polygon from [x, y, x, y …] in final pixels. */
    public function poly(array $pts, string $hex, float $a = 1.0): void
    {
        imagefilledpolygon($this->im, array_map(fn($v) => $this->k((float) $v), $pts), $this->c($hex, $a));
    }

    /* ---------------------------------------------------------------- text */

    private static function pt(float $px): float { return $px * 0.75; }   // GD sizes are points at 96 dpi

    public function width(string $t, string $font, float $px, float $track = 0.0): float
    {
        if ($t === '') return 0.0;
        if ($track == 0.0) { $b = imagettfbbox(self::pt($px), 0, $font, $t); return $b ? (float) ($b[2] - $b[0]) : 0.0; }
        $w = 0.0;
        foreach (mb_str_split($t) as $ch) $w += $this->width($ch, $font, $px) + $track;
        return $w - $track;
    }

    /** Text on a baseline at $y; $align 'left' | 'center' | 'right' around $x. Returns its width. */
    public function text(string $t, string $font, float $px, float $x, float $y, string $hex, float $a = 1.0, string $align = 'left', float $track = 0.0): float
    {
        if ($t === '') return 0.0;
        $w = $this->width($t, $font, $px, $track);
        $x0 = $align === 'center' ? $x - $w / 2 : ($align === 'right' ? $x - $w : $x);
        $col = $this->c($hex, $a);
        if ($track == 0.0) { imagettftext($this->im, self::pt($px) * $this->s, 0, $this->k($x0), $this->k($y), $col, $font, $t); return $w; }
        foreach (mb_str_split($t) as $ch) {
            imagettftext($this->im, self::pt($px) * $this->s, 0, $this->k($x0), $this->k($y), $col, $font, $ch);
            $x0 += $this->width($ch, $font, $px) + $track;
        }
        return $w;
    }

    /** The largest size ≤ $px (down to $min) at which the text fits $max; then shortened with "…". */
    public function fit(string $t, string $font, float $px, float $max, float $min = 10.0): array
    {
        for ($s = $px; $s >= $min; $s -= 1) if ($this->width($t, $font, $s) <= $max) return [$t, $s];
        $cut = $t;
        while (mb_strlen($cut) > 1 && $this->width($cut . '…', $font, $min) > $max) $cut = mb_substr($cut, 0, -1);
        return [rtrim($cut) . '…', $min];
    }

    /** Words wrapped into lines no wider than $max. */
    public function wrap(string $t, string $font, float $px, float $max): array
    {
        $lines = []; $cur = '';
        foreach (preg_split('/\s+/u', trim($t)) ?: [] as $word) {
            $try = $cur === '' ? $word : $cur . ' ' . $word;
            if ($cur !== '' && $this->width($try, $font, $px) > $max) { $lines[] = $cur; $cur = $word; }
            else $cur = $try;
        }
        if ($cur !== '') $lines[] = $cur;
        return $lines;
    }

    /* ---------------------------------------------------------------- pictures */

    /** A picture file (PNG / JPEG / WebP) of ours, loaded once per run (shrunk: a photo is drawn 172 px wide at most). */
    public static function file(string $path): ?\GdImage
    {
        if (array_key_exists($path, self::$files)) return self::$files[$path];
        $im = null;
        if (is_file($path) && filesize($path) <= 6 * 1024 * 1024) {
            $bytes = @file_get_contents($path);
            if (is_string($bytes) && $bytes !== '') $im = self::decode($bytes);
        }
        return self::$files[$path] = $im;
    }

    /** Picture bytes → a small GD image (≤ 360 px on its longer side, transparency kept), or null. */
    public static function decode(string $bytes): ?\GdImage
    {
        $x = @imagecreatefromstring($bytes);
        if (!$x) return null;
        $w = imagesx($x); $h = imagesy($x);
        if (max($w, $h) > 360) {
            $f = 360 / max($w, $h);
            $small = imagecreatetruecolor(max(1, (int) round($w * $f)), max(1, (int) round($h * $f)));
            if ($small) {
                imagealphablending($small, false); imagesavealpha($small, true);
                imagefill($small, 0, 0, imagecolorallocatealpha($small, 0, 0, 0, 127));
                imagecopyresampled($small, $x, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
                imagedestroy($x);
                $x = $small;
            }
        }
        imagealphablending($x, true); imagesavealpha($x, true);
        return $x;
    }

    /** A picture into a box (keeps its transparency). */
    public function image(?\GdImage $src, float $x, float $y, float $w, float $h): void
    {
        if (!$src) return;
        imagecopyresampled($this->im, $src, $this->k($x), $this->k($y), 0, 0, $this->k($w), $this->k($h), imagesx($src), imagesy($src));
    }

    /** A picture cut to a circle (its centre, cover-fitted). */
    public function photo(\GdImage $src, float $cx, float $cy, float $r): void
    {
        $d = max(2, $this->k($r * 2));
        $sq = imagecreatetruecolor($d, $d);
        if (!$sq) return;
        $sw = imagesx($src); $sh = imagesy($src); $side = min($sw, $sh);
        imagecopyresampled($sq, $src, 0, 0, (int) floor(($sw - $side) / 2), (int) floor(($sh - $side) / 2), $d, $d, $side, $side);
        $R = $d / 2; $X0 = $this->k($cx) - (int) floor($R); $Y0 = $this->k($cy) - (int) floor($R);
        for ($yy = 0; $yy < $d; $yy++) {
            $dy = $yy + 0.5 - $R; $half = sqrt(max(0, $R * $R - $dy * $dy));
            $a = (int) round($R - $half); $b = (int) round($R + $half);
            if ($b > $a) imagecopy($this->im, $sq, $X0 + $a, $Y0 + $yy, $a, $yy, $b - $a, 1);
        }
        imagedestroy($sq);
    }

    /** Write the picture: scaled down to its final size, JPEG. */
    public function save(string $file, int $quality = 90): void
    {
        $out = imagecreatetruecolor($this->w, $this->h);
        if (!$out) throw new RuntimeException('The picture could not be finished (memory).');
        imagecopyresampled($out, $this->im, 0, 0, 0, 0, $this->w, $this->h, $this->w * $this->s, $this->h * $this->s);
        imageinterlace($out, true);
        $tmp = $file . '.' . getmypid() . '.tmp';
        $ok = imagejpeg($out, $tmp, $quality);
        imagedestroy($out);
        if (!$ok || !@rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('The picture could not be saved in ' . basename(dirname($file)) . '/.'); }
    }

    public function __destruct() { if (isset($this->im)) @imagedestroy($this->im); }
}

/* ======================================================================================================== photos */

/** The players' photos, fetched together: [source => GdImage|null]. A source is our own file path or an https address of
 *  Telegram, Google or this site. Unknown hosts, slow answers, big files and broken pictures fall back to the initial. */
function wzriPhotos(array $sources, float $budget = 7.0): array
{
    $out = []; $remote = [];
    foreach (array_unique(array_filter(array_map('strval', $sources))) as $src) {
        $out[$src] = null;
        if (preg_match('#^https://#i', $src)) {
            $host = strtolower((string) parse_url($src, PHP_URL_HOST));
            if (preg_match('/(^|\.)(t\.me|telegram\.org|telesco\.pe|telegram-cdn\.org|cdn-telegram\.org|googleusercontent\.com|waizearn\.com)$/', $host)) $remote[] = $src;
            continue;
        }
        $file = wzriLocalFile($src);
        if ($file !== null) $out[$src] = WzriCanvas::file($file);
    }
    if (!$remote || !function_exists('curl_multi_init') || (defined('WZRI_OFFLINE') && WZRI_OFFLINE)) return $out;
    $mh = curl_multi_init(); $handles = [];
    foreach (array_slice($remote, 0, 40) as $src) {
        $ch = curl_init($src);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => (int) max(2, min(6, ceil($budget))), CURLOPT_SSL_VERIFYPEER => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'WaizEarn-RankPictures/1.0', CURLOPT_BUFFERSIZE => 65536,
            CURLOPT_NOPROGRESS => false, CURLOPT_PROGRESSFUNCTION => static fn($c, $dlTotal, $dl) => $dl > 3 * 1024 * 1024 ? 1 : 0]);
        curl_multi_add_handle($mh, $ch);
        $handles[$src] = $ch;
    }
    $until = microtime(true) + $budget;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) curl_multi_select($mh, 0.2);
    } while ($running && $status === CURLM_OK && microtime(true) < $until);
    foreach ($handles as $src => $ch) {
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $bytes = $code === 200 ? curl_multi_getcontent($ch) : null;
        if (is_string($bytes) && $bytes !== '' && strlen($bytes) <= 3 * 1024 * 1024) $out[$src] = WzriCanvas::decode($bytes);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $out;
}

/** Our own picture file from an app's avatar value (uploads/…, ../uploads/…, /learnify/uploads/…), only inside the site. */
function wzriLocalFile(string $src): ?string
{
    $src = trim($src);
    if ($src === '' || $src === 'default' || str_contains($src, '..' . '/..') || preg_match('#^[a-z]+:#i', $src)) return null;
    $rel = ltrim((string) preg_replace('#^(\.\./)+#', '', str_replace('\\', '/', $src)), '/');
    $root = str_replace('\\', '/', wzriRoot());
    foreach ([$root . '/' . $rel, $root . '/learnify/' . $rel, $root . '/hearnify/' . $rel, $root . '/paldearn/' . $rel] as $f) {
        $real = realpath($f);
        if ($real === false || !is_file($real)) continue;
        $real = str_replace('\\', '/', $real);
        if (!str_starts_with($real, $root . '/') || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $real)) continue;
        return $real;
    }
    return null;
}

/* ======================================================================================================== the apps */

/** Colours, fonts and words of each app's ranking picture. */
function wzriTheme(string $app): array
{
    $root = wzriRoot();
    return match ($app) {
        'learnify' => ['app' => 'learnify', 'name' => 'Learnify', 'kicker' => 'QUIZ LEAGUE · WEEKLY RANKING', 'font' => 'inter',
            'bg1' => '#0B1E4F', 'bg2' => '#03081A', 'glow1' => '#1F63F0', 'glow2' => '#4FB3FF', 'accent' => '#5CC2FF', 'accent2' => '#2A6BF2',
            'ink' => '#F1F6FF', 'mute' => '#A3B6DC', 'card' => '#7FA6FF', 'bar' => '#4FB3FF',
            // Learnify's own mark (owner, 2026-11-29: apple-touch-icon.png is the Waiz Earn "W", not Learnify).
            'logo' => $root . '/learnify/images/learnify-logo-t.png', 'av' => [['#5B8CFF', '#2A4FD9'], ['#45C4FF', '#1E7FD6'], ['#7C6CFF', '#4B3AD6'], ['#3FD4B4', '#1E9C84'], ['#FF8FA3', '#D94F6A'], ['#FFC861', '#D9901F']],
            'icons' => ['points' => $root . '/learnify/images/icons/point.webp', 'wc' => $root . '/learnify/images/icons/waizcash.webp']],
        'hearnify' => ['app' => 'hearnify', 'name' => 'Hearnify', 'kicker' => 'PULSE · WEEKLY RANKING', 'font' => 'inter',
            'bg1' => '#2B1250', 'bg2' => '#0B0616', 'glow1' => '#8B5CF6', 'glow2' => '#EC4899', 'accent' => '#E0A8FF', 'accent2' => '#9B5CF6',
            'ink' => '#FBF5FF', 'mute' => '#C3AFDE', 'card' => '#C9A2FF', 'bar' => '#D99BFF',
            'logo' => $root . '/hearnify/images/hearnify-logo-t.png', 'av' => [['#A66BFF', '#6A35D9'], ['#FF7AB8', '#D23C83'], ['#6FA8FF', '#3A63D6'], ['#45D6C0', '#1E9C8C'], ['#FFB36B', '#D9792A'], ['#C38BFF', '#8A4CDB']],
            'icons' => ['points' => $root . '/hearnify/images/icons/points.webp', 'cash' => $root . '/hearnify/images/icons/hearncash.webp']],
        default => ['app' => 'paldearn', 'name' => 'Pald Earn', 'kicker' => 'GLOBAL · WEEKLY RANKING', 'font' => 'pald',
            'bg1' => '#1A1D63', 'bg2' => '#060820', 'glow1' => '#6366F1', 'glow2' => '#F2B83A', 'accent' => '#B4BCFF', 'accent2' => '#6366F1',
            'ink' => '#F2F3FF', 'mute' => '#A9AFD9', 'card' => '#A5ADFF', 'bar' => '#8B8CF8',
            'logo' => $root . '/paldearn/images/logo-mark.png', 'av' => [['#8B8CF8', '#5459C9'], ['#79D7C3', '#2FA98D'], ['#F39E9B', '#D9645E'], ['#F6C85A', '#D99418'], ['#DFA4B4', '#B7647D'], ['#9FC8FF', '#4F86E0']],
            'icons' => ['gold' => $root . '/paldearn/images/icons/golddiamond.webp', 'iron' => $root . '/paldearn/images/icons/iron.webp']],
    };
}

/** "Nov 23 – Nov 29" from a week's first and last day. */
function wzriWeekLabel(int $start, int $endExclusive): string
{
    $tz = new DateTimeZone('Asia/Manila');
    $a = (new DateTimeImmutable('@' . $start))->setTimezone($tz);
    $b = (new DateTimeImmutable('@' . ($endExclusive - 1)))->setTimezone($tz);
    return $a->format('M j') . ' – ' . $b->format('M j');
}

/** Learnify's Quiz League, as its ranking page shows it (shared/learnify-rankings.php wlrBoard + screens.js row()). */
function wzriLearnify(): array
{
    if (!function_exists('wlrBoard')) require_once __DIR__ . '/learnify-rankings.php';
    $b = wlrBoard(0, 'weekly');
    $tiers = array_values(array_filter((array) ($b['tiers'] ?? []), static fn($t) => !empty($t['active']) && ((float) $t['points'] > 0 || (float) $t['wc'] > 0 || (float) $t['xp'] > 0)));
    $tierOf = static function (int $rank) use ($tiers): ?array { foreach ($tiers as $t) if ($rank >= (int) $t['rank_from'] && $rank <= (int) $t['rank_to']) return $t; return null; };
    $shares = (array) ($b['ad_pool']['shares'] ?? []); $cash = (array) ($b['ad_pool']['cash_shares_wc'] ?? []);
    $rows = []; $prizes = [];
    foreach ((array) ($b['rows'] ?? []) as $r) {
        $avatar = (string) ($r['avatar'] ?? '');
        $rows[(int) $r['rank']] = ['name' => (string) $r['name'], 'avatar' => $avatar === 'default' ? '' : $avatar, 'score' => (int) $r['score'], 'score_text' => wzriNum((int) $r['score'])];
    }
    for ($rank = 1; $rank <= 30; $rank++) {
        $t = $tierOf($rank);
        $pts = ($t ? (float) $t['points'] : 0) + (float) ($shares[$rank - 1] ?? 0);
        $wc = ($t ? (float) $t['wc'] : 0) + (float) ($cash[$rank - 1] ?? 0);
        $chips = [];
        if ($pts > 0) $chips[] = ['icon' => 'points', 'text' => wzriNum($pts)];
        if ($wc > 0) $chips[] = ['icon' => 'wc', 'text' => number_format($wc, 2) . ' WC'];
        if (!$chips && $t && (float) $t['xp'] > 0) $chips[] = ['icon' => '', 'text' => wzriNum((float) $t['xp']) . ' XP'];
        $prizes[$rank] = $chips;
    }
    $p = (array) ($b['period'] ?? []);
    $start = strtotime((string) ($p['start_iso'] ?? '')) ?: time(); $end = strtotime((string) ($p['end_iso'] ?? '')) ?: time() + 86400;
    return wzriTheme('learnify') + ['rows' => $rows, 'prizes' => $prizes, 'unit' => 'correct', 'players' => (int) ($b['participants'] ?? 0),
        'period' => wzriWeekLabel($start, $end), 'ends_at' => $end, 'closed' => !empty($b['closed']),
        'footer' => 'Top 30 win prizes · paid when the week closes, Monday 00:00 (Manila)'];
}

/** Hearnify's Pulse Solo board, as its ranking page shows it (PulseService::board + pulse.js rowPrize()). */
function wzriHearnify(): array
{
    /* The dashboard loads only Hearnify's helpers (hearnify/functions.php → hfHasDatabase) and keeps its services for the
       pages that ask (dashLoadHearnifyRuntime). Checking hfHasDatabase alone skipped the services there, so "Make
       pictures now" made Pald Earn and Learnify but not Hearnify (2026-11-29). The board class itself decides. */
    if (!class_exists('PulseService')) {
        if (function_exists('dashLoadHearnifyRuntime')) dashLoadHearnifyRuntime();
        else {
            if (!defined('HEARNIFY_DASHBOARD_READ_ONLY')) define('HEARNIFY_DASHBOARD_READ_ONLY', true);
            require_once wzriRoot() . '/hearnify/bootstrap.php';
        }
    }
    if (!class_exists('PulseService') || !function_exists('hfHasDatabase') || !hfHasDatabase()) throw new RuntimeException('Hearnify is not reachable.');
    $b = PulseService::board(['id' => 0], 'weekly');
    $rewards = [];
    foreach ((array) ($b['rewards'] ?? []) as $r) $rewards[(int) $r['place']] = $r;
    $rows = []; $prizes = [];
    $byRank = [];
    foreach ((array) ($b['rows'] ?? []) as $r) $byRank[(int) $r['rank']] = $r;
    $cash = static fn(float $php): string => '₱' . (fmod($php, 1.0) == 0.0 ? number_format($php) : number_format(floor($php * 100 + 1e-6) / 100, 2));
    for ($rank = 1; $rank <= 30; $rank++) {
        $r = $byRank[$rank] ?? null;
        if ($r) $rows[$rank] = ['name' => (string) $r['name'], 'avatar' => (string) ($r['avatar'] ?? ''), 'score' => (int) $r['score'], 'score_text' => wzriCompact((int) $r['score'])];
        // pulse.js rowPrize(): the place's prize + this place's ad-funded Points (and Hearn Cash) shares.
        $reward = $rewards[$rank] ?? ($r && (int) ($r['reward_rank'] ?? 0) === $rank ? ($r['display_reward'] ?? null) : null);
        $bonus = (int) ($r['bonus'] ?? 0); $cashBonus = (float) ($r['cash_bonus_php'] ?? 0);
        $chips = [];
        $type = (string) ($reward['type'] ?? 'points');
        $amount = (float) ($reward['amount'] ?? 0); $c = (float) ($reward['cash'] ?? 0) + $cashBonus;
        if ($type === 'points') { if ($amount + $bonus > 0) $chips[] = ['icon' => 'points', 'text' => wzriNum($amount + $bonus)]; }
        else {
            if ($amount > 0) $chips[] = ['icon' => $type === 'cash' || $type === 'hc' ? 'cash' : 'points', 'text' => $type === 'cash' ? $cash($amount) : wzriNum($amount)];
            if ($bonus > 0) $chips[] = ['icon' => 'points', 'text' => wzriNum($bonus)];
        }
        if ($c > 0) $chips[] = ['icon' => 'cash', 'text' => $cash($c)];
        $prizes[$rank] = $chips;
    }
    $p = (array) ($b['period'] ?? []);
    $start = strtotime((string) ($p['start_iso'] ?? '')) ?: time(); $end = strtotime((string) ($p['end_iso'] ?? '')) ?: time() + 86400;
    return wzriTheme('hearnify') + ['rows' => $rows, 'prizes' => $prizes, 'unit' => 'score', 'players' => (int) ($b['participants'] ?? 0),
        'period' => wzriWeekLabel($start, $end), 'ends_at' => $end, 'closed' => false,
        'footer' => 'Top 30 win prizes · paid automatically when the week closes, Monday 00:00 (Manila)'];
}

/** Pald Earn's Global board, as its ranking page shows it (RankingService::view + rankings.js paidPrize()). */
function wzriPaldearn(): array
{
    if (!class_exists('\\PaldEarn\\RankingService')) require_once wzriRoot() . '/paldearn/bootstrap.php';
    $v = \PaldEarn\RankingService::view(0, 'global');
    $gold = static function (int $milli): string { $g = $milli / 1000; return rtrim(rtrim(number_format($g, 3), '0'), '.'); };
    $chipsOf = static function (?array $p) use ($gold): array {
        if (!$p) return [];
        $chips = [];
        $milli = (int) ($p['pay_gold_milli'] ?? $p['total_gold_milli'] ?? $p['gold_milli'] ?? 0);
        if ($milli > 0) $chips[] = ['icon' => 'gold', 'text' => $gold($milli)];
        if ((int) ($p['iron'] ?? 0) > 0) $chips[] = ['icon' => 'iron', 'text' => wzriNum((int) $p['iron'])];
        return $chips;
    };
    $rows = []; $prizes = []; $schedule = [];
    foreach ((array) ($v['prize_schedule'] ?? []) as $p) $schedule[(int) ($p['rank'] ?? 0)] = $p;
    foreach (array_slice((array) ($v['rows'] ?? []), 0, 30) as $i => $r) {
        $rank = (int) ($r['rank'] ?? $i + 1);
        $rows[$rank] = ['name' => (string) $r['username'], 'avatar' => (string) ($r['photo_url'] ?? ''), 'score' => (int) $r['score'], 'score_text' => wzriNum((int) $r['score'])];
        $prizes[$rank] = $chipsOf($r);
    }
    for ($rank = 1; $rank <= 30; $rank++) if (!isset($prizes[$rank])) $prizes[$rank] = $chipsOf($schedule[$rank] ?? null);
    $start = strtotime((string) ($v['period'] ?? '') . ' 00:00:00 Asia/Manila') ?: time(); $end = strtotime((string) ($v['ends_at'] ?? '')) ?: $start + 7 * 86400;
    // The view lists 50 at most; every qualified player of the week is counted.
    $players = count((array) ($v['rows'] ?? []));
    if ($players >= 50 && ($v['status'] ?? '') !== 'settled') { try { $players = count(\PaldEarn\RankingService::rows('global', (string) $v['period'], true)); } catch (Throwable $e) {} }
    return wzriTheme('paldearn') + ['rows' => $rows, 'prizes' => $prizes, 'unit' => 'pts', 'players' => $players,
        'period' => wzriWeekLabel($start, $end), 'ends_at' => $end, 'closed' => ($v['status'] ?? '') === 'settled',
        'footer' => 'Top places share the weekly prize pool · 50% Gold + 50% Iron'];
}

/* ======================================================================================================== drawing */

define('WZRI_MEDALS', [1 => ['#FFF1B8', '#F7C548', '#B87A0E'], 2 => ['#FFFFFF', '#CDD5E3', '#7D899F'], 3 => ['#FFD9B8', '#E3965C', '#9A5226']]);

/** A player's round face: their photo, or the app's initial-letter avatar. */
function wzriFace(WzriCanvas $c, array $d, ?\GdImage $photo, string $name, float $cx, float $cy, float $r, int $seed): void
{
    if ($photo) { $c->circle($cx, $cy, $r, '#0B1030'); $c->photo($photo, $cx, $cy, $r); return; }
    $pal = $d['av'][abs($seed) % count($d['av'])];
    $c->circle($cx, $cy, $r, $pal[0], 1.0, $pal[1]);
    $letter = wzriSafe(mb_strtoupper(mb_substr(ltrim($name, '@'), 0, 1))) ?: '?';
    if ($letter === '*') $letter = '?';
    $font = wzriFont($d['font'], 'black');
    // Optical centre: the baseline sits a little under the middle.
    $c->text($letter, $font, $r * 0.92, $cx, $cy + $r * 0.33, '#FFFFFF', 0.96, 'center');
}

/** How wide prize chips are at $px. */
function wzriChipsWidth(WzriCanvas $c, array $d, array $chips, float $px): float
{
    if (!$chips) return 0.0;
    $font = wzriFont($d['font'], 'xbold');
    $icon = $px * 1.15;
    $w = 0.0;
    foreach ($chips as $ch) $w += ($ch['icon'] !== '' ? $icon + $px * 0.3 : 0) + $c->width($ch['text'], $font, $px);
    return $w + $px * 0.55 * (count($chips) - 1);
}

/** Prize chips: [icon] amount · [icon] amount, aligned 'right' | 'center' | 'left' at $x on $baseline. Returns the width. */
function wzriChips(WzriCanvas $c, array $d, array $chips, float $x, float $baseline, float $px, string $align = 'right'): float
{
    if (!$chips) return 0.0;
    $font = wzriFont($d['font'], 'xbold');
    $icon = $px * 1.15;
    $gap = $px * 0.55;
    $widths = [];
    foreach ($chips as $ch) $widths[] = ($ch['icon'] !== '' ? $icon + $px * 0.3 : 0) + $c->width($ch['text'], $font, $px);
    $total = array_sum($widths) + $gap * (count($chips) - 1);
    $at = $align === 'right' ? $x - $total : ($align === 'center' ? $x - $total / 2 : $x);
    foreach ($chips as $i => $ch) {
        if ($ch['icon'] !== '' && isset($d['icons'][$ch['icon']])) {
            $c->image(WzriCanvas::file($d['icons'][$ch['icon']]), $at, $baseline - $px * 0.86 - ($icon - $px) / 2, $icon, $icon);
            $at += $icon + $px * 0.3;
        }
        $c->text($ch['text'], $font, $px, $at, $baseline, $d['ink']);
        $at += $widths[$i] - ($ch['icon'] !== '' ? $icon + $px * 0.3 : 0) + $gap;
    }
    return $total;
}

/** The crown over the champion. */
function wzriCrown(WzriCanvas $c, float $cx, float $base, float $w): void
{
    $h = $w * 0.62;
    $pts = [$cx - $w / 2, $base, $cx - $w / 2 + $w * 0.06, $base - $h * 0.74, $cx - $w * 0.22, $base - $h * 0.38, $cx, $base - $h, $cx + $w * 0.22, $base - $h * 0.38,
            $cx + $w / 2 - $w * 0.06, $base - $h * 0.74, $cx + $w / 2, $base];
    $c->poly($pts, '#B87A0E');
    $inset = $w * 0.05;
    $c->poly([$cx - $w / 2 + $inset, $base - $inset * 0.6, $cx - $w / 2 + $w * 0.09, $base - $h * 0.62, $cx - $w * 0.215, $base - $h * 0.28, $cx, $base - $h + $inset * 1.4,
              $cx + $w * 0.215, $base - $h * 0.28, $cx + $w / 2 - $w * 0.09, $base - $h * 0.62, $cx + $w / 2 - $inset, $base - $inset * 0.6], '#F7C548');
    $c->poly([$cx - $w * 0.38, $base - $h * 0.30, $cx - $w * 0.215, $base - $h * 0.46, $cx, $base - $h * 0.80, $cx - $w * 0.06, $base - $h * 0.30], '#FFF1B8', 0.55);
    $c->rect($cx - $w / 2, $base - $w * 0.02, $w, $w * 0.14, $w * 0.05, '#E2A62A', 1.0, '#B87A0E');
    // A jewel on each point.
    foreach ([[-0.44, 0.74], [0.0, 1.0], [0.44, 0.74]] as [$fx, $fy]) $c->circle($cx + $fx * $w, $base - $h * $fy - $w * 0.035, $w * 0.065, '#FFF1B8', 1.0, '#F7C548');
}

/** The ranking picture (4:3) of one app. $d: wzriLearnify() / wzriHearnify() / wzriPaldearn(). */
function wzriRenderRanking(array $d, string $file, ?array $photos = null): void
{
    $c = new WzriCanvas();
    $W = WZRI_W; $H = WZRI_H; $P = 56;
    $F = static fn(string $w): string => wzriFont($d['font'], $w);
    $photos ??= wzriPhotos(array_map(static fn($r) => (string) $r['avatar'], $d['rows']));

    // Backdrop: the app's night gradient, two soft lights, a fine dot grid.
    $c->background($d['bg1'], $d['bg2']);
    $c->glow(300, 120, 620, 380, $d['glow1'], 0.32);
    $c->glow(800, 420, 520, 330, $d['glow2'], 0.20);
    $c->glow(1450, 1180, 520, 300, $d['glow1'], 0.18);
    for ($y = 24; $y < $H; $y += 32) for ($x = 24; $x < $W; $x += 32) $c->circle($x, $y, 1.1, '#FFFFFF', 0.045);

    /* ---- header */
    // The app's own mark (a transparent picture) on a tile of the app's night colours, with room around it.
    $logo = WzriCanvas::file($d['logo']);
    $c->rect($P - 2, 38, 92, 92, 26, '#FFFFFF', 0.10);
    if ($logo) {
        $c->rect($P, 40, 88, 88, 24, $d['bg1'], 1.0, $d['bg2']);
        $c->image($logo, $P + 8, 48, 72, 72);
        $c->stroke($P, 40, 88, 88, 24, 1.5, '#FFFFFF', 0.18);
    }
    $c->text($d['kicker'], $F('xbold'), 17, $P + 112, 70, $d['accent'], 1.0, 'left', 2.6);
    $nameW = $c->text($d['name'], $F('black'), 46, $P + 110, 122, $d['ink']);
    $pillX = $P + 110 + $nameW + 18;
    $pw = $c->width($d['period'], $F('bold'), 18) + 30;
    $c->rect($pillX, 92, $pw, 36, 18, '#FFFFFF', 0.08);
    $c->stroke($pillX, 92, $pw, 36, 18, 1.2, '#FFFFFF', 0.14);
    $c->text($d['period'], $F('bold'), 18, $pillX + 15, 117, $d['mute']);

    // Right: how long is left, and how many play.
    $left = max(0, (int) $d['ends_at'] - time());
    $tz = new DateTimeZone('Asia/Manila');
    $lastDay = $left > 0 && (new DateTimeImmutable('@' . ((int) $d['ends_at'] - 1)))->setTimezone($tz)->format('Y-m-d') === (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    if (!empty($d['closed']) || $left <= 0) { $tag = 'FINAL STANDINGS'; $sub = 'This week is closed'; }
    elseif ($lastDay) { $tag = 'LAST DAY'; $sub = 'Ends tonight · 11:59 PM (Manila)'; }
    else { $dd = intdiv($left, 86400); $hh = intdiv($left % 86400, 3600); $tag = 'ENDS IN ' . ($dd > 0 ? $dd . 'D ' . $hh . 'H' : $hh . 'H ' . intdiv($left % 3600, 60) . 'M'); $sub = 'Closes Sunday 11:59 PM (Manila)'; }
    $tw = $c->width($tag, $F('black'), 18, 1.6) + 40;
    $c->rect($W - $P - $tw, 44, $tw, 40, 20, '#FFD76A', 1.0, '#F2A93B');
    $c->circle($W - $P - $tw + 20, 64, 5, '#3A2300', 0.85);
    $c->text($tag, $F('black'), 18, $W - $P - $tw + 32, 71, '#2A1800', 1.0, 'left', 1.6);
    $c->text($sub, $F('bold'), 17, $W - $P, 110, $d['mute'], 1.0, 'right');
    $c->text(wzriNum((int) $d['players']) . ' ' . ((int) $d['players'] === 1 ? 'player' : 'players') . ' this week', $F('xbold'), 17, $W - $P, 134, $d['ink'], 0.92, 'right');

    /* ---- podium: 2 · 1 · 3, each on its step; the words always end above the step's top */
    $py = 158; $ph = 470;
    $c->rect($P, $py, $W - 2 * $P, $ph, 34, '#FFFFFF', 0.065, '#FFFFFF', 0.025);
    $c->stroke($P, $py, $W - 2 * $P, $ph, 34, 1.5, '#FFFFFF', 0.13, '#FFFFFF', 0.05);
    $c->glow($W / 2, $py + 210, 330, 200, '#FFD76A', 0.10);
    // [centre x, photo radius, photo centre y, step height, step width, name px, score px, prize px]
    $slots = [2 => [$W / 2 - 360, 62, 318, 92, 262, 25, 17, 18], 1 => [$W / 2, 80, 290, 104, 300, 30, 19, 21], 3 => [$W / 2 + 360, 62, 330, 80, 262, 25, 17, 18]];
    foreach ([2, 3, 1] as $place) {
        [$cx, $rad, $cy, $stepH, $sw, $namePx, $scorePx, $cpx] = $slots[$place];
        $m = WZRI_MEDALS[$place];
        $row = $d['rows'][$place] ?? null;
        // The step it stands on: a tinted block, taller for 1st.
        $c->rect($cx - $sw / 2, $py + $ph - $stepH, $sw, $stepH, 22, $m[1], 0.22, $m[1], 0.04);
        $c->stroke($cx - $sw / 2, $py + $ph - $stepH, $sw, $stepH, 22, 1.4, $m[0], 0.38, $m[1], 0.0);
        $c->text(['', '1ST', '2ND', '3RD'][$place], $F('black'), $place === 1 ? 40 : 32, $cx, $py + $ph - 24, $m[0], 0.26, 'center', 3.0);
        if ($place === 1) wzriCrown($c, $cx, $cy - $rad - 16, 70);
        // Medal ring, a dark gap, the face.
        $c->glow($cx, $cy, $rad + 34, $rad + 34, $m[1], 0.28, 18);
        $c->circle($cx, $cy, $rad + 9, $m[0], 1.0, $m[2]);
        $c->circle($cx, $cy, $rad + 3, '#0A0D26');
        if ($row) wzriFace($c, $d, $photos[$row['avatar']] ?? null, $row['name'], $cx, $cy, $rad, crc32($row['name']) + $place);
        else { $c->circle($cx, $cy, $rad, '#FFFFFF', 0.07); $c->text('?', $F('black'), $rad * 0.9, $cx, $cy + $rad * 0.32, '#FFFFFF', 0.45, 'center'); }
        // The place number on the ring.
        $c->circle($cx, $cy + $rad + 6, 19, $m[2]);
        $c->circle($cx, $cy + $rad + 6, 16, $m[0], 1.0, $m[1]);
        $c->text((string) $place, $F('black'), 19, $cx, $cy + $rad + 13, '#2A1800', 1.0, 'center');
        // Name, score, prize.
        $ny = $cy + $rad + 64;
        [$nm, $npx] = $c->fit($row ? wzriSafe($row['name']) : 'Open spot', $F('black'), $namePx, $sw - 24, 16);
        $c->text($nm, $F('black'), $npx, $cx, $ny, $row ? $d['ink'] : $d['mute'], 1.0, 'center');
        $sy = $ny + $scorePx + 11;
        $c->text($row ? $row['score_text'] . ' ' . $d['unit'] : 'Be the first', $F('bold'), $scorePx, $cx, $sy, $d['mute'], 1.0, 'center');
        $chips = $d['prizes'][$place] ?? [];
        if ($chips) {
            $cw = wzriChipsWidth($c, $d, $chips, $cpx);
            $boxW = min($sw - 16, $cw + 32); $by = $sy + 14;
            $c->rect($cx - $boxW / 2, $by, $boxW, $cpx + 20, ($cpx + 20) / 2, '#000000', 0.30);
            $c->stroke($cx - $boxW / 2, $by, $boxW, $cpx + 20, ($cpx + 20) / 2, 1.2, $m[0], 0.38);
            wzriChips($c, $d, $chips, $cx, $by + $cpx + 5, $cpx, 'center');
        }
    }

    /* ---- places 4–30: three columns of nine */
    $ly = 646; $rowH = 48; $gap = 5; $colGap = 22;
    $colW = ($W - 2 * $P - 2 * $colGap) / 3;
    $lead = max(1, (int) ($d['rows'][1]['score'] ?? 1));
    for ($rank = 4; $rank <= 30; $rank++) {
        $i = $rank - 4; $col = intdiv($i, 9); $line = $i % 9;
        $x = $P + $col * ($colW + $colGap); $y = $ly + $line * ($rowH + $gap);
        $row = $d['rows'][$rank] ?? null;
        $top10 = $rank <= 10;
        $c->rect($x, $y, $colW, $rowH, 15, '#FFFFFF', $row ? ($top10 ? 0.085 : 0.06) : 0.035);
        if ($top10) $c->stroke($x, $y, $colW, $rowH, 15, 1.1, $d['card'], 0.22);
        $c->text((string) $rank, $F('black'), 18, $x + 38, $y + 31, $top10 ? $d['accent'] : $d['mute'], 1.0, 'right');
        $fx = $x + 66; $fy = $y + $rowH / 2;
        if ($row) wzriFace($c, $d, $photos[$row['avatar']] ?? null, $row['name'], $fx, $fy, 17, crc32($row['name']) + $rank);
        else $c->ring($fx, $fy, 17, 1.6, '#FFFFFF', 0.25);
        $chips = $d['prizes'][$rank] ?? [];
        $chipW = wzriChipsWidth($c, $d, $chips, 15);
        $nameMax = $colW - 100 - $chipW - 18;
        [$nm, $npx] = $c->fit($row ? wzriSafe($row['name']) : 'Open spot', $F('xbold'), 17, max(60, $nameMax), 12);
        $c->text($nm, $F('xbold'), $npx, $x + 94, $y + 21, $row ? $d['ink'] : $d['mute']);
        if ($row) {
            $sc = $row['score_text'] . ' ' . $d['unit'];
            $c->text($sc, $F('semi'), 13, $x + 94, $y + 38, $d['mute']);
            $bx = $x + 94 + $c->width($sc, $F('semi'), 13) + 10; $bw = max(10, min(90, $nameMax - ($bx - $x - 94) - 4));
            $c->rect($bx, $y + 32, $bw, 5, 2.5, '#FFFFFF', 0.10);
            $c->rect($bx, $y + 32, max(5, $bw * min(1, $row['score'] / $lead)), 5, 2.5, $d['bar'], 0.85);
        } else $c->text('Be the first', $F('semi'), 13, $x + 94, $y + 38, $d['mute'], 0.8);
        if ($chips) wzriChips($c, $d, $chips, $x + $colW - 14, $y + 30, 15, 'right');
    }

    /* ---- footer */
    $fy = $H - 38;
    $c->circle($P + 4, $fy - 6, 4, $d['accent']);
    $c->text($d['footer'], $F('bold'), 16, $P + 18, $fy, $d['mute']);
    require_once __DIR__ . '/hub-bot.php';   /* the hub's bot: @waizearn_bot, or @ChooseWaizEarn_Bot after the move (2026-12-19) */
    $c->text('Open Rank · @' . waizHubUsername(), $F('xbold'), 16, $W - $P, $fy, $d['accent'], 1.0, 'right');
    $c->save($file);
}

/* ======================================================================================================== Pald Raffle */

/**
 * The crystal box of Pald Earn's raffle page (raffle.js stage + raffle-box.js): "PALD RAFFLE" crown, the glass box with
 * every player's capsule (their photo in a ring), the claw on its rail above them, the base with the counts — and, on the
 * right, the reminder. $r: RaffleService::picture() (entries masked by Pald Earn's own rule).
 */
function wzriRenderRaffle(array $r, string $file, ?array $photos = null): void
{
    $d = wzriTheme('paldearn');
    $c = new WzriCanvas();
    $W = WZRI_W; $H = WZRI_H;
    $F = static fn(string $w): string => wzriFont('pald', $w);
    $entries = array_values((array) ($r['entries'] ?? []));
    $photos ??= wzriPhotos(array_map(static fn($e) => (string) ($e['photo'] ?? ''), $entries));

    $c->background('#1B1F66', '#05071A');
    $c->glow(420, 160, 520, 420, '#6366F1', 0.36);
    $c->glow(1260, 360, 520, 360, '#F2B83A', 0.16);
    $c->glow(420, 1150, 560, 180, '#6366F1', 0.22);
    // Light beams from above the machine (the page's .rx-beams).
    $c->poly([300, 0, 380, 0, 560, 980, 240, 980], '#B4BCFF', 0.05);
    $c->poly([460, 0, 520, 0, 640, 980, 400, 980], '#FFFFFF', 0.035);
    for ($i = 0; $i < 60; $i++) { $x = (int) (crc32('dust' . $i) % $W); $y = (int) (crc32('y' . $i) % $H); $c->circle($x, $y, 1.4 + ($i % 3) * 0.5, '#FFFFFF', 0.10 + ($i % 4) * 0.03); }

    /* ---- the machine */
    $mx = 96; $mw = 660; $cx = $mx + $mw / 2;
    $c->glow($cx, 1112, 360, 36, '#000000', 0.55, 16);          // floor shadow
    // crown
    $c->rect($mx + 26, 70, $mw - 52, 84, 26, '#3B3F9E', 1.0, '#191C55');
    $c->stroke($mx + 26, 70, $mw - 52, 84, 26, 2, '#F7C548', 0.65, '#B87A0E', 0.35);
    foreach (range(0, 5) as $i) { $on = $i % 2 === 0; $c->circle($mx + 64 + $i * 22, 112, 6, $on ? '#FFE08A' : '#8B8CF8', $on ? 1.0 : 0.8); $c->circle($mx + $mw - 64 - $i * 22, 112, 6, $on ? '#FFE08A' : '#8B8CF8', $on ? 1.0 : 0.8); }
    $bw = $c->width('PALD RAFFLE', $F('black'), 30, 2.0);
    $c->image(WzriCanvas::file(wzriRoot() . '/paldearn/images/icons/bluediamond.webp'), $cx - $bw / 2 - 40, 92, 34, 34);
    $c->text('PALD RAFFLE', $F('black'), 30, $cx - $bw / 2 + 4, 124, '#FFFFFF', 1.0, 'left', 2.0);
    // glass
    $gx = $mx + 26; $gy = 168; $gw = $mw - 52; $gh = 690;
    $c->rect($gx, $gy, $gw, $gh, 30, '#9DA6FF', 0.14, '#5E66D9', 0.06);
    $c->rect($gx + 10, $gy + 10, $gw - 20, $gh - 20, 24, '#070A26', 0.35, '#0B0F33', 0.15);
    // capsules: newest first, hex-packed from the floor of the box up
    $R = 36; $stepX = 2 * $R + 6; $stepY = 2 * $R * 0.87 + 4;
    $perRow = (int) floor(($gw - 40) / $stepX);
    $show = array_slice($entries, 0, $perRow * 4 - 2);
    $floor = $gy + $gh - 26 - $R;
    $tiers = [['#9695FF', '#E2E6FF'], ['#8C88FF', '#B4CFFF'], ['#9B7AFF', '#7CDEFF'], ['#B387FF', '#9AEDFF'], ['#A883FF', '#D1F4FF'], ['#B5A0FF', '#EAFCFF']];
    $i = 0;
    foreach ($show as $e) {
        $rowN = 0; $k = $i;
        while (true) { $inRow = $perRow - ($rowN % 2); if ($k < $inRow) break; $k -= $inRow; $rowN++; }
        $inRow = $perRow - ($rowN % 2);
        $x0 = $cx - ($inRow - 1) * $stepX / 2;
        $px = $x0 + $k * $stepX + (int) (crc32('jx' . $i) % 7) - 3; $py = $floor - $rowN * $stepY + (int) (crc32('jy' . $i) % 5) - 2;
        $t = $tiers[min(5, max(0, intdiv(max(1, (int) ($e['level'] ?? 1)) - 1, 5)))];
        $c->circle($px + 3, $py + 5, $R + 3, '#000000', 0.30);
        $c->circle($px, $py, $R + 3, $t[1], 1.0, $t[0]);
        wzriFace($c, $d, $photos[(string) ($e['photo'] ?? '')] ?? null, (string) ($e['name'] ?? '?'), $px, $py, $R - 2, crc32((string) ($e['name'] ?? '')) + $i);
        $c->glow($px - $R * 0.35, $py - $R * 0.45, $R * 0.45, $R * 0.28, '#FFFFFF', 0.30, 8);
        $i++;
    }
    $more = max(0, (int) ($r['players'] ?? count($entries)) - count($show));
    if ($more > 0) {
        $tw = $c->width('+' . wzriNum($more) . ' more', $F('xbold'), 18) + 28;
        $c->rect($gx + $gw - $tw - 22, $floor - 4 * $stepY - 8, $tw, 34, 17, '#000000', 0.45);
        $c->text('+' . wzriNum($more) . ' more', $F('xbold'), 18, $gx + $gw - 22 - $tw / 2, $floor - 4 * $stepY + 15, '#FFFFFF', 1.0, 'center');
    }
    if (!$show) {
        foreach ([-2, -1, 0, 1, 2] as $j) { $c->circle($cx + $j * $stepX, $floor, $R, '#FFFFFF', 0.06); $c->text('?', $F('black'), 30, $cx + $j * $stepX, $floor + 11, '#FFFFFF', 0.35, 'center'); }
        $c->text('Be the first in the box', $F('xbold'), 22, $cx, $floor - 70, '#FFFFFF', 0.8, 'center');
    }
    // rail, carriage, cable and the open claw above the capsules
    $rail = $gy + 46;
    $c->rect($gx + 22, $rail - 7, $gw - 44, 14, 7, '#AEB9E6', 1.0, '#151A3C');
    $c->circle($gx + 30, $rail, 7, '#F7C548'); $c->circle($gx + $gw - 30, $rail, 7, '#F7C548');
    $clx = $cx + 70;
    $c->rect($clx - 36, $rail - 17, 72, 30, 9, '#58629E', 1.0, '#1B2150');
    $c->circle($clx + 22, $rail - 2, 4.5, '#47E3B0');
    $hub = $rail + 210;
    $c->line($clx, $rail + 10, $clx, $hub - 20, 5, '#C9D0F5');
    $c->line($clx - 1.5, $rail + 10, $clx - 1.5, $hub - 20, 1.6, '#FFFFFF', 0.6);
    foreach ([-1, 1] as $s) {
        $ex = $clx + $s * 46; $ey = $hub + 54; $tx = $clx + $s * 30; $ty = $hub + 104;
        $c->line($clx + $s * 10, $hub + 8, $ex, $ey, 11, '#8F98D6'); $c->line($ex, $ey, $tx, $ty, 9, '#7A84C2');
        $c->line($clx + $s * 10 - $s * 2, $hub + 6, $ex - $s * 2, $ey - 2, 3, '#FFFFFF', 0.45);
    }
    $c->line($clx, $hub + 10, $clx, $hub + 96, 10, '#8F98D6'); $c->line($clx - 2, $hub + 12, $clx - 2, $hub + 90, 2.6, '#FFFFFF', 0.4);
    $c->circle($clx, $hub, 30, '#EEF1FF', 1.0, '#6A74B8');
    $c->circle($clx, $hub, 12, '#F7C548', 1.0, '#B87A0E');
    // glass glare + rim
    $c->poly([$gx + 40, $gy + 40, $gx + 110, $gy + 40, $gx + 40, $gy + 320], '#FFFFFF', 0.10);
    $c->poly([$gx + 136, $gy + 40, $gx + 166, $gy + 40, $gx + 40, $gy + 420, $gx + 40, $gy + 330], '#FFFFFF', 0.06);
    $c->stroke($gx, $gy, $gw, $gh, 30, 3, '#D6DCFF', 0.55, '#8B8CF8', 0.25);
    // base with the counts
    $by = $gy + $gh + 8; $bh = 168;
    $c->rect($mx + 10, $by, $mw - 20, $bh, 28, '#2A2F7A', 1.0, '#0E1230');
    $c->stroke($mx + 10, $by, $mw - 20, $bh, 28, 2, '#8B8CF8', 0.45, '#8B8CF8', 0.10);
    $c->rect($mx + 44, $by + 30, 300, 108, 18, '#05081C');
    $c->stroke($mx + 44, $by + 30, 300, 108, 18, 1.5, '#47E3B0', 0.35);
    $c->text('LIVE DRAW', $F('xbold'), 16, $mx + 194, $by + 70, '#47E3B0', 0.85, 'center', 2.4);
    [$dt, $dpx] = $c->fit(strtoupper((string) ($r['draw_short'] ?? '')), $F('black'), 28, 270, 16);
    $c->text($dt, $F('black'), $dpx, $mx + 194, $by + 112, '#B6FFE9', 1.0, 'center');
    foreach ([[wzriNum((int) ($r['players'] ?? 0)), 'PLAYERS'], [wzriNum((int) ($r['tickets'] ?? 0)), 'TICKETS']] as $j => [$n, $l]) {
        $tx = $mx + 420 + $j * 150;
        $c->text($n, $F('black'), 40, $tx, $by + 98, '#FFFFFF', 1.0, 'center');
        $c->text($l, $F('xbold'), 14, $tx, $by + 124, '#A9AFD9', 1.0, 'center', 2.0);
    }

    /* ---- the reminder */
    $rx = 840; $rw = $W - $rx - 70;
    $ky = 150;
    $kw = $c->width((string) ($r['kicker'] ?? 'REMINDER'), $F('black'), 20, 2.4) + 66;
    $c->rect($rx, $ky, $kw, 46, 23, '#FFD76A', 1.0, '#F2A93B');
    $c->circle($rx + 25, $ky + 23, 9, '#2A1800', 0.9); $c->line($rx + 25, $ky + 23, $rx + 25, $ky + 17, 2.4, '#FFD76A'); $c->line($rx + 25, $ky + 23, $rx + 30, $ky + 26, 2.4, '#FFD76A');
    $c->text((string) ($r['kicker'] ?? 'REMINDER'), $F('black'), 20, $rx + 44, $ky + 31, '#2A1800', 1.0, 'left', 2.4);
    $lines = $c->wrap((string) ($r['title'] ?? 'Finish your Weekly Task to Join Pald Raffle'), $F('black'), 64, $rw);
    $tpx = 64;
    if (count($lines) > 4) { $tpx = 52; $lines = $c->wrap((string) $r['title'], $F('black'), $tpx, $rw); }
    $ty = 286;
    foreach (array_slice($lines, 0, 5) as $j => $ln) $c->text($ln, $F('black'), $tpx, $rx, $ty + $j * ($tpx * 1.08), '#FFFFFF');
    $ty += min(5, count($lines)) * $tpx * 1.08 + 26;
    // prize card
    $c->rect($rx, $ty, $rw, 150, 28, '#FFFFFF', 0.08, '#FFFFFF', 0.04);
    $c->stroke($rx, $ty, $rw, 150, 28, 1.6, '#B4BCFF', 0.40, '#B4BCFF', 0.10);
    $c->glow($rx + 76, $ty + 75, 70, 60, '#8FD3FF', 0.25, 14);
    $c->image(WzriCanvas::file(wzriRoot() . '/paldearn/images/icons/bluediamond.webp'), $rx + 30, $ty + 31, 90, 90);
    $c->text('EACH WINNER GETS', $F('xbold'), 15, $rx + 140, $ty + 48, '#A9AFD9', 1.0, 'left', 2.0);
    $pw = $c->text(wzriNum((int) ($r['prize_blue'] ?? 0)) . ' Blue', $F('black'), 48, $rx + 140, $ty + 102, '#FFFFFF');
    if (($r['prize'] ?? '') !== '') $c->text('≈ ' . $r['prize'], $F('xbold'), 24, $rx + 152 + $pw, $ty + 100, '#FFD76A');
    $c->text(wzriNum((int) ($r['winners'] ?? 0)) . ' winners · picked live by the claw', $F('bold'), 17, $rx + 140, $ty + 130, '#C9CEF2');
    $ty += 192;
    // facts
    $facts = [['Live draw', (string) ($r['draw_long'] ?? '')], ['In the box', wzriNum((int) ($r['players'] ?? 0)) . ' players · ' . wzriNum((int) ($r['tickets'] ?? 0)) . ' tickets'], ['How to join', 'Finish this week’s tasks — you join free']];
    if ((int) ($r['ads_per_ticket'] ?? 0) > 0 && (int) ($r['max_bonus'] ?? 0) > 0) $facts[] = ['Bonus tickets', '+1 every ' . (int) $r['ads_per_ticket'] . ' raffle videos (up to +' . (int) $r['max_bonus'] . ')'];
    foreach ($facts as $j => [$k, $v]) {
        $fy = $ty + $j * 72;
        $c->circle($rx + 14, $fy + 18, 7, '#FFD76A');
        $c->text($k, $F('xbold'), 15, $rx + 36, $fy + 10, '#A9AFD9', 1.0, 'left', 1.2);
        [$vt, $vpx] = $c->fit($v, $F('bold'), 22, $rw - 36, 14);
        $c->text($vt, $F('bold'), $vpx, $rx + 36, $fy + 40, '#FFFFFF');
    }
    // footer
    $c->text('Open @' . (string) ($r['bot'] ?? 'paldearn_bot') . ' › Pald Raffle', $F('xbold'), 20, $rx, $H - 76, '#B4BCFF');
    $c->text('Fair draw · every phone re-checks the winners', $F('semi'), 16, $rx, $H - 48, '#8C92C4');
    $c->save($file);
}

/* ======================================================================================================== files */

/** Our pictures folder (created when missing): [absolute path, path from the site root]. */
function wzriFolder(): array
{
    $dir = wzriRoot() . '/' . WZRI_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('The folder ' . WZRI_DIR . ' could not be created.');
    if (!is_writable($dir)) throw new RuntimeException('The folder ' . WZRI_DIR . ' is not writable.');
    return [$dir, WZRI_DIR];
}

/** Keep the newest $keep files matching $glob in $dir. */
function wzriPrune(string $dir, string $glob, int $keep = WZRI_KEEP): void
{
    $files = glob($dir . '/' . $glob) ?: [];
    usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, $keep) as $f) @unlink($f);
}

/** The public address of one of our files (path from the site root). */
function wzriUrl(string $rel): string
{
    $origin = defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com';
    return rtrim($origin, '/') . '/' . ltrim($rel, '/');
}

/**
 * The Sunday pictures, in posting order: Pald Earn (Global), Learnify, Hearnify. One app failing never stops the others.
 * Returns ['ok' => bool (at least one), 'images' => [{app, file, rel, url, bytes}], 'errors' => [app => reason]].
 * $data (tests only): ready data per app instead of reading the apps.
 */
function wzriMakeRankings(array $apps = ['paldearn', 'learnify', 'hearnify'], array $data = []): array
{
    $engine = wzriEngine();
    if (!$engine['ok']) return ['ok' => false, 'images' => [], 'errors' => ['engine' => $engine['why']]];
    @set_time_limit(max(60, (int) ini_get('max_execution_time')));
    [$dir, $rel] = wzriFolder();
    $images = []; $errors = [];
    foreach ($apps as $app) {
        try {
            $d = $data[$app] ?? match ($app) { 'learnify' => wzriLearnify(), 'hearnify' => wzriHearnify(), 'paldearn' => wzriPaldearn(), default => throw new InvalidArgumentException('Unknown app.') };
            $name = 'rank-' . $app . '-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.jpg';
            wzriRenderRanking($d, $dir . '/' . $name);
            $images[] = ['app' => $app, 'file' => $dir . '/' . $name, 'rel' => $rel . '/' . $name, 'url' => wzriUrl($rel . '/' . $name), 'bytes' => (int) @filesize($dir . '/' . $name)];
            wzriPrune($dir, 'rank-' . $app . '-*.jpg');
        } catch (Throwable $e) {
            $errors[$app] = $e->getMessage();
            error_log('Ranking picture (' . $app . '): ' . $e->getMessage());
        }
    }
    return ['ok' => (bool) $images, 'images' => $images, 'errors' => $errors];
}

/** The Pald Raffle picture into $dir (Pald Earn's own uploads/bot, from where its sender uploads it). [ok, file, error]. */
function wzriMakeRaffle(array $data, string $dir): array
{
    $engine = wzriEngine();
    if (!$engine['ok']) return ['ok' => false, 'file' => '', 'error' => $engine['why']];
    try {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('The pictures folder could not be created.');
        $tmp = $dir . '/raffle-' . bin2hex(random_bytes(6)) . '.jpg';
        wzriRenderRaffle($data, $tmp);
        // Pald Earn's sender takes uploads/bot/<sha1>.jpg only.
        $final = $dir . '/' . sha1_file($tmp) . '.jpg';
        if (!@rename($tmp, $final)) { @unlink($tmp); throw new RuntimeException('The raffle picture could not be saved.'); }
        @touch($final);
        return ['ok' => true, 'file' => $final, 'error' => ''];
    } catch (Throwable $e) {
        error_log('Raffle picture: ' . $e->getMessage());
        return ['ok' => false, 'file' => '', 'error' => $e->getMessage()];
    }
}

}
