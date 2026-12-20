<?php
declare(strict_types=1);

/**
 * App card design — the ONE list of what an operator may choose.
 *
 * Before this file the four card effects were spelled out in six places (the
 * editor, the API whitelist, the hub loader, the public loader and two
 * stylesheets), so adding a fifth meant six edits, and one forgotten file
 * silently rendered "none". Every surface now asks this file:
 *
 *  - the dashboard builds its pickers from whCardOptions() / whCardLayoutOptions()
 *  - dashboard/api/waizhub.php validates every value through whCardPick()
 *  - the hub stage (app/index.php) and the public chooser (includes/waiz)
 *    normalise rows through whCardDesign() and order them with whCardSort()
 *
 * Per-app choices live in wh_apps columns. Layout choices apply to the whole
 * stage and live in wh_settings, edited by the same single writer.
 */

/** Per-app design fields: value => [label, what the member sees]. */
function whCardOptions(): array
{
    return [
        'card_effect' => ['label' => 'Card effect', 'default' => 'none', 'options' => [
            'none'    => ['None', 'A still card — the style and accent still apply.'],
            'glow'    => ['Glow', 'A soft light breathes behind the logo.'],
            'shimmer' => ['Shimmer', 'A light sweep crosses the card every few seconds.'],
            'pulse'   => ['Pulse', 'The card edge gently brightens and fades.'],
            'aurora'  => ['Aurora', 'A slow accent gradient drifts across the card.'],
            'neon'    => ['Neon', 'An electric accent outline that flickers softly.'],
            'sparkle' => ['Sparkle', 'Small stars twinkle over the card.'],
            'holo'    => ['Holographic', 'A rainbow foil sheen passes over the card.'],
            'rainbow' => ['Rainbow edge', 'The border slowly cycles through the spectrum.'],
            'orbit'   => ['Orbit', 'A spark of light travels around the card edge.'],
        ]],
        'card_style' => ['label' => 'Card design', 'default' => 'glass', 'options' => [
            'glass'    => ['Glass', 'Frosted glass tinted by the accent — the classic look.'],
            'solid'    => ['Solid', 'An opaque, high-contrast panel.'],
            'gradient' => ['Gradient', 'A rich accent gradient fills the card.'],
            'outline'  => ['Outline', 'A transparent card with a bold accent border.'],
            'neon'     => ['Neon frame', 'A dark card framed by a glowing accent line.'],
            'minimal'  => ['Minimal', 'No frame or tint — just the logo and name.'],
        ]],
        'card_size' => ['label' => 'Card size', 'default' => 'standard', 'options' => [
            'standard' => ['Standard', 'The regular card.'],
            'compact'  => ['Compact', 'A smaller card with a smaller logo.'],
            'large'    => ['Large', 'A taller card with a bigger logo.'],
            'wide'     => ['Wide', 'Spans two columns on the stage and the full row in the chooser.'],
        ]],
        'entrance_anim' => ['label' => 'Entrance animation', 'default' => 'rise', 'options' => [
            'rise'   => ['Rise', 'Fades in while growing slightly.'],
            'fade'   => ['Fade', 'A plain fade in.'],
            'zoom'   => ['Zoom', 'Pops in from smaller.'],
            'slide'  => ['Slide', 'Slides up from below.'],
            'flip'   => ['Flip', 'Turns in like a card being flipped.'],
            'bounce' => ['Bounce', 'Drops in with a small bounce.'],
            'none'   => ['None', 'Appears immediately.'],
        ]],
        'hover_effect' => ['label' => 'Hover / press', 'default' => 'lift', 'options' => [
            'lift'  => ['Lift', 'Rises a little under the pointer.'],
            'tilt'  => ['3D tilt', 'Tilts toward the pointer on devices with a mouse.'],
            'scale' => ['Grow', 'Grows slightly under the pointer.'],
            'glow'  => ['Glow', 'Lights up with the accent colour.'],
            'none'  => ['None', 'No hover reaction.'],
        ]],
        'badge_style' => ['label' => 'Badge style', 'default' => 'pill', 'options' => [
            'pill'   => ['Pill', 'A small rounded label in the corner.'],
            'ribbon' => ['Ribbon', 'A diagonal ribbon across the corner.'],
            'glow'   => ['Glowing', 'A pill with a steady accent glow.'],
            'corner' => ['Corner tab', 'A tab attached to the top edge.'],
        ]],
    ];
}

