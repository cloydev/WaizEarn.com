<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\Config;

/**
 * The public programme pages (rebuilt 2026-11-19): /promoters/ (how it works + the public clip gallery so anyone can
 * watch approved clips and copy what works), /promoters/privacy/ and /promoters/terms/. Every figure comes from the
 * programme settings, so the page never promises more than the app pays.
 */
final class Site
{
    public static function home(): void
    {
        $c = self::cfg();
        $clips = [];
        try { $clips = Clips::gallery(24); } catch (Throwable $e) { error_log('Promoters public gallery: ' . $e->getMessage()); }
        $tiers = '';
        foreach ((array) $c['agent_tiers'] as [$min, $rate]) $tiers .= ' · $' . self::n((float) $rate) . ' at ' . self::k((int) $min) . '+ followers';
        $open = 'https://t.me/' . Config::botUsername() . '?startapp=home';
        self::head('Waiz Promoters — earn with TikTok clips and invites', 'Post TikTok clips about Waiz Earn ($1 per ' . number_format((int) $c['views_per_usd']) . ' views) and earn as an agent from the ads your friends watch.', 'home');
        ?>
<header class="ws-hero">
  <div class="ws-wrap">
    <p class="ws-kicker">Waiz Earn Promoters</p>
    <h1>Agent + TikTok promoter <span>= $$$</span></h1>
    <p class="ws-lede">Two ways to earn, both paid every 15 days. Earn up to <b>$<?= self::n((float) $c['earn_up_to_usd']) ?></b> — even while you sleep.</p>
    <div class="ws-eq" aria-label="TikTok views plus invited friends equals income">
      <span class="ws-pill"><i aria-hidden="true">🎬</i>TikTok views</span><b aria-hidden="true">+</b><span class="ws-pill"><i aria-hidden="true">👥</i>Invited friends</span><b aria-hidden="true">=</b><span class="ws-pill ws-money"><i aria-hidden="true">💸</i>Income</span>
    </div>
    <a class="ws-cta" href="<?= self::e($open) ?>" rel="noopener">Open Promoters in Telegram</a>
  </div>
</header>
<main class="ws-wrap">
  <section class="ws-two" aria-label="Two ways to earn">
    <article class="ws-card">
      <h2><i aria-hidden="true">🎬</i> TikTok promoter</h2>
      <p class="ws-big">$1 <small>per <?= number_format((int) $c['views_per_usd']) ?> views</small></p>
      <ul>
        <li>Verify your TikTok with a code in your bio.</li>
        <li>Post a clip about Waiz Earn and send its link.</li>
        <li>We check the views on TikTok and pay — from <?= number_format((int) $c['clip_min_views']) ?> views, up to $<?= self::n((float) $c['clip_max_usd']) ?> a clip.</li>
        <?php if ($c['bio_required']): ?><li>Keep <b><?= self::e(self::bio((string) $c['bio_text'])) ?></b> in your bio.</li><?php endif ?>
      </ul>
    </article>
    <article class="ws-card">
      <h2><i aria-hidden="true">👥</i> Waiz agent</h2>
      <p class="ws-big">$<?= self::n((float) $c['agent_rate_usd']) ?> <small>per 1,000 ads your friends watch</small></p>
      <ul>
        <li>Share your link. A friend who opens any Waiz app counts once.</li>
        <li>After <?= (int) $c['agent_min_invites'] ?> counted friends, apply to be an agent.</li>
        <li>Your balance grows by itself as they watch ads<?= self::e($tiers) ?>.</li>
        <li>No TikTok? You can still be an agent.</li>
      </ul>
    </article>
  </section>

  <section class="ws-steps" id="rules" aria-labelledby="rulesH">
    <h2 id="rulesH">The rules, in short</h2>
    <ol>
      <li><b>Real people only.</b> Inviting yourself — another account or the same phone — does not count. Family and friends on your home internet count.</li>
      <li><b>Your own TikTok.</b> Clips must come from the account you verified, be public and newer than <?= (int) $c['clip_max_age_days'] ?> days.</li>
      <li><b>Show the real app.</b> No fake or edited earnings.</li>
      <li><b>Money waits a little.</b> Clip money is on hold <?= (int) $c['clip_hold_days'] ?> days and agent money <?= (int) $c['ads_hold_days'] ?> days, then it becomes available.</li>
      <li><b>Paid every 15 days.</b> Available balances of $<?= self::n((float) $c['min_payout_usd']) ?> or more are paid on the 16th and the 1st, within <?= (int) $c['business_days'] ?> business days, by <?= self::e(self::methods((array) $c['methods'])) ?>. Less rolls over.</li>
    </ol>
  </section>

  <section class="ws-gallery" id="clips" aria-labelledby="clipsH">
    <h2 id="clipsH">Clips that worked</h2>
    <p class="ws-sub">Approved clips from Waiz promoters. Watch them, then make your own.</p>
    <?php if (!$clips): ?>
      <p class="ws-empty">The first approved clips will appear here.</p>
    <?php else: ?>
    <div class="ws-grid">
      <?php foreach ($clips as $clip): $vid = preg_replace('/\D/', '', (string) $clip['video_id']); if ($vid === '') continue; ?>
      <figure class="ws-clip" data-vid="<?= self::e($vid) ?>">
        <div class="ws-frame">
          <?php if (self::https((string) $clip['thumb'])): ?><img src="<?= self::e((string) $clip['thumb']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif ?>
          <button type="button" class="ws-play" aria-label="Play the clip by @<?= self::e((string) $clip['author']) ?>">▶</button>
        </div>
        <figcaption><b>@<?= self::e((string) $clip['author']) ?></b><?php if ($clip['featured']): ?> <span class="ws-tag">Featured</span><?php endif ?>
          <span><?= number_format((int) $clip['views']) ?> views</span>
          <?php if ((string) $clip['caption'] !== ''): ?><small><?= self::e(mb_strimwidth((string) $clip['caption'], 0, 90, '…')) ?></small><?php endif ?>
          <a href="<?= self::e('https://www.tiktok.com/@' . rawurlencode((string) $clip['author']) . '/video/' . $vid) ?>" target="_blank" rel="noopener noreferrer">Open on TikTok ↗</a></figcaption>
      </figure>
      <?php endforeach ?>
    </div>
    <?php endif ?>
  </section>

  <section class="ws-end">
    <h2>Start in Telegram</h2>
    <p>Everything — verification, clips, invites, your balance and payouts — is in the Promoters app.</p>
    <a class="ws-cta" href="<?= self::e($open) ?>" rel="noopener">Open Promoters</a>
  </section>
</main>
<?php
        self::foot(true);
    }

