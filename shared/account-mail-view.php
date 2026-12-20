<?php
declare(strict_types=1);
/**
 * The three transactional emails (owner, 2026-11-28): a receipt for every redeem / withdrawal request, the 6-digit
 * account-recovery code, and the "your account was restored" notice. Learnify, Hearnify and Pald Earn share one design
 * and each carries its own name, logo and colour.
 *
 * Built for email clients, not browsers: tables, inline styles, no web fonts, no images the message depends on (the
 * logo has a text fallback), a plain-text copy of everything, light by default with a dark scheme where the client
 * supports it. Every value is escaped here — callers pass plain text.
 */

if (!function_exists('wzrMailEsc')) {

function wzrMailEsc(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Name, colours, logo and the link that opens the app in Telegram. */
function wzrMailBrand(string $app): array
{
    $site = 'https://waizearn.com';
    $open = static function (string $slug, string $bot, string $payload) {
        try {
            require_once __DIR__ . '/app-links.php';
            if (function_exists('waizAppDeepLink')) { $u = waizAppDeepLink($slug, $bot, $payload); if ($u !== '') return $u; }
        } catch (Throwable $e) {}
        return 'https://t.me/' . $bot . '?startapp=' . $payload;
    };
    $all = [
        'learnify' => ['app' => 'learnify', 'name' => 'Learnify', 'accent' => '#1F63F0', 'accent2' => '#4FB3FF', 'deep' => '#061126',
                       'tint' => '#EEF3FF', 'line' => '#D9E4FF', 'logo' => $site . '/learnify/apple-touch-icon.png',
                       'open' => $open('learnify', 'learnifyapp_bot', 'wallet'), 'where' => 'Learnify › Settings › About'],
        'hearnify' => ['app' => 'hearnify', 'name' => 'Hearnify', 'accent' => '#7A45E6', 'accent2' => '#D99BFF', 'deep' => '#100B1C',
                       'tint' => '#F4EEFF', 'line' => '#E5D8FF', 'logo' => $site . '/hearnify/images/hearnify-logo-128.png',
                       'open' => $open('hearnify', 'hearnify_bot', 'wallet'), 'where' => 'Hearnify › Settings › About'],
        'paldearn' => ['app' => 'paldearn', 'name' => 'Pald Earn', 'accent' => '#4F52E0', 'accent2' => '#F2B83A', 'deep' => '#0A0F21',
                       'tint' => '#EFF0FF', 'line' => '#DDE0FF', 'logo' => $site . '/paldearn/images/logo-180.png',
                       'open' => $open('paldearn', 'paldearn_bot', 'home'), 'where' => 'Pald Earn › Settings › About'],
    ];
    return $all[$app] ?? $all['learnify'];
}

/** Manila time, the way the apps show it: "Nov 28, 2026 · 10:42 PM". */
function wzrMailWhen(int $ts): string
{
    try { return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y · g:i A') . ' (PHT)'; }
    catch (Throwable $e) { return gmdate('M j, Y H:i', $ts) . ' UTC'; }
}

/** The page every email sits on. $inner is trusted markup built below. */
function wzrMailShell(array $b, string $kicker, string $preheader, string $inner, string $why): string
{
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $year = gmdate('Y');
    $pad = str_repeat('&#8204;&nbsp;', 40);   // keeps the inbox preview to the preheader alone
    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark"><title>' . wzrMailEsc($b['name']) . '</title>'
        . '<style>body{margin:0;padding:0}a{text-decoration:none}@media (max-width:520px){.wz-pad{padding-left:20px!important;padding-right:20px!important}.wz-big{font-size:34px!important}.wz-tile{width:38px!important;height:50px!important;font-size:24px!important}}'
        . '@media (prefers-color-scheme:dark){body,.wz-page{background:#0B0F19!important}.wz-card{background:#121826!important;border-color:#232B3D!important}.wz-ink{color:#F2F5FB!important}.wz-mute{color:#A9B3C7!important}'
        . '.wz-soft{background:#182033!important;border-color:#26304A!important}.wz-line{border-color:#26304A!important}.wz-tile{background:#182033!important;color:#F2F5FB!important}}</style></head>'
        . '<body style="margin:0;padding:0;background:#EEF1F7;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;font-size:1px;line-height:1px;">' . wzrMailEsc($preheader) . $pad . '</div>'
        . '<table role="presentation" class="wz-page" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#EEF1F7;font-family:' . $font . ';">'
        . '<tr><td align="center" style="padding:28px 12px 36px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">'
        // above the card: the platform and what kind of email this is
        . '<tr><td style="padding:0 6px 12px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td class="wz-mute" style="font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#6B7590;">WaizEarn</td>'
        . '<td align="right" class="wz-mute" style="font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#6B7590;">' . wzrMailEsc($kicker) . '</td>'
        . '</tr></table></td></tr>'
        // the card
        . '<tr><td class="wz-card" style="background:#FFFFFF;border:1px solid #E1E6F0;border-radius:24px;overflow:hidden;">'
        . '<div style="height:5px;line-height:5px;font-size:0;background:' . $b['accent'] . ';background-image:linear-gradient(90deg,' . $b['accent'] . ',' . $b['accent2'] . ');">&nbsp;</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
        . '<tr><td class="wz-pad" style="padding:24px 32px 0;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td valign="middle" style="width:46px;"><img src="' . wzrMailEsc($b['logo']) . '" width="44" height="44" alt="' . wzrMailEsc($b['name']) . '" style="display:block;width:44px;height:44px;border-radius:13px;border:0;background:' . $b['deep'] . ';color:#FFFFFF;font-size:11px;font-weight:700;"></td>'
        . '<td valign="middle" style="padding-left:12px;"><div class="wz-ink" style="font-size:17px;font-weight:800;color:#0E1424;line-height:1.2;">' . wzrMailEsc($b['name']) . '</div>'
        . '<div class="wz-mute" style="font-size:13px;color:#6B7590;line-height:1.4;">by WaizEarn</div></td>'
        . '</tr></table></td></tr>'
        . $inner
        . '</table></td></tr>'
        // below the card: why this arrived + the safety line every email carries
        . '<tr><td class="wz-mute" style="padding:18px 10px 0;font-size:12.5px;line-height:1.6;color:#6B7590;text-align:center;">'
        . wzrMailEsc($why) . '<br>WaizEarn never asks for your codes, wallet PIN or recovery phrase.<br>&copy; ' . $year . ' WaizEarn &middot; <a href="https://waizearn.com" style="color:#6B7590;text-decoration:underline;">waizearn.com</a>'
        . '</td></tr></table></td></tr></table></body></html>';
}

function wzrMailButton(array $b, string $text, string $url): string
{
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;"><tr><td align="center" bgcolor="' . $b['accent'] . '" style="border-radius:14px;background:' . $b['accent'] . ';background-image:linear-gradient(135deg,' . $b['accent'] . ',' . $b['accent2'] . ');">'
        . '<a href="' . wzrMailEsc($url) . '" style="display:inline-block;padding:15px 30px;font-size:15px;font-weight:800;color:#FFFFFF;border-radius:14px;">' . wzrMailEsc($text) . '</a></td></tr></table>';
}

/** Label / value rows on a soft panel. $rows = [[label, value, strong?, mono?], ...] */
function wzrMailRows(array $rows): string
{
    $h = '<table role="presentation" class="wz-soft" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F6F8FC;border:1px solid #E6EAF3;border-radius:16px;">';
    $n = count($rows);
    foreach (array_values($rows) as $i => $r) {
        [$label, $value] = [$r[0], $r[1]];
        $strong = !empty($r[2]); $mono = !empty($r[3]);
        $border = $i < $n - 1 ? 'border-bottom:1px solid #E6EAF3;' : '';
        $vStyle = 'font-size:14.5px;color:#0E1424;text-align:right;' . ($strong ? 'font-weight:800;' : 'font-weight:600;')
                . ($mono ? "font-family:'SF Mono',Menlo,Consolas,monospace;letter-spacing:.02em;word-break:break-all;" : '');
        $h .= '<tr><td class="wz-line wz-mute" style="padding:12px 16px;' . $border . 'font-size:13.5px;color:#6B7590;white-space:nowrap;">' . wzrMailEsc($label) . '</td>'
            . '<td class="wz-line wz-ink" style="padding:12px 16px;' . $border . $vStyle . '">' . wzrMailEsc($value) . '</td></tr>';
    }
    return $h . '</table>';
}

/** Requested ● — In review ○ — Paid ○ : where the request is now. $done = how many steps are finished. */
function wzrMailTrack(array $b, array $steps, int $done): string
{
    $cells = '';
    foreach (array_values($steps) as $i => [$title, $sub]) {
        $on = $i < $done;
        $dot = $on ? 'background:' . $b['accent'] . ';border:2px solid ' . $b['accent'] . ';' : 'background:#FFFFFF;border:2px solid #C9D1E2;';
        $cells .= '<td valign="top" width="' . (int) floor(100 / max(1, count($steps))) . '%" style="padding:0 4px;text-align:center;">'
            . '<div style="width:12px;height:12px;border-radius:50%;margin:0 auto 8px;' . $dot . '"></div>'
            . '<div class="wz-ink" style="font-size:13px;font-weight:700;color:' . ($on ? '#0E1424' : '#5D6782') . ';">' . wzrMailEsc($title) . '</div>'
            . '<div class="wz-mute" style="font-size:12px;color:#7A849E;line-height:1.4;margin-top:2px;">' . wzrMailEsc($sub) . '</div></td>';
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-image:linear-gradient(#E1E6F0,#E1E6F0);background-repeat:no-repeat;background-size:66% 2px;background-position:50% 5px;"><tr>' . $cells . '</tr></table>';
}

/* ---------------------------------------------------------------- the code */

/** $d: code (6 digits), minutes, asked_by (Telegram name of the account asking), ts */
function wzrMailRenderCode(array $b, array $d): array
{
    $code = preg_replace('/\D/', '', (string) ($d['code'] ?? '')) ?: '000000';
    $min = max(1, (int) ($d['minutes'] ?? 10));
    $who = trim((string) ($d['asked_by'] ?? ''));
    $tiles = '';
    foreach (str_split($code) as $ch) {
        $tiles .= '<td style="padding:0 3px;"><div class="wz-tile" style="width:44px;height:56px;line-height:56px;border-radius:12px;background:' . $b['tint'] . ';border-bottom:3px solid ' . $b['accent'] . ';'
               . "font-family:'SF Mono',Menlo,Consolas,monospace;font-size:28px;font-weight:800;color:#0E1424;text-align:center;\">" . wzrMailEsc($ch) . '</div></td>';
    }
    $inner = '<tr><td class="wz-pad" style="padding:26px 32px 8px;">'
        . '<div class="wz-ink" style="font-size:24px;font-weight:800;color:#0E1424;line-height:1.25;">Your recovery code</div>'
        . '<div class="wz-mute" style="font-size:15px;color:#4D5873;line-height:1.6;margin-top:8px;">Enter this code in ' . wzrMailEsc($b['name']) . ' to bring back your old account. It works for ' . $min . ' minutes.</div>'
        . '</td></tr>'
        . '<tr><td align="center" class="wz-pad" style="padding:18px 32px 6px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . $tiles . '</tr></table></td></tr>'
        . '<tr><td align="center" class="wz-mute" style="padding:4px 32px 18px;font-size:13px;color:#6B7590;">Code: <span style="font-family:\'SF Mono\',Menlo,Consolas,monospace;font-weight:700;color:#0E1424;letter-spacing:.12em;">' . wzrMailEsc($code) . '</span></td></tr>'
        . '<tr><td class="wz-pad" style="padding:0 32px 8px;">' . wzrMailRows(array_values(array_filter([
              $who !== '' ? ['Requested from', $who] : null,
              ['Requested', wzrMailWhen((int) ($d['ts'] ?? time()))],
              ['Expires', 'in ' . $min . ' minutes'],
          ]))) . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:14px 32px 28px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td style="padding:14px 16px;border-radius:14px;background:#FFF7E8;border:1px solid #F5DFB0;font-size:13.5px;line-height:1.55;color:#6A4A0C;">'
        . '<b>Keep this code to yourself.</b> Only type it inside ' . wzrMailEsc($b['name']) . ' in Telegram. Nobody from WaizEarn will ever ask for it. Didn&rsquo;t ask for a code? Ignore this email &mdash; your account stays as it is.'
        . '</td></tr></table></td></tr>';
    $html = wzrMailShell($b, 'Account recovery', $code . ' is your ' . $b['name'] . ' recovery code', $inner,
        'You received this because someone asked to recover a ' . $b['name'] . ' account with this email address.');
    $text = "Your {$b['name']} recovery code: {$code}\n\n"
        . "Enter it in {$b['name']} to bring back your old account. It works for {$min} minutes.\n"
        . ($who !== '' ? "Requested from: {$who}\n" : '')
        . 'Requested: ' . wzrMailWhen((int) ($d['ts'] ?? time())) . "\n\n"
        . "Keep this code to yourself. Nobody from WaizEarn will ever ask for it.\n"
        . "Didn't ask for a code? Ignore this email - your account stays as it is.\n\n- WaizEarn";
    return ['subject' => $code . ' is your ' . $b['name'] . ' recovery code', 'html' => $html, 'text' => $text];
}

/* ------------------------------------------------------------- the receipt */

/**
 * $d: ref, kind (redeem|withdraw), title?, receive (what arrives, label), spent? (e.g. "50,000 points"),
 *     gross?, fee?, method, to (masked), holder?, ts, eta?, auto? (bool: sent automatically)
 */
function wzrMailRenderReceipt(array $b, array $d): array
{
    $ref = (string) ($d['ref'] ?? '');
    $receive = (string) ($d['receive'] ?? '');
    $what = (string) ($d['kind'] ?? 'withdraw') === 'redeem' ? 'redeem' : 'withdrawal';
    $title = trim((string) ($d['title'] ?? '')) ?: ('We got your ' . $what . ' request');
    $method = trim((string) ($d['method'] ?? ''));
    $to = trim((string) ($d['to'] ?? ''));
    $holder = trim((string) ($d['holder'] ?? ''));
    $auto = !empty($d['auto']);
    $eta = trim((string) ($d['eta'] ?? '')) ?: ($auto ? 'Sent automatically, usually within minutes' : 'Usually 3–5 business days');
    $ts = (int) ($d['ts'] ?? time());
    $rows = [['Reference', $ref, true, true], ['Requested', wzrMailWhen($ts)]];
    if ($method !== '') $rows[] = ['Method', $method];
    if ($to !== '') $rows[] = ['Send to', $to . ($holder !== '' ? ' · ' . $holder : '')];
    if (($d['spent'] ?? '') !== '') $rows[] = ['From your balance', (string) $d['spent']];
    if (($d['gross'] ?? '') !== '' && ($d['gross'] ?? '') !== $receive) $rows[] = ['Amount', (string) $d['gross']];
    if (($d['fee'] ?? '') !== '') $rows[] = ['Fee', (string) $d['fee']];
    $rows[] = ['You receive', $receive, true];
    $inner = '<tr><td class="wz-pad" style="padding:26px 32px 4px;">'
        . '<div class="wz-mute" style="font-size:13px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:' . $b['accent'] . ';">' . ($auto ? 'Sending now' : 'In review') . '</div>'
        . '<div class="wz-ink" style="font-size:22px;font-weight:800;color:#0E1424;line-height:1.3;margin-top:6px;">' . wzrMailEsc($title) . '</div>'
        . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:14px 32px 6px;"><div class="wz-mute" style="font-size:13px;color:#6B7590;">You receive</div>'
        . '<div class="wz-ink wz-big" style="font-size:40px;font-weight:800;letter-spacing:-.02em;color:#0E1424;line-height:1.15;">' . wzrMailEsc($receive) . '</div>'
        . ($method !== '' ? '<div class="wz-mute" style="font-size:14px;color:#4D5873;margin-top:4px;">to ' . wzrMailEsc($method . ($to !== '' ? ' ' . $to : '')) . '</div>' : '')
        . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:20px 32px 6px;">' . wzrMailTrack($b, [
              ['Requested', (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j')],
              [$auto ? 'Sending' : 'In review', $auto ? 'On TON' : 'By hand'],
              ['Paid', $eta],
          ], 1) . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:18px 32px 8px;">' . wzrMailRows($rows) . '</td></tr>'
        . '<tr><td class="wz-pad wz-mute" style="padding:10px 32px 18px;font-size:13.5px;line-height:1.6;color:#4D5873;">Keep this receipt. If something looks wrong, contact support in ' . wzrMailEsc($b['name']) . ' and give the reference <b style="font-family:\'SF Mono\',Menlo,Consolas,monospace;word-break:break-all;">' . wzrMailEsc($ref) . '</b>. You never pay anything to receive a withdrawal.</td></tr>'
        . '<tr><td class="wz-pad" style="padding:0 32px 30px;">' . wzrMailButton($b, 'Open ' . $b['name'], $b['open']) . '</td></tr>';
    // A short reference (W-123, HF-…) helps in the inbox list; a long id (Pald Earn's) stays in the body only.
    $subject = $b['name'] . ' receipt' . (strlen($ref) <= 14 ? ' ' . $ref : '') . ' · ' . $receive . ($method !== '' ? ' to ' . $method : '');
    $html = wzrMailShell($b, 'Receipt', 'Your ' . $what . ' of ' . $receive . ' is ' . ($auto ? 'being sent' : 'in review') . ' · ' . $ref, $inner,
        'You received this because a ' . $what . ' was requested from your ' . $b['name'] . ' account. Keep this email: it can also bring back your account in ' . $b['where'] . '.');
    $lines = [];
    foreach ($rows as $r) $lines[] = str_pad($r[0] . ':', 20) . $r[1];
    $text = $title . "\n\n" . implode("\n", $lines) . "\n\nStatus: " . ($auto ? 'being sent' : 'in review') . " - {$eta}.\n"
        . "If something looks wrong, contact support in {$b['name']} with the reference {$ref}.\nYou never pay anything to receive a withdrawal.\n\n"
        . "Open {$b['name']}: {$b['open']}\n\n- WaizEarn";
    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/* ------------------------------------------------------- account restored */

/** $d: old_name, old_since (label), new_name (Telegram), moved (list of labels), ts */
function wzrMailRenderRecovered(array $b, array $d): array
{
    $old = trim((string) ($d['old_name'] ?? '')) ?: 'Your old account';
    $new = trim((string) ($d['new_name'] ?? '')) ?: 'your new Telegram account';
    $moved = array_values(array_filter(array_map('strval', (array) ($d['moved'] ?? []))));
    $ts = (int) ($d['ts'] ?? time());
    $card = static fn(string $label, string $name, string $sub, string $bg) =>
        '<td valign="top" width="44%" style="padding:14px;border-radius:16px;background:' . $bg . ';border:1px solid #E1E6F0;" class="wz-soft">'
        . '<div class="wz-mute" style="font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#6B7590;">' . wzrMailEsc($label) . '</div>'
        . '<div class="wz-ink" style="font-size:15px;font-weight:800;color:#0E1424;margin-top:6px;word-break:break-word;">' . wzrMailEsc($name) . '</div>'
        . '<div class="wz-mute" style="font-size:12.5px;color:#6B7590;margin-top:2px;">' . wzrMailEsc($sub) . '</div></td>';
    $bridge = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . $card('Old account', $old, (string) ($d['old_since'] ?? ''), '#F6F8FC')
        . '<td width="12%" align="center" valign="middle" style="font-size:22px;font-weight:800;color:' . $b['accent'] . ';">&rarr;</td>'
        . $card('Now opens on', $new, 'Telegram', $b['tint'])
        . '</tr></table>';
    $rows = [['Restored', wzrMailWhen($ts)]];
    if ($moved) $rows[] = ['Added', implode(' · ', $moved)];
    $inner = '<tr><td class="wz-pad" style="padding:26px 32px 4px;">'
        . '<div style="width:44px;height:44px;line-height:44px;border-radius:50%;text-align:center;font-size:22px;font-weight:800;color:#FFFFFF;background:' . $b['accent'] . ';background-image:linear-gradient(135deg,' . $b['accent'] . ',' . $b['accent2'] . ');">&#10003;</div>'
        . '<div class="wz-ink" style="font-size:24px;font-weight:800;color:#0E1424;line-height:1.25;margin-top:14px;">Your account is back</div>'
        . '<div class="wz-mute" style="font-size:15px;color:#4D5873;line-height:1.6;margin-top:8px;">Your old ' . wzrMailEsc($b['name']) . ' account &mdash; its points, cash and history &mdash; now opens on your new Telegram account.</div>'
        . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:18px 32px 6px;">' . $bridge . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:14px 32px 8px;">' . wzrMailRows($rows) . '</td></tr>'
        . '<tr><td class="wz-pad" style="padding:14px 32px 18px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td style="padding:14px 16px;border-radius:14px;background:#FFF1F1;border:1px solid #F7C9C9;font-size:13.5px;line-height:1.55;color:#7A1F1F;">'
        . '<b>Not you?</b> Contact support in ' . wzrMailEsc($b['name']) . ' right away and show them this email. Nobody can restore an account without the code we sent to this address.'
        . '</td></tr></table></td></tr>'
        . '<tr><td class="wz-pad" style="padding:0 32px 30px;">' . wzrMailButton($b, 'Open ' . $b['name'], $b['open']) . '</td></tr>';
    $html = wzrMailShell($b, 'Account restored', 'Your old ' . $b['name'] . ' account now opens on ' . $new, $inner,
        'You received this because this email address was used to restore a ' . $b['name'] . ' account.');
    $text = "Your account is back\n\nYour old {$b['name']} account ({$old}) now opens on {$new}.\nRestored: " . wzrMailWhen($ts) . "\n"
        . ($moved ? 'Added from the new account: ' . implode(', ', $moved) . "\n" : '')
        . "\nNot you? Contact support in {$b['name']} right away.\n\n- WaizEarn";
    return ['subject' => 'Your ' . $b['name'] . ' account is restored', 'html' => $html, 'text' => $text];
}

/** kind: code | receipt | recovered */
function wzrMailRender(string $app, string $kind, array $data): array
{
    $b = wzrMailBrand($app);
    if ($kind === 'code') return wzrMailRenderCode($b, $data);
    if ($kind === 'recovered') return wzrMailRenderRecovered($b, $data);
    return wzrMailRenderReceipt($b, $data);
}

}