/** Stage-wide layout, stored in wh_settings. */
function whCardLayoutOptions(): array
{
    return [
        'card_layout' => ['label' => 'Stage layout', 'default' => 'auto', 'options' => [
            'auto'   => ['Automatic', 'Columns follow the number of apps; a swipe rail past six.'],
            'grid-2' => ['Two columns', 'Bigger cards, two per row.'],
            'grid-3' => ['Three columns', 'Three cards per row.'],
            'list'   => ['List', 'One wide row per app, logo on the left.'],
            'rail'   => ['Swipe rail', 'A single row members swipe sideways.'],
        ]],
        'card_gap' => ['label' => 'Spacing', 'default' => 'normal', 'options' => [
            'tight'  => ['Tight', 'Cards sit close together.'],
            'normal' => ['Normal', 'The regular gap.'],
            'roomy'  => ['Roomy', 'More breathing room between cards.'],
        ]],
        'card_radius' => ['label' => 'Corner shape', 'default' => 'soft', 'options' => [
            'sharp' => ['Sharp', 'Small corners.'],
            'soft'  => ['Soft', 'The regular rounded corners.'],
            'round' => ['Round', 'Very round corners.'],
        ]],
        'card_sort' => ['label' => 'Card order', 'default' => 'manual', 'options' => [
            'manual'   => ['Manual', 'Exactly the order set with the arrows.'],
            'featured' => ['Featured first', 'The featured app first, then the manual order.'],
            'live'     => ['Open apps first', 'Apps that can be opened first, then locked ones.'],
            'name'     => ['A to Z', 'Alphabetical by name.'],
        ]],
        'card_motion' => ['label' => 'Motion', 'default' => 'full', 'options' => [
            'full'   => ['Full', 'Entrance, float and effects all run.'],
            'subtle' => ['Subtle', 'Effects run; the idle float is switched off.'],
            'off'    => ['Off', 'No animation at all — every card is still.'],
        ]],
        'card_speed' => ['label' => 'Animation speed', 'default' => 'normal', 'options' => [
            'slow'   => ['Slow', 'Calmer, longer loops.'],
            'normal' => ['Normal', 'The regular pace.'],
            'fast'   => ['Fast', 'Livelier, shorter loops.'],
        ]],
        'chooser_layout' => ['label' => 'Main index chooser', 'default' => 'auto', 'options' => [
            'auto'    => ['Automatic', 'Two columns on wide screens, one on phones.'],
            'list'    => ['List', 'One app per row everywhere.'],
            'grid'    => ['Grid', 'Two columns whenever there is room.'],
            'compact' => ['Compact', 'Tighter rows without the region line.'],
        ]],
    ];
}

/** One field's value, or its default when the value is not an offered option. */
function whCardPick(string $field, mixed $value): string
{
    $all = whCardOptions() + whCardLayoutOptions();
    if (!isset($all[$field])) return '';
    $v = strtolower(trim((string) $value));
    return isset($all[$field]['options'][$v]) ? $v : (string) $all[$field]['default'];
}

/** The per-app design of a wh_apps row, every value validated. */
function whCardDesign(array $row): array
{
    $out = [];
    foreach (array_keys(whCardOptions()) as $field) {
        $out[$field] = whCardPick($field, $row[$field] ?? '');
    }
    return $out;
}

/**
 * Revision of the card design rules in app/assets/css/stage.css and
 * assets/waiz/css/index.css. Each stylesheet declares it as --wh-card-design on
 * :root, and the dashboard compares: a server (or a browser cache) still holding
 * an older stylesheet is the one case where a saved design shows no change at
 * all, so the editor names the file instead of looking broken.
 */
function whCardDesignRevision(): int
{
    return 2;
}

/** The class list both surfaces put on a card. */
function whCardClasses(array $design): string
{
    $d = whCardDesign($design);
    return 'effect-' . $d['card_effect'] . ' style-' . $d['card_style'] . ' size-' . $d['card_size']
        . ' enter-' . $d['entrance_anim'] . ' hover-' . $d['hover_effect'] . ' badge-' . $d['badge_style'];
}

/** The stage-wide layout, every value validated. */
function whCardLayout(): array
{
    $out = [];
    foreach (whCardLayoutOptions() as $key => $meta) {
        $raw = function_exists('whSetting') ? whSetting($key, (string) $meta['default']) : (string) $meta['default'];
        $out[$key] = whCardPick($key, $raw);
    }
    return $out;
}

/** data-* attributes carrying the layout onto a card container. */
function whCardLayoutAttrs(array $layout, bool $chooser = false): string
{
    $pairs = [
        'data-layout' => $chooser ? $layout['chooser_layout'] : $layout['card_layout'],
        'data-gap'    => $layout['card_gap'],
        'data-radius' => $layout['card_radius'],
        'data-motion' => $layout['card_motion'],
        'data-speed'  => $layout['card_speed'],
    ];
    $html = '';
    foreach ($pairs as $name => $value) {
        $html .= ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
    }
    return $html;
}

/**
 * Card order for a surface.
 *
 * Stable on purpose: every mode falls back to the manual order, so two apps that
 * rank equally never swap places between page loads.
 *
 * @param callable(array):bool   $isFeatured
 * @param callable(array):bool   $isLive
 * @param callable(array):string $name
 */
function whCardSort(array $apps, string $mode, callable $isFeatured, callable $isLive, callable $name): array
{
    $mode = whCardPick('card_sort', $mode);
    if ($mode === 'manual') return array_values($apps);
    $indexed = [];
    foreach (array_values($apps) as $i => $a) $indexed[] = [$i, $a];
    usort($indexed, static function (array $x, array $y) use ($mode, $isFeatured, $isLive, $name): int {
        [$ix, $a] = $x;
        [$iy, $b] = $y;
        $cmp = match ($mode) {
            'featured' => (int) $isFeatured($b) <=> (int) $isFeatured($a),
            'live'     => (int) $isLive($b) <=> (int) $isLive($a),
            'name'     => strcasecmp($name($a), $name($b)),
            default    => 0,
        };
        return $cmp !== 0 ? $cmp : $ix <=> $iy;
    });
    return array_map(static fn(array $p): array => $p[1], $indexed);
}