    public static function legal(string $which): void
    {
        $c = self::cfg();
        $bot = '@' . Config::botUsername();
        $privacy = $which === 'privacy';
        self::head(($privacy ? 'Privacy' : 'Terms') . ' · Waiz Promoters', $privacy ? 'What Waiz Promoters collects and why.' : 'The rules of the Waiz Promoters programme.', $which);
        $sections = $privacy ? [
            ['What we collect', [
                'Your Telegram account: ID, name, username, language and profile photo — Telegram gives them to the app when you open it.',
                'Your TikTok account, once you verify it: username, nickname, public bio, follower count and the public clips you send us (links, captions, views and covers TikTok shows publicly).',
                'For fair invites: a random device key the app stores in your Telegram app and a shortened network address. They let us tell real friends from self-invites; they never identify you outside this programme.',
                'Your payout method: PayPal email, GCash or Maya number, or TON address. It is encrypted, masked on screen, and read only by the team when paying you.',
                'Your activity: invites, the confirmed ads your invited friends watch in Waiz apps (counts only), clips, balances and payouts.']],
            ['Why', [
                'To verify your TikTok, review clips, count invites, pay agents and missions, send payouts and stop fraud.',
                'To send you programme messages in ' . $bot . ' (you can turn them off in the app).']],
            ['Who sees it', [
                'The Waiz Earn team. Approved clips you allow are shown publicly (on this site and in the app) with your TikTok username.',
                'Payment providers receive only what a payout needs. We do not sell your data.']],
            ['How long', [
                'While you take part, and afterwards as long as payout and accounting records must be kept. Device and network checks are kept only as long as they are needed to judge invites.']],
            ['Your choices', [
                'Ask for a copy or deletion of your data in ' . $bot . ' (Support). We will explain anything we must keep for payments or the law.']],
        ] : [
            ['Taking part', [
                'Promoters is free. You need a Telegram account; TikTok is needed only for clips. One person, one account.',
                'Earnings are rewards for promotion, paid at the rates shown in the app at the time the money is earned.']],
            ['TikTok clips', [
                'Verify the TikTok account you own with the code shown in the app. Clips must be public, yours, about Waiz Earn and newer than ' . (int) $c['clip_max_age_days'] . ' days' . ($c['bio_required'] ? ', with ' . self::bio((string) $c['bio_text']) . ' in your bio' : '') . '.',
                'A person checks the views on TikTok: $1 per ' . number_format((int) $c['views_per_usd']) . ' views, from ' . number_format((int) $c['clip_min_views']) . ' views, at most $' . self::n((float) $c['clip_max_usd']) . ' per clip. A later recount pays only the increase.',
                'Bought views, fake or edited earnings and other people\'s videos are declined.']],
            ['Invites and agents', [
                'A friend counts once, for the first link they opened, when they are new to Waiz' . ((int) $c['late_join_days'] > 0 ? ' (or joined in the last ' . (int) $c['late_join_days'] . ' days)' : '')
                    . ' and watch ' . (int) $c['qualify_min_ads'] . ' confirmed ads. Invites from your own accounts or phone do not count; family and friends on your home internet do.',
                'Agents earn $' . self::n((float) $c['agent_rate_usd']) . ' per 1,000 confirmed ads their counted friends watch (higher with more verified TikTok followers). The team may pause an agent who breaks these rules.']],
            ['Holds and payouts', [
                'New money waits on hold (' . (int) $c['clip_hold_days'] . ' days for clips, ' . (int) $c['ads_hold_days'] . ' for agent earnings, ' . (int) $c['missions_hold_days'] . ' for missions) so fraud can be found before it is paid. Money found to be fraudulent while on hold is removed.',
                'Available balances of $' . self::n((float) $c['min_payout_usd']) . ' or more are paid automatically on the 16th (for the 1st–15th) and the 1st (for the 16th–end), arriving within ' . (int) $c['business_days'] . ' business days. Less carries over.',
                'Check your payout details: a payout sent to the details you saved counts as paid.']],
            ['Changes', [
                'Rates and rules may change for new earnings; money you already earned keeps its amount. Changes are shown in the app.']],
            ['Contact', ['Questions or appeals: ' . $bot . ' (Support).']],
        ];
        ?>
<main class="ws-wrap ws-legal">
  <p class="ws-kicker"><a href="../">Waiz Earn Promoters</a></p>
  <h1><?= $privacy ? 'Privacy' : 'Terms' ?></h1>
  <?php foreach ($sections as [$h, $ps]): ?>
    <h2><?= self::e($h) ?></h2>
    <?php foreach ($ps as $p): ?><p><?= self::e($p) ?></p><?php endforeach ?>
  <?php endforeach ?>
</main>
<?php
        self::foot(false);
    }

