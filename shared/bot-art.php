<?php
declare(strict_types=1);

/**
 * BOT PICTURES (owner, 2026-11-30): "all our bot auto update both users and group/channel has a image creation … everything
 * that bot send add a specific image creation, like our system create image and send by the bot." Later the same day:
 * "our bot sending remove the text, only the title image creation and a multiple buttons. in the image it show all the
 * description there so no need to put text description. and then search all paldearn, learnify, hearnify title and add place
 * their original logo."
 *
 * Every TEXT message a bot sends goes out as ONE picture drawn here — no caption under it — with the same buttons:
 * automatic updates (groups, channels, subscribers), receipts, command and auto-reply answers, welcome and moderation
 * notices, broadcasts. A message that already carries a picture, video or album is left as it is.
 *
 * The picture (1080 wide, as tall as the words need, PHP GD — the engine of the ranking pictures, shared/rank-images.php):
 * the bot's own logo and colours, a chip that says what it is (RECEIPT, RANKING, RAFFLE, UPDATE …), the greeting, the
 * headline, the amount in a panel when the message carries one, then EVERY line of the message (bullets kept), the bot's
 * @name and the date (Manila). Wherever the words name Learnify, Hearnify or Pald Earn, that app's own logo is drawn
 * beside the name.
 *
 * Where it runs (sendMessage / editMessageText only; every other method is untouched):
 *   learnify/bot_functions.php          waizBotApiFor() / waizBotApi()  — every shared bot: Learnify, Hearnify,
 *                                        @waizearn_bot, SlumberLoot, Tracearn's slug, Promoters' uploads
 *   paldearn/services/BotService.php     deliver() / edits               — @paldearn_bot queue
 *   dashboard/services/BotManagementService.php  paldBotApi()            — Pald Earn announcements from the dashboard
 *   tracearn/services/BotService.php     api()                           — @tracearn_bot receipts
 *   promoters/providers/Telegram/TelegramClient.php  call()              — @waizearnpromoters_bot notices
 *   shared/waizearn-help-center.php      waizHelpApi()                   — @waizearn_bot guides
 *
 * Rules
 *   - Links in the words become buttons under the picture (a picture cannot be tapped): an <a> link keeps its own label, a
 *     bare address shows as "🔗 t.me/…"; links a button already opens are not added twice. Up to 4 link buttons.
 *   - Phone, account and wallet numbers: a group or channel picture shows only their last 4 digits; a private chat (the
 *     person's own receipt) shows them whole, as the text did.
 *   - Editing a picture message: editMessageText is refused by Telegram ("there is no text in the message to edit") — the
 *     caller then gets editMessageMedia with a fresh picture for the new words (editMessageCaption only if no picture can be
 *     drawn).
 *   - The words a bot sends right after its OWN picture, video or album (an album's buttons, a caption too long for its
 *     photo) stay text: that media is the post's picture.
 *   - Never blocks a message: no GD, a drawing error or a refused photo → the text goes exactly as before.
 *   - Same words → same picture (drawn once); the file_id Telegram gives it is kept per bot, so the next send is no upload.
 *   - At most 40 new pictures or 25 seconds of drawing per request (one queue run), then text for the rest of that run.
 *   - Pictures are private files (uploads/bot-art/, closed to the web), deleted after 3 days.
 *   - Off switch: define('WAIZ_BOT_ART_OFF', true), or create the file protected/bot-art.off.
 */

require_once __DIR__ . '/rank-images.php';

const WAIZ_BOT_ART_VERSION = 'card-v2';
const WAIZ_BOT_ART_DIR = 'uploads/bot-art';
const WAIZ_BOT_ART_PUB = 'uploads/bot-art-pub';
const WAIZ_BOT_ART_W = 1080;
const WAIZ_BOT_ART_MIN_H = 640;
const WAIZ_BOT_ART_MAX_H = 2600;
const WAIZ_BOT_ART_MAX_DRAWN = 40;
const WAIZ_BOT_ART_MAX_SECONDS = 25.0;
const WAIZ_BOT_ART_KEEP_DAYS = 3;
const WAIZ_BOT_ART_PUB_KEEP_DAYS = 7;
const WAIZ_BOT_ART_MAX_LINKS = 4;

/* ============================================================================================================ switches */

/** Can this request draw pictures? (GD + FreeType + JPEG + the fonts, and the switch is not off.) */
function waizBotArtOn(): bool
{
    static $on = null;
    if ($on !== null) return $on;
    if (defined('WAIZ_BOT_ART_OFF') && WAIZ_BOT_ART_OFF) return $on = false;
    if (is_file(wzriRoot() . '/protected/bot-art.off')) return $on = false;
    return $on = (bool) (wzriEngine()['ok'] ?? false);
}

/** The bot's brand from its registry slug (shared bots) or the app that sends (Pald Earn, Tracearn, Promoters). */
function waizBotArtBrandOf(?string $slug): string
{
    $slug = strtolower(trim((string) $slug));
    return in_array($slug, ['learnify', 'hearnify', 'paldearn', 'company', 'promoters', 'slumberloot', 'tracearn'], true) ? $slug : 'company';
}

/** A short key for a bot token (file ids belong to one bot): never the token itself. */
function waizBotArtTokenKey(string $token): string
{
    return substr(hash('sha256', 'bot-art|' . $token), 0, 16);
}

/* ============================================================================================================== brands */

/** Colours, logo and words of one brand. 'mark' = a drawn mark when the brand has no PNG logo (Tracearn, SlumberLoot). */
function waizBotArtBrand(string $brand): array
{
    $root = wzriRoot();
    if (in_array($brand, ['learnify', 'hearnify', 'paldearn'], true)) {
        $t = wzriTheme($brand);
        $t['handle'] = ['learnify' => '@learnifyapp_bot', 'hearnify' => '@hearnify_bot', 'paldearn' => '@paldearn_bot'][$brand];
        $t['mark'] = '';
        return $t;
    }
    $base = ['app' => $brand, 'font' => 'inter', 'mark' => '', 'logo' => '', 'icons' => [], 'av' => []];
    return match ($brand) {   // the brand's own values first: "+" keeps the LEFT side's keys
        'promoters' => ['name' => 'Waiz Promoters', 'bg1' => '#10183F', 'bg2' => '#04061A', 'glow1' => '#3B82F6', 'glow2' => '#A855F7',
            'accent' => '#A5B4FC', 'accent2' => '#6366F1', 'ink' => '#F2F5FF', 'mute' => '#A8B3D8', 'logo' => $root . '/promoters/promoters_logo_256.png',
            'handle' => '@waizearnpromoters_bot'],
        'slumberloot' => ['name' => 'SlumberLoot', 'bg1' => '#26145A', 'bg2' => '#090519', 'glow1' => '#7C3AED', 'glow2' => '#F59E0B',
            'accent' => '#FCD34D', 'accent2' => '#A78BFA', 'ink' => '#FBF7FF', 'mute' => '#C4B5E6', 'logo' => '', 'mark' => 'moon',
            'handle' => '@slumberloot_bot'],
        'tracearn' => ['name' => 'Tracearn', 'bg1' => '#14222C', 'bg2' => '#07090D', 'glow1' => '#14B8A6', 'glow2' => '#FFB33B',
            'accent' => '#5EEAD4', 'accent2' => '#14B8A6', 'ink' => '#F3FBFA', 'mute' => '#A3BCBB', 'logo' => '', 'mark' => 'route',
            'handle' => '@tracearn_bot'],
        default => ['name' => 'Waiz Earn', 'bg1' => '#0B1A33', 'bg2' => '#03060E', 'glow1' => '#06B6D4', 'glow2' => '#8B5CF6',
            'accent' => '#67E8F9', 'accent2' => '#22D3EE', 'ink' => '#F0FAFF', 'mute' => '#9DB2D1', 'logo' => $root . '/images/waiz-logo-256.png',
            'handle' => '@waizearn_bot'],
    } + $base;
}

