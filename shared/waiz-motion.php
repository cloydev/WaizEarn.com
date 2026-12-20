<?php
declare(strict_types=1);
/**
 * Waiz Motion: the shared intro, phone frame and motion layer of the Waiz Earn apps and waizearn.com.
 *
 *   waizMotionHead($app, $base)    in <head>, after the app's own stylesheets: the stylesheet and a tiny gate that runs before
 *                                  the first paint (names the app, decides whether this launch shows the intro, spots weak phones)
 *   waizMotionIntro($app, $base)   first thing in <body>: the intro, displayed only when the gate said so
 *   waizMotionScript($base)        before </body>: waiz-motion.js (ending the intro, the arrival, pressing, numbers)
 *
 * $base is the path from the page to the site root. Only the Waiz website uses the session intro.
 * The three games have their own progress, authentication and recovery screens from first paint.
 */

/** @return array<string,array{name:string,logo:string}> */
function waizMotionApps(): array
{
    return [
        'learnify' => ['name' => 'Learnify', 'logo' => 'assets/waiz/img/brand/learnify.webp'],
        'hearnify' => ['name' => 'Hearnify', 'logo' => 'assets/waiz/img/brand/hearnify-384.webp'],
        'paldearn' => ['name' => 'Pald Earn', 'logo' => 'assets/waiz/img/brand/paldearn-384.webp'],
        'waiz' => ['name' => 'Waiz Earn', 'logo' => 'assets/waiz/img/brand/waiz-256.webp'],
    ];
}

function waizMotionUrl(string $rel, string $base): string
{
    $file = dirname(__DIR__) . '/' . $rel;
    return $base . $rel . '?v=' . (is_file($file) ? (int) filemtime($file) : 0);
}

function waizMotionHead(string $app, string $base = '../'): void
{
    if (!isset(waizMotionApps()[$app])) return;
    $key = json_encode('wm-intro:' . $app);
    echo '<link rel="stylesheet" href="' . htmlspecialchars(waizMotionUrl('shared/waiz-motion.css', $base), ENT_QUOTES) . '">' . "\n";
    // Before the first paint: the app's name for the styles, the intro on the first page of a session (never with reduced
    // motion), and "lite" on a phone that should be spared moving extras (Save-Data, 2 GB of memory or less, two cores).
    echo '<script>(function(d){d.setAttribute("data-wm-app",' . json_encode($app) . ');d.classList.add("wm-on");'
        . ($app === 'waiz' ? 'try{if(d.dataset.motion!=="reduced"&&d.dataset.effects!=="off"&&!sessionStorage.getItem(' . $key . ')&&!matchMedia("(prefers-reduced-motion: reduce)").matches)d.classList.add("wm-intro-on")}catch(e){}' : '')
        . 'var n=navigator,c=n.connection;if((c&&c.saveData)||(n.deviceMemory&&n.deviceMemory<=2)||(n.hardwareConcurrency&&n.hardwareConcurrency<=2)||matchMedia("(prefers-reduced-motion: reduce)").matches)d.classList.add("wm-lite")'
        . '})(document.documentElement)</script>' . "\n";
}