    // ------------------------------------------------------------------ frame
    private static function head(string $title, string $description, string $page): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; frame-src https://www.tiktok.com; style-src 'self'; script-src 'self'; base-uri 'none'; form-action 'none'; object-src 'none'; frame-ancestors 'self'");
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Content-Type-Options: nosniff');
        $base = $page === 'home' ? '' : '../';
        $css = 'ui/site.css?v=' . (int) @filemtime(dirname(__DIR__) . '/ui/site.css');
        ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#07090F">
<title><?= self::e($title) ?></title>
<meta name="description" content="<?= self::e($description) ?>">
<meta property="og:title" content="<?= self::e($title) ?>">
<meta property="og:description" content="<?= self::e($description) ?>">
<meta property="og:image" content="<?= self::e(Config::promotersUrl('promoters_logo_256.png')) ?>">
<link rel="icon" href="<?= $base ?>promoters_logo_96.png" type="image/png">
<link rel="stylesheet" href="<?= self::e($base . $css) ?>">
</head>
<body>
<nav class="ws-top"><div class="ws-wrap"><a class="ws-brand" href="<?= $base === '' ? './' : '../' ?>"><img src="<?= $base ?>promoters_logo_96.png" alt="" width="28" height="28">Waiz Promoters</a>
  <a class="ws-top-cta" href="<?= self::e('https://t.me/' . Config::botUsername() . '?startapp=home') ?>" rel="noopener">Open app</a></div></nav>
<?php
    }

    private static function foot(bool $script): void
    {
        $base = $script ? '' : '../';
        ?>
<footer class="ws-foot"><div class="ws-wrap"><span>© <?= date('Y') ?> Waiz Earn</span><a href="<?= $base ?>privacy/">Privacy</a><a href="<?= $base ?>terms/">Terms</a><a href="<?php require_once WAIZ_ROOT . '/shared/hub-bot.php'; echo htmlspecialchars(waizHubLink(), ENT_QUOTES); ?>" rel="noopener">Waiz Earn apps</a></div></footer>
<?php if ($script): ?><script src="ui/site.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/ui/site.js') ?>" defer></script><?php endif ?>
</body>
</html>
<?php
    }

    // ------------------------------------------------------------------ helpers
    private static function cfg(): array { try { return Cfg::all(); } catch (Throwable $e) { return Cfg::DEFAULTS; } }
    private static function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function n(float $v): string { return number_format($v, fmod($v, 1.0) === 0.0 ? 0 : 2); }
    private static function k(int $n): string { return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K' : (string) $n; }
    private static function https(string $u): bool { return (bool) preg_match('#^https://[^\s"\'<>]+$#i', $u); }
    private static function bio(string $t): string { return strcasecmp($t, 'apps.waizearn.com') === 0 ? 'Apps.WaizEarn.com' : $t; }
    private static function methods(array $m): string
    {
        $l = array_values(array_filter(array_map(static fn($k) => Payouts::METHODS[$k]['label'] ?? null, $m)));
        return count($l) > 1 ? implode(', ', array_slice($l, 0, -1)) . ' or ' . end($l) : (string) ($l[0] ?? 'PayPal');
    }
}
