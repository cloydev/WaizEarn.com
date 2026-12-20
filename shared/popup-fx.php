<?php
declare(strict_types=1);
/**
 * Popup Studio effects (2026-11-26): what the dashboard may save for an announcement popup, checked here so every app
 * reads only known values. The renderer is shared/popup-studio.js (+ .css); it checks every value again.
 *
 *  Popup ("fx" column of waiz_announcement / hf_popup_announcement / pe_announcement):
 *    in, out, speed        entrance / exit animation and its length in seconds
 *    effect, accent        modal effect (glow, light border, shine, float, sparkles, aurora, tilt) and its colour
 *    burst                 confetti, stars or hearts when the popup opens
 *    bg, bg2, radius       the popup's background (bg2 = gradient), corner radius
 *    backdrop              blur, dark or light behind the popup
 *    close, closePos,      the close button's style and side, and after how many seconds it can be used
 *    closeDelay
 *    delay                 seconds after the app's loading screen before the popup opens
 *  Every layer: anim (its own entrance) + delay. Buttons also: style, bg2, effect, depth (3D).
 */

if (!function_exists('waizPopupFxOptions')) {

    function waizPopupFxOptions(): array
    {
        return [
            'in' => ['none', 'fade', 'zoom', 'pop', 'up', 'down', 'left', 'right', 'flip', 'rotate', 'bounce', 'blur'],
            'out' => ['none', 'fade', 'zoom', 'down', 'up', 'left', 'right', 'flip', 'rotate', 'blur'],
            'effect' => ['none', 'glow', 'border', 'shine', 'float', 'sparkles', 'aurora', 'tilt'],
            'burst' => ['none', 'confetti', 'stars', 'hearts'],
            'backdrop' => ['blur', 'dark', 'light'],
            'close' => ['round', 'soft', 'minimal', 'label'],
            'closePos' => ['right', 'left'],
            'buttonStyle' => ['solid', 'gradient', 'glass', 'outline', 'neon', '3d'],
            'buttonEffect' => ['none', 'shine', 'pulse', 'glow', 'bounce', 'shake', 'float', 'ring'],
            'anim' => ['none', 'fade', 'up', 'down', 'left', 'right', 'zoom', 'pop', 'flip', 'blur'],
        ];
    }

    function waizPopupFxDefaults(): array
    {
        return ['in' => 'zoom', 'out' => 'fade', 'speed' => 0.45, 'effect' => 'none', 'accent' => '#7c8cff', 'burst' => 'none',
            'bg' => '#0b1322', 'bg2' => '', 'radius' => 18, 'backdrop' => 'blur', 'close' => 'round', 'closePos' => 'right',
            'closeDelay' => 0, 'delay' => 0.6];
    }

    function waizPopupFxHex(mixed $v, string $default): string
    {
        $v = trim((string) $v);
        return preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : $default;
    }

    function waizPopupFxNum(mixed $v, float $lo, float $hi, float $default, int $decimals = 2): float
    {
        if (!is_numeric($v)) return $default;
        return round(max($lo, min($hi, (float) $v)), $decimals);
    }

    /** The popup's settings, every value checked; unknown values fall back to the defaults. */
    function waizSanitizePopupFx(mixed $fx): array
    {
        if (is_string($fx)) $fx = json_decode($fx, true);
        $fx = is_array($fx) ? $fx : [];
        $o = waizPopupFxOptions();
        $d = waizPopupFxDefaults();
        $one = static fn(string $k, string $list) => in_array((string) ($fx[$k] ?? ''), $o[$list], true) ? (string) $fx[$k] : $d[$k];
        return [
            'in' => $one('in', 'in'), 'out' => $one('out', 'out'),
            'speed' => waizPopupFxNum($fx['speed'] ?? null, 0.2, 1.6, $d['speed']),
            'effect' => $one('effect', 'effect'), 'accent' => waizPopupFxHex($fx['accent'] ?? '', $d['accent']),
            'burst' => $one('burst', 'burst'),
            'bg' => waizPopupFxHex($fx['bg'] ?? '', $d['bg']), 'bg2' => waizPopupFxHex($fx['bg2'] ?? '', ''),
            'radius' => (int) waizPopupFxNum($fx['radius'] ?? null, 0, 40, $d['radius'], 0),
            'backdrop' => $one('backdrop', 'backdrop'), 'close' => $one('close', 'close'), 'closePos' => $one('closePos', 'closePos'),
            'closeDelay' => (int) waizPopupFxNum($fx['closeDelay'] ?? null, 0, 10, 0, 0),
            'delay' => waizPopupFxNum($fx['delay'] ?? null, 0, 10, $d['delay'], 1),
        ];
    }

    /** A layer's own entrance, and a button's style, effect and 3D depth — added to the checked element. */
    function waizPopupElementFx(array $el, array $clean): array
    {
        $o = waizPopupFxOptions();
        $anim = (string) ($el['anim'] ?? 'none');
        if ($anim !== 'none' && in_array($anim, $o['anim'], true)) {
            $clean['anim'] = $anim;
            $clean['delay'] = waizPopupFxNum($el['delay'] ?? 0, 0, 5, 0);
        }
        if (($clean['type'] ?? '') === 'button') {
            $style = (string) ($el['style'] ?? 'solid');
            $clean['style'] = in_array($style, $o['buttonStyle'], true) ? $style : 'solid';
            $effect = (string) ($el['effect'] ?? 'none');
            $clean['effect'] = in_array($effect, $o['buttonEffect'], true) ? $effect : 'none';
            $clean['bg2'] = waizPopupFxHex($el['bg2'] ?? '', '');
            $clean['depth'] = (int) waizPopupFxNum($el['depth'] ?? 6, 0, 14, 6, 0);
        }
        return $clean;
    }

    /** Add the "fx" column to an announcement table once (the dashboard's save path; readers cope without it). */
    function waizPopupFxEnsureColumn(PDO $db, string $table): void
    {
        static $done = [];
        if (!in_array($table, ['waiz_announcement', 'hf_popup_announcement', 'pe_announcement'], true)) return;
        $key = spl_object_id($db) . ':' . $table;
        if (isset($done[$key])) return;
        $has = $db->query("SHOW COLUMNS FROM `{$table}` LIKE 'fx'")->fetch();
        if (!$has) {
            try { $db->exec("ALTER TABLE `{$table}` ADD COLUMN fx LONGTEXT NULL"); }
            catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
        }
        $done[$key] = true;
    }
}