/** The three apps' own logos (owner, 2026-11-30: "search all paldearn, learnify, hearnify title and add place their original
 *  logo") — the same files their ranking pictures use: transparent marks, not the Waiz Earn "W". */
function waizBotArtAppLogos(): array
{
    $root = wzriRoot();
    return ["\u{E001}" => $root . '/learnify/images/learnify-logo-t.png', "\u{E002}" => $root . '/hearnify/images/hearnify-logo-t.png',
            "\u{E003}" => $root . '/paldearn/images/logo-mark.png'];
}

/* ================================================================================================================ text */

/** The words a person reads, from a Telegram text in HTML, Markdown or plain mode. */
function waizBotArtPlain(string $text, string $mode = ''): string
{
    $mode = strtolower($mode);
    if ($mode === 'html') {
        $text = (string) preg_replace('~<br\s*/?>~i', "\n", $text);
        $text = (string) preg_replace('~</(?:p|div|blockquote|pre|li)>~i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    } elseif ($mode === 'markdown' || $mode === 'markdownv2') {
        $text = (string) preg_replace('~\[([^\]]+)\]\([^)]*\)~u', '$1', $text);   // [label](url) → label
        $text = (string) preg_replace('~\\\\([_*\[\]()~`>#+\-=|{}.!])~u', '$1', $text);
        $text = str_replace(['**', '__', '~~', '||', '`'], '', $text);
        $text = (string) preg_replace('~(?<!\w)[*_](\S(?:.*?\S)?)[*_](?!\w)~u', '$1', $text);
    }
    return str_replace("\r", '', $text);
}

/** Characters of a caption as Telegram counts them (UTF-16 code units). */
function waizBotArtLength(string $plain): int
{
    $u = @mb_convert_encoding($plain, 'UTF-16LE', 'UTF-8');
    return is_string($u) ? intdiv(strlen($u), 2) : mb_strlen($plain);
}

/** A web address as a short readable line ("t.me/waizearnchat"), never longer than $max. */
function waizBotArtShortUrl(string $url, int $max = 38): string
{
    $s = (string) preg_replace('~^(?:https?://)?(?:www\.)?~i', '', rtrim($url, '/.,;:!?)'));
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
}

/**
 * One line the picture can draw: emoji, symbols and characters the fonts lack are left out (never turned into "*"), spaces
 * collapsed. $mask: phone, account and wallet numbers show only their last 4 digits (a group or channel picture).
 * $links: web addresses stay, shortened (the body); otherwise they are dropped (the headline).
 */
function waizBotArtClean(string $s, bool $mask = true, bool $links = false): string
{
    if (class_exists('Normalizer')) { $n = Normalizer::normalize($s, Normalizer::FORM_KC); if (is_string($n)) $s = $n; }
    $s = (string) preg_replace_callback('~(?:https?://|t\.me/|www\.)\S+~iu', static fn(array $m): string => $links ? waizBotArtShortUrl($m[0]) : '', $s);
    if ($mask) {
        // Phone, account and wallet numbers never reach a group's picture whole: seven digits or more show their last four.
        $s = (string) preg_replace_callback('~(?<![\w.,])\+?\d[\d \-]{5,}\d(?![\w.,]\d)~u', static function (array $m): string {
            if (preg_match('~^\d{4}-\d{1,2}-\d{1,2}$|^\d{1,2}-\d{1,2}-\d{4}$~', trim($m[0]))) return $m[0];   // a date
            $digits = (string) preg_replace('~\D~', '', $m[0]);
            return strlen($digits) >= 7 ? '•••' . substr($digits, -4) : $m[0];
        }, $s);
    }
    $out = '';
    foreach (mb_str_split($s) as $ch) {
        $cp = mb_ord($ch);
        $ok = ($cp >= 0x20 && $cp <= 0x7E) || ($cp >= 0xA0 && $cp <= 0x24F) || ($cp >= 0x370 && $cp <= 0x52F) || ($cp >= 0x1E00 && $cp <= 0x1EFF)
            || ($cp >= 0x2010 && $cp <= 0x2027) || ($cp >= 0x20A0 && $cp <= 0x20BF) || $cp === 0x2122;
        $out .= $ok ? $ch : ' ';
    }
    $out = (string) preg_replace('~[ \t]+~u', ' ', $out);
    $out = (string) preg_replace('~^[\s\-–—•·|:>.,!?*#]+|[\s\-–—•·|:]+$~u', '', $out);
    return trim($out);
}

/** How a raw line starts: 'list' (•, -, ▶ …: a list item), 'emoji' (a decorated line — it may still be the headline) or ''. */
function waizBotArtBullet(string $raw): string
{
    $raw = ltrim($raw);
    if ($raw === '') return '';
    if (preg_match('~^(?:[•·▪◦►▸▶➤➜→★☆♦◆◇○●■□]|[\-*–—](?=\s))~u', $raw)) return 'list';
    if (preg_match('~^[✓✔☑✅❌⚠✗✘]~u', $raw)) return 'emoji';
    $cp = mb_ord(mb_substr($raw, 0, 1));
    return $cp >= 0x1F000 || ($cp >= 0x2600 && $cp <= 0x27BF) || ($cp >= 0x2B00 && $cp <= 0x2BFF) ? 'emoji' : '';
}

/** The amount a message is about, for the panel: ['value' => '₱50.00', 'unit' => ''] or ['value' => '+300', 'unit' => 'Waiz Cash']. */
function waizBotArtAmount(string $plain): ?array
{
    if (preg_match('~(?<![\w.])([+\-−]\s?)?((?:₱|PHP\s?|US\$|\$|USD\s?)\s?\d[\d,]*(?:\.\d{1,2})?)(?!\d)~u', $plain, $m)) {
        $sign = trim(str_replace('−', '-', (string) ($m[1] ?? '')));
        return ['value' => ($sign === '+' ? '+' : ($sign === '-' ? '−' : '')) . preg_replace('~\s+~', '', (string) $m[2]), 'unit' => ''];
    }
    $units = 'Waiz Cash|Hearn Cash|WC|HC|Points|points|pts|Pts|USDT|TON|Gold|Iron|Blue|tickets?|Tickets?|XP|keys?|Keys?';
    if (preg_match('~(?<![\w.])([+]?\d[\d,]*(?:\.\d+)?)\s?(' . $units . ')\b~u', $plain, $m)) {
        $unit = (string) $m[2];
        $unit = ['WC' => 'Waiz Cash', 'HC' => 'Hearn Cash', 'pts' => 'Points', 'Pts' => 'Points', 'points' => 'Points'][$unit] ?? $unit;
        return ['value' => (string) $m[1], 'unit' => $unit];
    }
    return null;
}

/** What the message is: [chip, tone]. Tone 'good' | 'warn' | 'bad' | 'brand'. */
function waizBotArtKind(string $plain): array
{
    $p = mb_strtolower($plain);
    $has = static fn(string $re): bool => (bool) preg_match('~' . $re . '~u', $p);
    if ($has('not allowed|warning|removed|muted|banned|spam|bawal|deleted your|no links|against the rules|broke the rules')) return ['NOTICE', 'warn'];
    if (preg_match('~^\W*(?:how to|tutorial|guide|paano)~u', $p)) return ['TUTORIAL', 'brand'];
    $money = $has('paid|payout|withdraw|cash ?out|redeem|receipt|transfer|sent to your|bayad|refund|returned|deposit');
    $bad = $has('declin|reject|not approved|hindi naaprubahan|failed|returned|refund|cancel');
    if ($money) return ['RECEIPT', $bad ? 'bad' : 'good'];
    if ($bad && $has('request|application|clip|account')) return ['UPDATE', 'bad'];
    if ($has('approved|aprubado|verified|congrat|you won|you are (?:a|the|one of the) winners?|panalo ka|unlocked')) return [$has('raffle|draw') ? 'RAFFLE' : 'GOOD NEWS', 'good'];
    if ($has('raffle|ticket|draw|jackpot')) return ['RAFFLE', 'brand'];
    if ($has('ranking|leaderboard|top \d|podium|rank #|your rank')) return ['RANKING', 'brand'];
    if ($has('tutorial|how to|paano|guide|step')) return ['TUTORIAL', 'brand'];
    if ($has('invite|referral|friend|kaibigan')) return ['INVITE', 'brand'];
    if ($has('welcome|maligayang|glad you')) return ['WELCOME', 'brand'];
    if ($has('mission|task|daily|weekly|streak|check-?in|goal')) return ['MISSION', 'brand'];
    if ($has('announcement|news|update|bago|now live|new ')) return ['UPDATE', 'brand'];
    return ['MESSAGE', 'brand'];
}

/** Headline + next line from the message's words (a greeting line such as "Hi Ana," is skipped). Kept for callers of v1. */
function waizBotArtLines(string $plain): array
{
    $s = waizBotArtSpec('company', $plain, false);
    return [$s['title'] ?? '', isset($s['body'][0]['t']) ? $s['body'][0]['t'] : ''];
}

/**
 * Everything the picture shows, or null when the words give nothing to draw:
 *   greet  "Hi Ana," (small, above the headline)    title  the first line (or its first sentence)
 *   body   every other line: [['t' => words, 'b' => bullet?, 'gap' => blank line before?], …]
 */
function waizBotArtSpec(string $brand, string $plain, bool $mask = true): ?array
{
    $rows = [];
    $gap = false;
    foreach (preg_split('~\n~u', $plain) ?: [] as $raw) {
        if (trim($raw) === '') { $gap = $rows !== []; continue; }
        $line = waizBotArtClean($raw, $mask, true);
        if (mb_strlen($line) < 1 || !preg_match('~[\p{L}\p{N}]~u', $line)) continue;   // a line of symbols only
        $lead = waizBotArtBullet($raw);
        $rows[] = ['t' => $line, 'b' => $lead !== '', 'lead' => $lead, 'gap' => $gap];
        $gap = false;
    }
    [$chip, $tone] = waizBotArtKind($plain);
    $t = waizBotArtBrand($brand);
    if (!$rows) {
        if (trim($plain) === '') return null;
        $rows = [];
    }
    $greet = '';
    if (count($rows) > 1 && $rows[0]['lead'] !== 'list' && preg_match('~^(hi|hello|hey|dear|good (morning|afternoon|evening)|kumusta|hoy|congrats?|congratulations)\b[^.!?]{0,40}[,!.]?$~iu', $rows[0]['t'])) {
        $greet = array_shift($rows)['t'];
    }
    $title = '';
    if ($rows) {
        $first = $rows[0]['t'];
        $headline = waizBotArtClean($first, $mask, false);   // a headline never shows a web address
        $heads = $rows[0]['lead'] !== 'list';   // a list item is never the headline; an emoji-led line may be
        if ($headline !== '' && mb_strlen($headline) <= 90 && $heads) { $title = $headline; array_shift($rows); }
        elseif ($heads && preg_match('~^(.{12,90}?[.!?])\s+(.+)$~u', $first, $m)) {
            $title = waizBotArtClean($m[1], $mask, false); $rows[0]['t'] = $m[2]; $rows[0]['gap'] = false;
        }
    }
    // What it is, from the headline first (a "New this week" post that mentions a raffle is an update, not a raffle).
    if ($title !== '') { $k = waizBotArtKind($title); if ($k[0] !== 'MESSAGE') [$chip, $tone] = $k; }
    if (mb_strlen($title) < 2) $title = ucfirst(strtolower($chip)) . ' from ' . $t['name'];
    if ($rows) $rows[0]['gap'] = false;
    // The amount panel: a receipt or a reward, or an amount in the headline — never a score in a ranking list.
    $amount = in_array($chip, ['RECEIPT', 'GOOD NEWS'], true) ? waizBotArtAmount($title . "\n" . ($rows[0]['t'] ?? '') . "\n" . ($rows[1]['t'] ?? '')) : waizBotArtAmount($title);
    try { $date = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('M j, Y'); } catch (Throwable $e) { $date = date('M j, Y'); }
    return ['brand' => $brand, 'greet' => $greet, 'title' => $title, 'body' => $rows, 'chip' => $chip, 'tone' => $tone,
            'amount' => $amount, 'date' => $date];
}

/* ===================================================================================================== rich text: logos */

/** Marks every Learnify / Hearnify / Pald Earn name with its logo token (the name itself stays; "Pald Earn" stays together). */
function waizBotArtMarkApps(string $s): string
{
    $s = (string) preg_replace('~\bPald\s?Earn\b~u', "\u{E003}Pald\u{00A0}Earn", $s);
    $s = (string) preg_replace('~\bPaldEarn\b~u', "\u{E003}PaldEarn", $s);
    $s = (string) preg_replace('~\bLearnify\b~u', "\u{E001}Learnify", $s);
    return (string) preg_replace('~\bHearnify\b~u', "\u{E002}Hearnify", $s);
}

/** Width of a word that may carry a logo token. */
function waizBotArtRichWidth(WzriCanvas $c, string $word, string $font, float $px): float
{
    $plain = str_replace(["\u{E001}", "\u{E002}", "\u{E003}"], '', $word, $n);
    return $c->width($plain, $font, $px) + $n * ($px * 0.98 + $px * 0.26);
}

/** Words (with logo tokens) wrapped into lines no wider than $max; an over-long word is cut to fit. */
function waizBotArtRichWrap(WzriCanvas $c, string $t, string $font, float $px, float $max): array
{
    $lines = []; $cur = '';
    foreach (preg_split('/ +/u', trim($t)) ?: [] as $word) {
        if ($word === '') continue;
        while (waizBotArtRichWidth($c, $word, $font, $px) > $max && mb_strlen($word) > 1) {   // a long address: break it
            $cut = $word;
            while (mb_strlen($cut) > 1 && waizBotArtRichWidth($c, $cut, $font, $px) > $max) $cut = mb_substr($cut, 0, -1);
            if ($cur !== '') { $lines[] = $cur; $cur = ''; }
            $lines[] = $cut;
            $word = mb_substr($word, mb_strlen($cut));
        }
        $try = $cur === '' ? $word : $cur . ' ' . $word;
        if ($cur !== '' && waizBotArtRichWidth($c, $try, $font, $px) > $max) { $lines[] = $cur; $cur = $word; }
        else $cur = $try;
    }
    if ($cur !== '') $lines[] = $cur;
    return $lines;
}

/** Draw one line with its logos on a baseline at ($x, $y); returns its width. */
function waizBotArtRichText(WzriCanvas $c, string $line, string $font, float $px, float $x, float $y, string $hex, float $a = 1.0): float
{
    static $logos = [];
    $marks = waizBotArtAppLogos();
    $x0 = $x;
    foreach (preg_split('~([\x{E001}-\x{E003}])~u', $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
        if (isset($marks[$part])) {
            $file = $marks[$part];
            if (!array_key_exists($file, $logos)) $logos[$file] = is_file($file) ? (@imagecreatefrompng($file) ?: null) : null;
            $d = $px * 0.98;
            if ($logos[$file]) $c->image($logos[$file], $x, $y - $px * 0.80, $d, $d);
            $x += $d + $px * 0.26;
            continue;
        }
        $x += $c->text(wzriSafe($part), $font, $px, $x, $y, $hex, $a);
    }
    return $x - $x0;
}

/* ============================================================================================================= drawing */

/** A picture on disk for these words: ['file' => absolute path, 'hash' => …] or null (off, nothing to draw, over budget, error).
 *  $mask: a group or channel picture (numbers show their last 4 digits). */
function waizBotArtFile(string $brand, string $text, string $mode = 'HTML', bool $mask = true): ?array
{
    if (!waizBotArtOn()) return null;
    $spec = waizBotArtSpec(waizBotArtBrandOf($brand), waizBotArtPlain($text, $mode), $mask);
    if (!$spec) return null;
    $hash = sha1(WAIZ_BOT_ART_VERSION . '|' . json_encode($spec, JSON_UNESCAPED_UNICODE));
    $dir = waizBotArtDir();
    if ($dir === null) return null;
    $file = $dir . '/' . $hash . '.jpg';
    if (is_file($file) && filesize($file) > 1000) { @touch($file); return ['file' => $file, 'hash' => $hash]; }
    static $drawn = 0, $spent = 0.0;
    [$maxDrawn, $maxSeconds] = waizBotArtBudget();
    if ($drawn >= $maxDrawn || $spent >= $maxSeconds) return null;
    $lock = waizBotArtDrawLock();
    if ($lock === null) return null;                                  // another picture is being drawn right now: text this time
    $t0 = microtime(true);
    try {
        waizBotArtDraw($spec, $file);
    } catch (Throwable $e) {
        error_log('waizBotArt draw: ' . $e->getMessage());
        return null;
    } finally {
        $drawn++; $spent += microtime(true) - $t0;
        if (is_resource($lock)) { @flock($lock, LOCK_UN); @fclose($lock); }
    }
    if (random_int(1, 40) === 1) waizBotArtPrune();
    return is_file($file) ? ['file' => $file, 'hash' => $hash] : null;
}

/**
 * How many new pictures this request may draw, and for how long (performance, 2026-11-30). The minute worker
 * (telegram_schedule.php, Pald Earn's worker, the command line) delivers queues: 40 pictures / 15 s. Any other request —
 * a bot webhook, a reply sent after an app answered — 3 pictures / 4 s, so a bot can never hold up the apps.
 */
function waizBotArtBudget(): array
{
    return waizBotArtWorker() ? [WAIZ_BOT_ART_MAX_DRAWN, 15.0] : [3, 4.0];
}

/** Is this request the minute worker (or the command line)? */
function waizBotArtWorker(): bool
{
    if (PHP_SAPI === 'cli') return true;
    $script = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
    return in_array($script, ['telegram_schedule.php', 'telegram_scheduler_pulse.php', 'worker.php'], true);
}

/**
 * One picture at a time on the whole server (performance, 2026-11-30): a burst of bot replies never runs several drawings
 * side by side. Returns the held lock, true when no lock file can be made (drawing goes on), or null when another picture
 * is still being drawn after a short wait (the worker waits up to 3 s, any other request 0.5 s).
 */
function waizBotArtDrawLock()
{
    $h = @fopen(rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'waiz_bot_art_' . md5(__DIR__) . '.lock', 'c');
    if (!$h) return true;
    $deadline = microtime(true) + (waizBotArtWorker() ? 3.0 : 0.5);
    do {
        if (@flock($h, LOCK_EX | LOCK_NB)) return $h;
        usleep(100000);
    } while (microtime(true) < $deadline);
    @fclose($h);
    return null;
}

/** The private picture folder (made on first use, closed to the web). */
function waizBotArtDir(): ?string
{
    $dir = wzriRoot() . '/' . WAIZ_BOT_ART_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return null;
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "# Bot pictures (shared/bot-art.php): uploaded to Telegram from disk, never served.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
    return $dir;
}

/** Old pictures, their remembered file ids and old public copies go. */
function waizBotArtPrune(): void
{
    $root = wzriRoot();
    foreach ([[WAIZ_BOT_ART_DIR, WAIZ_BOT_ART_KEEP_DAYS, ['*.jpg', '*.id']], [WAIZ_BOT_ART_PUB, WAIZ_BOT_ART_PUB_KEEP_DAYS, ['*.jpg']]] as [$rel, $days, $globs]) {
        $limit = time() - $days * 86400;
        foreach ($globs as $g) foreach (glob($root . '/' . $rel . '/' . $g) ?: [] as $f) if (@filemtime($f) < $limit) @unlink($f);
    }
}

/**
 * The layout of a picture before it is drawn: font sizes, wrapped lines and the height they need (1080 wide). Long
 * messages first get smaller type; only past the tallest picture Telegram shows well (2,600) are the last lines cut.
 */
function waizBotArtLayout(array $s): array
{
    $t = waizBotArtBrand($s['brand']);
    $set = $t['font'] === 'pald' ? 'pald' : 'inter';
    $f = ['black' => wzriFont($set, 'black'), 'x' => wzriFont($set, 'xbold'), 'b' => wzriFont($set, 'bold'), 's' => wzriFont($set, 'semi')];
    $m = new WzriCanvas(8, 8, 1);   // a measuring sheet
    $W = WAIZ_BOT_ART_W; $M = 64; $CW = $W - 2 * $M;
    foreach ([[52, 31], [46, 28], [42, 25], [40, 23]] as [$tp, $bp]) {
        $title = waizBotArtRichWrap($m, waizBotArtMarkApps($s['title']), $f['black'], $tp, $CW);
        if (count($title) > 3) { $title = array_slice($title, 0, 3); $title[2] = waizBotArtCut($m, $title[2], $f['black'], $tp, $CW); }
        $body = [];
        foreach ($s['body'] as $row) {
            $indent = $row['b'] ? 34 : 0;
            foreach (waizBotArtRichWrap($m, waizBotArtMarkApps($row['t']), $f['s'], $bp, $CW - $indent) as $i => $ln)
                $body[] = ['t' => $ln, 'indent' => $indent, 'dot' => $row['b'] && $i === 0, 'gap' => $row['gap'] && $i === 0, 'first' => $i === 0];
        }
        $lh = round($bp * 1.46);
        $h = 196 + ($s['greet'] !== '' ? 46 : 0) + count($title) * round($tp * 1.14) + 8 + (is_array($s['amount']) ? 154 : 0);
        foreach ($body as $k => $ln) $h += $lh + ($ln['gap'] ? 16 : ($ln['first'] && $k > 0 ? 8 : 0));
        $h += 40 + 96;   // space, footer
        if ($h <= WAIZ_BOT_ART_MAX_H) break;
    }
    $cut = false;
    while ($h > WAIZ_BOT_ART_MAX_H && count($body) > 1) {   // still too tall at the smallest type: the last lines go, "…" shows it
        $last = array_pop($body);
        $h -= $lh + ($last['gap'] ? 16 : ($last['first'] ? 8 : 0));
        $cut = true;
    }
    if ($cut && $body) $body[count($body) - 1]['t'] = waizBotArtCut($m, $body[count($body) - 1]['t'], $f['s'], $bp, $CW - $body[count($body) - 1]['indent']);
    return ['fonts' => $f, 'title' => $title, 'tp' => $tp, 'body' => $body, 'bp' => $bp, 'lh' => $lh, 'h' => (int) max(WAIZ_BOT_ART_MIN_H, $h)];
}

/** Draw one picture (1080 wide, as tall as its words; drawn at 2× — 1.5× when tall — and scaled down, JPEG). */
function waizBotArtDraw(array $s, string $file): void
{
    $t = waizBotArtBrand($s['brand']);
    $L = waizBotArtLayout($s);
    $f = $L['fonts'];
    $W = WAIZ_BOT_ART_W; $H = $L['h']; $M = 64; $CW = $W - 2 * $M;
    // Drawn at 1× with light glows (performance, 2026-11-30): at 2× with 26-step glows one picture cost ~1 s of CPU — most of
    // it the background — and on shared hosting every bot reply competed with the apps for the same CPU. Text stays smooth
    // (FreeType anti-aliasing); one picture now costs a fraction of that.
    $c = new WzriCanvas($W, $H, 1);
    $tone = ['good' => '#34D399', 'warn' => '#FBBF24', 'bad' => '#F87171'][$s['tone']] ?? $t['accent'];

    // background: the brand's night gradient, soft lights, a faint line pattern, the brand's mark large in the corner
    $c->background($t['bg1'], $t['bg2']);
    $c->glow($W - 140, 80, 560, 330, $t['glow1'], 0.32, 16);
    $c->glow(100, $H + 20, 520, 300, $t['glow2'], 0.18, 16);
    for ($i = 0; $i < 7; $i++) $c->line($W - 470 + $i * 70, 320, $W + 120 + $i * 70, -270, 1.4, '#FFFFFF', 0.03);
    $c->ring($W - 70, $H - 70, 250, 1.6, $t['accent'], 0.10);
    $c->ring($W - 70, $H - 70, 200, 2.4, $t['accent'], 0.07, $t['accent2']);

    // header: logo tile, the brand's name and @handle, the chip
    $y = 52;
    waizBotArtLogo($c, $t, $M, $y, 76);
    $c->text(wzriSafe($t['name']), $f['x'], 33, $M + 98, $y + 36, $t['ink']);
    $c->text(wzriSafe($t['handle']), $f['s'], 19, $M + 99, $y + 66, $t['mute'], 0.95);
    $chip = $s['chip'];
    $cw = $c->width($chip, $f['x'], 15, 1.6) + 40;
    $c->rect($W - $M - $cw, $y + 18, $cw, 40, 20, $tone, 0.16);
    $c->stroke($W - $M - $cw, $y + 18, $cw, 40, 20, 1.6, $tone, 0.55);
    $c->text($chip, $f['x'], 15, $W - $M - $cw / 2, $y + 44, $tone, 1.0, 'center', 1.6);
    $c->rect($M, 162, 56, 6, 3, $tone, 0.9);   // accent bar above the headline
    $y = 196;

    // greeting, headline (logos beside app names)
    if ($s['greet'] !== '') { waizBotArtRichText($c, waizBotArtMarkApps($s['greet']), $f['b'], 26, $M, $y + 26, $t['mute']); $y += 46; }
    $tp = $L['tp']; $tl = round($tp * 1.14);
    foreach ($L['title'] as $i => $ln) waizBotArtRichText($c, $ln, $f['black'], $tp, $M, $y + $tp * 0.92 + $i * $tl, $t['ink']);
    $y += count($L['title']) * $tl + 8;

    // the amount panel
    if (is_array($s['amount'])) {
        $y += 18;
        $c->rect($M, $y, $CW, 120, 28, '#FFFFFF', 0.06);
        $c->stroke($M, $y, $CW, 120, 28, 2, $tone, 0.55, $t['accent2'], 0.25);
        $label = $s['tone'] === 'bad' ? 'RETURNED' : ($s['chip'] === 'RECEIPT' ? 'AMOUNT' : 'REWARD');
        $c->text($label, $f['x'], 16, $M + 30, $y + 50, $t['mute'], 1.0, 'left', 2.4);
        if ($s['amount']['unit'] !== '') {
            [$ut, $upx] = $c->fit(wzriSafe($s['amount']['unit']), $f['b'], 26, 330, 16);
            $c->text($ut, $f['b'], $upx, $M + 30, $y + 90, $t['ink'], 0.92);
        }
        [$vt, $vpx] = $c->fit(wzriSafe($s['amount']['value']), $f['black'], 62, $CW - 400, 28);
        $c->text($vt, $f['black'], $vpx, $M + $CW - 30, $y + 82, $tone, 1.0, 'right');
        $y += 120 + 16;
    }

    // every other line of the message
    $y += 22;
    $bp = $L['bp']; $lh = $L['lh'];
    foreach ($L['body'] as $k => $ln) {
        $y += $ln['gap'] ? 16 : ($ln['first'] && $k > 0 ? 8 : 0);
        $base = $y + $bp * 1.02;
        if ($ln['dot']) $c->circle($M + 9, $base - $bp * 0.34, 5.5, $tone, 0.95);
        waizBotArtRichText($c, $ln['t'], $f['s'], $bp, $M + $ln['indent'], $base, $t['ink'], 0.9);
        $y += $lh;
    }

    // footer
    $fy = $H - 96 + 28;
    $c->line($M, $fy, $W - $M, $fy, 1.2, '#FFFFFF', 0.10);
    $c->text('Waiz Earn', $f['b'], 19, $M, $fy + 42, $t['mute'], 0.9);
    $c->text(wzriSafe($s['date']), $f['b'], 19, $W - $M, $fy + 42, $t['mute'], 0.9, 'right');
    $c->save($file, 88);
}

/** A line that does not fit gets "…" where it still fits. */
function waizBotArtCut(WzriCanvas $c, string $line, string $font, float $px, float $max): string
{
    $line = rtrim($line, " .,;:");
    while ($line !== '' && waizBotArtRichWidth($c, $line . '…', $font, $px) > $max) $line = rtrim(mb_substr($line, 0, -1));
    return $line . '…';
}

/** The brand's logo in a rounded tile at (x, y), size $d; brands without a PNG get their drawn mark. */
function waizBotArtLogo(WzriCanvas $c, array $t, float $x, float $y, float $d): void
{
    static $logos = [];
    $r = $d * 0.26;
    $c->rect($x, $y, $d, $d, $r, $t['bg1'], 1.0, $t['bg2'], 1.0);
    $c->stroke($x, $y, $d, $d, $r, max(1.2, $d / 60), '#FFFFFF', 0.14);
    if (($t['mark'] ?? '') === 'route') {
        // Tracearn: one route line forming a T, a start node and the goal pin (its own SVG mark, drawn)
        $u = $d / 128;
        $c->line($x + 34 * $u, $y + 42 * $u, $x + 94 * $u, $y + 42 * $u, 10 * $u, '#24E2D7');
        $c->line($x + 64 * $u, $y + 42 * $u, $x + 64 * $u, $y + 88 * $u, 10 * $u, '#24E2D7');
        $c->circle($x + 34 * $u, $y + 42 * $u, 9 * $u, '#F5F3EA');
        $c->circle($x + 34 * $u, $y + 42 * $u, 4 * $u, '#171821');
        $c->circle($x + 64 * $u, $y + 86 * $u, 11 * $u, '#FFB33B');
        $c->poly([$x + 54 * $u, $y + 90 * $u, $x + 74 * $u, $y + 90 * $u, $x + 64 * $u, $y + 106 * $u], '#FFB33B');
        $c->circle($x + 64 * $u, $y + 85 * $u, 4.2 * $u, '#171821');
        return;
    }
    if (($t['mark'] ?? '') === 'moon') {
        // SlumberLoot: a crescent moon and two stars
        $c->circle($x + $d * 0.48, $y + $d * 0.52, $d * 0.27, '#FCD34D');
        $c->circle($x + $d * 0.60, $y + $d * 0.43, $d * 0.24, $t['bg1']);
        $c->circle($x + $d * 0.74, $y + $d * 0.28, $d * 0.04, '#FDE68A');
        $c->circle($x + $d * 0.80, $y + $d * 0.62, $d * 0.028, '#FDE68A', 0.8);
        return;
    }
    $file = (string) ($t['logo'] ?? '');
    if ($file === '' || !is_file($file)) return;
    if (!array_key_exists($file, $logos)) $logos[$file] = @imagecreatefrompng($file) ?: null;
    if ($logos[$file]) {
        $pad = in_array($t['app'], ['company', 'promoters'], true) ? 0 : $d * 0.12;   // full-bleed square logos fill the tile
        $c->image($logos[$file], $x + $pad, $y + $pad, $d - 2 * $pad, $d - 2 * $pad);
    }
}

/* ============================================================================================================ buttons */

/**
 * The links of a message that a picture would lose: [['label' => …, 'url' => …], …] — <a href> and [label](url) links with
 * their own words, text_link entities, then bare https / t.me addresses. tg://, mailto: and the like are left out.
 */
function waizBotArtLinks(string $text, string $mode = '', $entities = null): array
{
    $out = [];
    $add = static function (string $label, string $url) use (&$out): void {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (preg_match('~^t\.me/~i', $url)) $url = 'https://' . $url;
        if (!preg_match('~^https?://[^\s<>"]+$~i', $url) || isset($out[$url])) return;
        $label = trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($label === '' || preg_match('~^(?:https?://|t\.me/|www\.)~i', $label)) $label = '🔗 ' . waizBotArtShortUrl($url, 30);
        $out[$url] = ['label' => mb_substr($label, 0, 40), 'url' => $url];
    };
    $mode = strtolower($mode);
    if ($mode === 'html' && preg_match_all('~<a\s[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>~isu', $text, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $m) $add($m[2], $m[1]);
    }
    if (($mode === 'markdown' || $mode === 'markdownv2') && preg_match_all('~\[([^\]]+)\]\(([^)\s]+)\)~u', $text, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $m) $add($m[1], $m[2]);
    }
    if (is_string($entities)) $entities = json_decode($entities, true);
    if (is_array($entities)) {
        $u16 = @mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        foreach ($entities as $e) {
            if (!is_array($e) || ($e['type'] ?? '') !== 'text_link' || empty($e['url']) || !is_string($u16)) continue;
            $label = (string) @mb_convert_encoding(substr($u16, (int) ($e['offset'] ?? 0) * 2, (int) ($e['length'] ?? 0) * 2), 'UTF-8', 'UTF-16LE');
            $add($label, (string) $e['url']);
        }
    }
    $plain = $mode === 'html' ? (string) preg_replace('~<a\s[^>]*>.*?</a>~isu', ' ', $text) : $text;
    if (preg_match_all('~(?:https?://|(?<![\w/.@])t\.me/)[^\s<>"\'\]\)]+~iu', $plain, $mm)) foreach ($mm[0] as $u) $add('', rtrim($u, '.,;:!?'));
    return array_slice(array_values($out), 0, WAIZ_BOT_ART_MAX_LINKS);
}

/**
 * The buttons a picture goes out with: the message's own markup plus one row per link it would otherwise lose.
 * null = no buttons at all; false = links that cannot be kept (a reply keyboard, not inline buttons) → send the text instead.
 */
function waizBotArtMarkup($markup, array $links)
{
    if (is_string($markup)) $markup = $markup === '' ? null : json_decode($markup, true);
    if (!$links) return is_array($markup) ? $markup : null;
    if (is_array($markup) && !isset($markup['inline_keyboard'])) return false;
    $rows = is_array($markup) && is_array($markup['inline_keyboard']) ? $markup['inline_keyboard'] : [];
    $have = [];
    foreach ($rows as $row) foreach ((array) $row as $b) {
        if (!is_array($b)) continue;
        foreach ([$b['url'] ?? null, $b['web_app']['url'] ?? null, $b['login_url']['url'] ?? null] as $u) if (is_string($u) && $u !== '') $have[rtrim($u, '/')] = true;
    }
    foreach ($links as $l) if (!isset($have[rtrim($l['url'], '/')])) $rows[] = [['text' => $l['label'], 'url' => $l['url']]];
    if (!$rows) return null;
    $out = is_array($markup) ? $markup : [];
    $out['inline_keyboard'] = $rows;   // set, not "+": a union would keep the old rows and drop the link buttons
    return $out;
}

/** A private chat (a positive id): the person's own message, numbers shown whole. Groups, channels and @names are public. */
function waizBotArtMasked(array $payload): bool
{
    $chat = (string) ($payload['chat_id'] ?? '');
    return !preg_match('~^\d+$~', $chat);
}

/* ========================================================================================================== payloads */

/** The chat (and forum topic) a payload goes to. */
function waizBotArtChatKey(array $p): string
{
    return (string) ($p['chat_id'] ?? '') . '|' . (string) ($p['message_thread_id'] ?? '');
}

/**
 * Media this request just sent, per chat and topic. The text a bot sends right after a picture, video or album is that
 * media's own words or buttons (an album cannot carry buttons; a caption too long for its photo follows as text) — that
 * text gets no second picture. Every transport calls this after each successful media send.
 */
function waizBotArtNoteSend(string $method, array $payload): void
{
    if (!preg_match('~^(?:sendPhoto|sendVideo|sendAnimation|sendDocument|sendAudio|sendMediaGroup|copyMessages?|forwardMessages?)$~', $method)) return;
    $GLOBALS['waizBotArtMedia'][waizBotArtChatKey($payload)] = microtime(true);
}

/** Is this text the words of the media just sent to the same chat? (Consumed: only the next text counts.) */
function waizBotArtFollowsMedia(array $payload): bool
{
    $k = waizBotArtChatKey($payload);
    $t = $GLOBALS['waizBotArtMedia'][$k] ?? null;
    if ($t === null) return false;
    unset($GLOBALS['waizBotArtMedia'][$k]);
    return microtime(true) - (float) $t <= 20.0;
}

/** Bot API fields a sendPhoto takes from a sendMessage payload (no caption: the picture carries the words). */
const WAIZ_BOT_ART_KEEP = ['chat_id', 'message_thread_id', 'business_connection_id', 'disable_notification', 'protect_content',
    'allow_paid_broadcast', 'message_effect_id', 'reply_parameters', 'reply_to_message_id', 'allow_sending_without_reply', 'reply_markup'];

/**
 * A sendMessage payload as a picture: ['method' => 'sendPhoto', 'payload' => …, 'hash' => …, 'file' => …] — no caption, the
 * same buttons plus a button for each link of the words — or null when the text should go as it is (pictures off, an
 * internal "_art" => false, the words of the media just sent, links beside a reply keyboard, nothing to draw, over budget).
 */
function waizBotArtPayload(string $brand, string $tokenKey, array $payload): ?array
{
    if (array_key_exists('_art', $payload) && !$payload['_art']) return null;
    if (waizBotArtFollowsMedia($payload)) return null;                                       // the words of the media just sent
    $text = (string) ($payload['text'] ?? '');
    if (trim($text) === '' || !waizBotArtOn()) return null;
    $mode = (string) ($payload['parse_mode'] ?? '');
    $markup = waizBotArtMarkup($payload['reply_markup'] ?? null, waizBotArtLinks($text, $mode, $payload['entities'] ?? null));
    if ($markup === false) return null;
    $art = waizBotArtFile($brand, $text, $mode, waizBotArtMasked($payload));
    if (!$art) return null;
    $out = [];
    foreach (WAIZ_BOT_ART_KEEP as $k) if (array_key_exists($k, $payload)) $out[$k] = $payload[$k];
    unset($out['reply_markup']);
    if ($markup !== null) $out['reply_markup'] = $markup;
    $id = waizBotArtFileId($tokenKey, $art['hash']);
    $out['photo'] = $id !== '' ? $id : new CURLFile($art['file'], 'image/jpeg', 'card-' . substr($art['hash'], 0, 12) . '.jpg');
    return ['method' => 'sendPhoto', 'payload' => $out] + $art;
}

/** An editMessageText payload for a message that is a picture: ['media' => editMessageMedia payload (a fresh picture, no
 *  caption) | null, 'caption' => editMessageCaption payload (only when no picture can be drawn)]. */
function waizBotArtEditPayloads(string $brand, array $payload): ?array
{
    $text = (string) ($payload['text'] ?? '');
    if (trim($text) === '') return null;
    $mode = (string) ($payload['parse_mode'] ?? '');
    $base = [];
    foreach (['chat_id', 'message_id', 'inline_message_id', 'business_connection_id'] as $k) if (array_key_exists($k, $payload)) $base[$k] = $payload[$k];
    $markup = waizBotArtMarkup($payload['reply_markup'] ?? null, waizBotArtLinks($text, $mode, $payload['entities'] ?? null));
    $caption = $base + ['caption' => $text] + (array_key_exists('reply_markup', $payload) ? ['reply_markup' => $payload['reply_markup']] : []);
    if ($mode !== '') $caption['parse_mode'] = $mode;
    if (!empty($payload['entities'])) $caption['caption_entities'] = $payload['entities'];
    if (waizBotArtLength(waizBotArtPlain($text, $mode)) > 1024) $caption = null;
    $media = null;
    $art = $markup === false ? null : waizBotArtFile($brand, $text, $mode, waizBotArtMasked($payload));
    if ($art) $media = $base + ['media' => ['type' => 'photo', 'media' => 'attach://wzart'], 'wzart' => new CURLFile($art['file'], 'image/jpeg', 'card.jpg')]
        + ($markup ? ['reply_markup' => $markup] : []);
    return ['media' => $media, 'caption' => $media ? null : $caption];
}

/** Telegram's refusal of editMessageText on a message that has a picture. */
function waizBotArtNoText(string $error): bool
{
    return stripos($error, 'no text in the message') !== false || stripos($error, 'message text is empty') !== false
        || stripos($error, 'there is no text') !== false;
}

/** A refusal that sending the plain text again would not fix (the chat, the bot, the rate). */
function waizBotArtChatError(string $error): bool
{
    return (bool) preg_match('~chat not found|bot was blocked|user is deactivated|bot was kicked|not a member|have no rights|not enough rights|'
        . 'Too Many Requests|retry after|PEER_ID_INVALID|CHAT_WRITE_FORBIDDEN|need administrator|topic_closed|TOPIC_DELETED|message thread not found~i', $error);
}

/** The file_id Telegram gave this picture on this bot ('' = not uploaded yet). */
function waizBotArtFileId(string $tokenKey, string $hash): string
{
    $f = wzriRoot() . '/' . WAIZ_BOT_ART_DIR . '/' . $hash . '.' . $tokenKey . '.id';
    $id = is_file($f) ? trim((string) @file_get_contents($f)) : '';
    return preg_match('~^[A-Za-z0-9_\-]{20,255}$~', $id) ? $id : '';
}

/** Forget a remembered file_id Telegram refused (the next send uploads the picture again). */
function waizBotArtForget(string $tokenKey, string $hash): void
{
    @unlink(wzriRoot() . '/' . WAIZ_BOT_ART_DIR . '/' . $hash . '.' . $tokenKey . '.id');
}

/** Keep the file_id from a sendPhoto / editMessageMedia result (the largest size). */
function waizBotArtRemember(string $tokenKey, string $hash, mixed $result): void
{
    $photos = is_array($result) ? ($result['photo'] ?? null) : null;
    if (!is_array($photos) || !$photos) return;
    $last = end($photos);
    $id = is_array($last) ? (string) ($last['file_id'] ?? '') : '';
    if ($id === '' || waizBotArtDir() === null) return;
    @file_put_contents(wzriRoot() . '/' . WAIZ_BOT_ART_DIR . '/' . $hash . '.' . $tokenKey . '.id', $id, LOCK_EX);
}

/** A public copy of a picture (https address), or null. Kept for callers of v1; v2 sends every picture itself. */
function waizBotArtPublic(array $art): ?string
{
    $dir = wzriRoot() . '/' . WAIZ_BOT_ART_PUB;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return null;
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
    $dest = $dir . '/' . $art['hash'] . '.jpg';
    if (!is_file($dest) && !@copy($art['file'], $dest)) return null;
    $origin = defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com';
    return rtrim($origin, '/') . '/' . WAIZ_BOT_ART_PUB . '/' . $art['hash'] . '.jpg';
}

/**
 * For transports that only speak JSON (Tracearn, Promoters, the dashboard's Pald Earn sender, the help guides): send a
 * sendMessage payload as a picture through $apiBase (…/bot<token>, the transport's own base, so a local fake API stays in
 * charge). One retry by upload when a remembered file id is refused. Returns Telegram's reply when the picture went, null
 * when the caller should send the text as before (pictures off, a refused photo).
 */
function waizBotArtSendVia(string $brand, string $apiBase, string $token, array $payload, int $timeout = 20): ?array
{
    try {
        $key = waizBotArtTokenKey($token);
        $a = waizBotArtPayload($brand, $key, $payload);
        if (!$a) return null;
        $out = waizBotArtPost(rtrim($apiBase, '/') . '/' . $a['method'], $a['payload'], $timeout);
        if (empty($out['ok']) && $a['method'] === 'sendPhoto' && is_string($a['payload']['photo'] ?? null)) {
            waizBotArtForget($key, $a['hash']);
            $a['payload']['photo'] = new CURLFile($a['file'], 'image/jpeg', 'card.jpg');
            $out = waizBotArtPost(rtrim($apiBase, '/') . '/sendPhoto', $a['payload'], $timeout);
        }
        if (empty($out['ok'])) { error_log('waizBotArt ' . $brand . ': ' . (string) ($out['description'] ?? 'refused')); return null; }
        if ($a['method'] === 'sendPhoto') waizBotArtRemember($key, $a['hash'], $out['result'] ?? null);
        return $out;
    } catch (Throwable $e) {
        error_log('waizBotArt ' . $brand . ': ' . $e->getMessage());
        return null;
    }
}

/** One multipart (or JSON) Bot API POST for transports that only speak JSON (Tracearn, Promoters). Returns Telegram's reply
 *  decoded (['ok' => false, 'description' => …] when nothing readable came back). Never throws. */
function waizBotArtPost(string $url, array $payload, int $timeout = 20): array
{
    if (!function_exists('curl_init')) return ['ok' => false, 'description' => 'curl is unavailable'];
    $multipart = false;
    foreach ($payload as $v) if ($v instanceof CURLFile) { $multipart = true; break; }
    $ch = curl_init($url);
    // CURLOPT_POST first: set after CURLOPT_POSTFIELDS it empties a multipart body.
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6]);
    if ($multipart) {
        $body = [];
        foreach ($payload as $k => $v) {
            if ($v instanceof CURLFile) $body[$k] = $v;
            elseif (is_bool($v)) $body[$k] = $v ? 'true' : 'false';
            elseif (is_array($v) || is_object($v)) $body[$k] = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            else $body[$k] = (string) $v;
        }
        curl_setopt_array($ch, [CURLOPT_POSTFIELDS => $body, CURLOPT_TIMEOUT => max($timeout, 30)]);
    } else {
        curl_setopt_array($ch, [CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => $timeout]);
    }
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($j) ? $j : ['ok' => false, 'description' => $err !== '' ? $err : 'no response'];
}