function waizMotionIntro(string $app, string $base = '../', bool $chooser = false): void
{
    if ($app !== 'waiz') return;
    $a = waizMotionApps()[$app] ?? null;
    if (!$a) return;
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
    $logo = waizMotionUrl($a['logo'], $base);
    if ($chooser) {
        // Show the brand only while the first card is missing. The other five
        // worlds can arrive in the background without holding the controls.
        echo '<div id="wmIntro" class="wm-intro wz-start" aria-hidden="true">'
            . '<div><img src="' . $h($logo) . '" alt="" width="96" height="96" decoding="async">'
            . '<strong>Waiz Earn</strong><span data-wz-label>' . $h(t('chooser.loading')) . '</span>'
            . '<span data-wz-count></span></div></div>';
        ?>
<script>
(function () {
  const root = document.documentElement, intro = document.getElementById('wmIntro');
  if (!root.classList.contains('wm-intro-on')) { intro.remove(); return; }
  let left = false;
  function end() {
    root.classList.remove('wm-intro-on');
    intro.remove();
  }
  function leave() {
    if (left) return;
    left = true;
    document.removeEventListener('load', loaded, true);
    document.removeEventListener('keydown', leave);
    document.removeEventListener('pointerdown', leave, true);
    try { sessionStorage.setItem('wm-intro:waiz', '1'); } catch (_) {}
    if (root.matches('.wm-lite,.wm-weak')) { end(); return; }
    intro.classList.add('wm-leave');
    intro.addEventListener('animationend', end, {once:true});
    setTimeout(end, 200);
  }
  function loaded(e) {
    if (e.target.tagName !== 'IMG') return;
    const layout = matchMedia('(min-width:1024px)').matches ? '.cw' : '.ct';
    if (e.target.matches('.app-card[data-pos="active"] ' + layout + ' .art img')) leave();
  }
  document.addEventListener('load', loaded, true);
  document.addEventListener('keydown', leave);
  document.addEventListener('pointerdown', leave, true);
  setTimeout(leave, 750);
})();
</script>
        <?php
        return;
    }
    $letters = '';
    foreach (preg_split('//u', $a['name'], -1, PREG_SPLIT_NO_EMPTY) as $i => $ch) $letters .= '<span style="--i:' . $i . '">' . $h($ch) . '</span>';
    $sparks = '';
    for ($i = 0; $i < 12; $i++) $sparks .= '<i style="--a:' . ($i * 30 + 8) . 'deg;--r:' . (104 + ($i * 37) % 52) . 'px;--d:' . number_format(.62 + ($i % 4) * .035, 3) . 's"></i>';
    $by = $app === 'waiz'
        ? '<span>Learnify · Hearnify · Pald Earn</span>'
        : '<img src="' . $h(waizMotionUrl('assets/waiz/img/brand/waiz-128.webp', $base)) . '" alt="" width="22" height="14"><span>Waiz Earn</span>';
    echo '<div class="wm-intro" id="wmIntro" aria-hidden="true"><div class="wm-intro-stage">'
        . '<div class="wm-intro-halo"></div><div class="wm-intro-ring"></div><div class="wm-intro-ring r2"></div>'
        . '<div class="wm-intro-mark"><img src="' . $h($logo) . '" alt="" width="132" height="132" decoding="async" fetchpriority="high">'
        . '<div class="wm-intro-shine" style="--wm-logo:url(\'' . $h($logo) . '\')"><i></i></div></div>'
        . '<div class="wm-intro-sparks">' . $sparks . '</div>'
        . '<div class="wm-intro-word">' . $letters . '</div><div class="wm-intro-bar"><i></i><b></b></div>'
        . '<div class="wm-intro-by">' . $by . '</div>'
        . '</div></div>' . "\n";
    $ready = [
        'learnify' => 'var b=document.getElementById("boot");return !b||b.classList.contains("gone")',
        'hearnify' => 'var b=document.getElementById("loadingScreen");return !b||b.classList.contains("done")',
        'paldearn' => 'return !document.getElementById("boot-v2")',
        'waiz' => 'return document.readyState==="complete"',
    ][$app];
    $fail = ['learnify' => '#boot .boot-fail', 'hearnify' => '#loadingScreen button,#loadingScreen a[href]', 'paldearn' => '.bx-fail,.bx-landing', 'waiz' => ''][$app];
    echo '<script>(function(){var d=document.documentElement,i=document.getElementById("wmIntro");if(!i||!d.classList.contains("wm-intro-on"))return;'
        . 'var t0=Date.now(),limit=4800,gone=false,ready=function(){' . $ready . '},failed=function(){var f=' . json_encode($fail) . ';return !!f&&!!document.querySelector(f)};'
        . 'function end(){d.classList.remove("wm-intro-on");if(i.parentNode)i.parentNode.removeChild(i)}'
        . 'function leave(){if(gone)return;gone=true;document.removeEventListener("keydown",leave);try{sessionStorage.setItem(' . json_encode('wm-intro:' . $app) . ',"1")}catch(e){}i.classList.add("wm-leave");'
        . 'setTimeout(function(){try{d.dispatchEvent(new Event("wm:arrive"))}catch(e){}},120);i.addEventListener("animationend",function(e){if(e.target===i)end()});setTimeout(end,900)}'
        . 'function tick(){var t=Date.now()-t0;if(failed()||t>=limit||(t>=1600&&ready()))return leave();setTimeout(tick,100)}'
        . 'i.addEventListener("pointerdown",leave);document.addEventListener("keydown",leave,{once:true});i.classList.add("wm-hold");setTimeout(tick,1600)})()</script>' . "\n";
}

function waizMotionScript(string $base = '../'): void
{
    echo '<script src="' . htmlspecialchars(waizMotionUrl('shared/waiz-motion.js', $base), ENT_QUOTES) . '" defer></script>' . "\n";
}
