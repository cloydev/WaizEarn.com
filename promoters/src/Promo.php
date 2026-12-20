<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\Db;

/**
 * Promote your link (owner, 2026-11-29): "a user can inquire our support to promote his referral code or promote his app …
 * into our communities … I will post there the user referral link with some images, title, button which is user referral
 * link. For example Melolo app, user inquire $2 per post in our communities."
 *
 * A member sends what to post — a referral link or an app: its name, the link, a title, a short description, the button's
 * words, up to three images and the communities to post in (each community = one post, US$ promo_post_usd each, a setting).
 * The request lands in Dashboard › Promoters › Promotions: the team approves it with the Telegram contact (@username) who
 * takes the payment and schedules the posts, or declines it with a note. The member sees the answer in the app; the bot tells
 * them. The explanation (English and Tagalog — Tagalog for members in the Philippines) is in the app and in every invite
 * screen of Learnify, Hearnify and Pald Earn (shared/promote-offer.js reads offer() through the public route promo/offer).
 *
 * Images: checked from their bytes and stored like Build's (Build::storeImage) under uploads/pm-promo/; only paths of exactly
 * that shape are read back.
 */
final class Promo
{
    public const MAX_IMAGES = 3;
    /** One request carries the words and up to three compressed images as data URLs. */
    public const MAX_REQUEST_BYTES = 5000000;
    private const DIR = 'uploads/pm-promo';
    /** Where the posts go (owner's list, 2026-11-29). Each chosen community is one post. */
    public const COMMUNITIES = [
        'waizearn'        => ['name' => 'Waiz Earn Updates', 'handle' => '@waizearn', 'url' => 'https://t.me/waizearn', 'kind' => 'channel'],
        'slumberloot'     => ['name' => 'SlumberLoot', 'handle' => '@SlumberLoot', 'url' => 'https://t.me/SlumberLoot', 'kind' => 'channel'],
        'waizearnchat'    => ['name' => 'WaizEarn Chat', 'handle' => '@waizearnchat', 'url' => 'https://t.me/waizearnchat', 'kind' => 'group'],
        'paldearn'        => ['name' => 'Pald Earn', 'handle' => '@PaldEarn', 'url' => 'https://t.me/PaldEarn', 'kind' => 'channel'],
        'slumberlootchat' => ['name' => 'SlumberLoot Chat', 'handle' => '@slumberlootchat', 'url' => 'https://t.me/slumberlootchat', 'kind' => 'group'],
    ];
    public const KINDS = ['referral', 'app'];

    /** The public offer: price per post, the communities, and the bot to open (no member needed). */
    public static function offer(): array
    {
        $list = [];
        foreach (self::COMMUNITIES as $k => $c) $list[] = ['key' => $k] + $c;
        return ['price_usd' => (float) Cfg::get('promo_post_usd'), 'communities' => $list, 'max_images' => self::MAX_IMAGES, 'bot' => Config::botUsername()];
    }

    /** The member's view: the offer and their latest requests with the team's answer. */
    public static function state(array $m): array
    {
        $rows = Db::all('SELECT id, kind, name, link, title, communities, price_usd, status, contact, note, created_at, decided_at FROM pm_promo_requests
                          WHERE member_id = ? ORDER BY id DESC LIMIT 5', [(int) $m['id']]);
        $list = array_map(static function (array $r): array {
            $posts = count(self::communities((string) $r['communities']));
            return ['id' => (int) $r['id'], 'kind' => (string) $r['kind'], 'name' => (string) $r['name'], 'link' => (string) $r['link'], 'title' => (string) $r['title'],
                'posts' => $posts, 'estimate_usd' => round($posts * (float) $r['price_usd'], 2), 'status' => (string) $r['status'],
                'contact' => (string) $r['contact'], 'note' => (string) $r['note'], 'at' => (string) $r['created_at'],
                'decided_at' => $r['decided_at'] ? (string) $r['decided_at'] : null];
        }, $rows);
        $pending = false;
        foreach ($list as $r) if ($r['status'] === 'pending') { $pending = true; break; }
        return self::offer() + ['can_send' => !$pending, 'requests' => $list];
    }

    /**
     * Send a request. $in: kind (referral | app), name, link (https://), title, body (optional), button, communities (keys),
     * images (up to three data URLs). One open request at a time.
     */
    public static function send(array $m, array $in): array
    {
        $line = static fn($v, int $max): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 0, $max);
        $kind = in_array((string) ($in['kind'] ?? ''), self::KINDS, true) ? (string) $in['kind'] : 'referral';
        $name = $line($in['name'] ?? '', 61);
        $link = trim((string) ($in['link'] ?? ''));
        $title = $line($in['title'] ?? '', 101);
        $body = trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', (string) ($in['body'] ?? ''))));
        $button = $line($in['button'] ?? '', 25);
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) $errors['name'] = 'Enter the name of the app or referral (2–60 characters).';
        if (!self::validLink($link)) $errors['link'] = 'Enter your full link, starting with https://';
        if (mb_strlen($title) < 4 || mb_strlen($title) > 100) $errors['title'] = 'Write a post title (4–100 characters).';
        if (mb_strlen($body) > 600) $errors['body'] = 'Keep the description under 600 characters.';
        if ($button === '') $button = $kind === 'app' ? 'Download' : 'Join now';
        if (mb_strlen($button) > 24) $errors['button'] = 'Keep the button text under 24 characters.';
        $chosen = array_values(array_intersect(array_keys(self::COMMUNITIES), array_map('strval', (array) ($in['communities'] ?? []))));
        if (!$chosen) $errors['communities'] = 'Choose at least one community.';
        $images = array_values(array_filter((array) ($in['images'] ?? []), static fn($v) => is_string($v) && $v !== ''));
        if (count($images) > self::MAX_IMAGES) $errors['images'] = 'Add up to ' . self::MAX_IMAGES . ' images.';
        if ($errors) throw ApiError::validation($errors);
        if (Db::value("SELECT id FROM pm_promo_requests WHERE member_id = ? AND status = 'pending' LIMIT 1", [(int) $m['id']])) {
            throw ApiError::conflict('Your request is already with the support team. You will get the answer here and in the bot.');
        }
        $paths = [];
        try {
            foreach ($images as $i => $dataUrl) $paths[] = Build::storeImage($dataUrl, 'Image ' . ($i + 1) . ': ', self::DIR);
            Db::insert('pm_promo_requests', ['member_id' => (int) $m['id'], 'kind' => $kind, 'name' => $name, 'link' => $link, 'title' => $title,
                'body' => $body, 'button' => $button, 'images' => json_encode($paths), 'communities' => implode(',', $chosen),
                'price_usd' => (float) Cfg::get('promo_post_usd'), 'status' => 'pending', 'created_at' => Day::utcNow()]);
        } catch (Throwable $e) {
            foreach ($paths as $p) @unlink(WAIZ_ROOT . '/' . $p);   // nothing half-saved stays on disk
            throw $e;
        }
        Log::event('member:' . (int) $m['id'], 'promo.request', 'member:' . (int) $m['id'], ['kind' => $kind, 'posts' => count($chosen), 'images' => count($paths)]);
        return self::state($m);
    }

    /** Dashboard › Promoters › Promotions. */
    public static function adminList(string $status = 'pending'): array
    {
        $where = in_array($status, ['pending', 'approved', 'declined'], true) ? 'WHERE p.status = ' . Db::pdo()->quote($status) : '';
        $rows = Db::all("SELECT p.*, m.first_name, m.last_name, m.tg_username, m.telegram_id, m.country
                           FROM pm_promo_requests p JOIN pm_members m ON m.id = p.member_id {$where} ORDER BY p.id DESC LIMIT 200");
        return array_map(static function (array $r): array {
            $keys = self::communities((string) $r['communities']);
            return ['id' => (int) $r['id'], 'member_id' => (int) $r['member_id'],
                'name_member' => trim((string) $r['first_name'] . ' ' . (string) $r['last_name']) ?: 'Member', 'tg_username' => (string) $r['tg_username'],
                'telegram_id' => (string) $r['telegram_id'], 'country' => (string) $r['country'],
                'kind' => (string) $r['kind'], 'name' => (string) $r['name'], 'link' => (string) $r['link'], 'title' => (string) $r['title'],
                'body' => (string) $r['body'], 'button' => (string) $r['button'],
                'communities' => array_map(static fn(string $k): string => self::COMMUNITIES[$k]['name'] . ' (' . self::COMMUNITIES[$k]['handle'] . ')', $keys),
                'posts' => count($keys), 'price_usd' => (float) $r['price_usd'], 'estimate_usd' => round(count($keys) * (float) $r['price_usd'], 2),
                'images' => array_map(static fn(string $p): string => '../' . $p, self::paths((string) $r['images'])),
                'status' => (string) $r['status'], 'contact' => (string) $r['contact'], 'note' => (string) $r['note'], 'actor' => (string) $r['actor'],
                'at' => (string) $r['created_at'], 'decided_at' => $r['decided_at'] ? (string) $r['decided_at'] : null];
        }, $rows);
    }

    /** Approve (with the Telegram contact who takes the payment and schedules the posts) or decline (with a note). The bot
     *  tells the member. Decided once: a second decision on the same request is refused. */
    public static function decide(int $id, string $decision, string $contact, string $note, string $actor): array
    {
        if (!in_array($decision, ['approve', 'decline'], true)) throw ApiError::validation(['decision' => 'Choose approve or decline.']);
        $r = Db::one('SELECT * FROM pm_promo_requests WHERE id = ?', [$id]);
        if (!$r) throw ApiError::notFound('That request');
        $note = mb_substr(trim(preg_replace('/\s+/u', ' ', $note) ?? ''), 0, 500);
        $contact = trim($contact);
        if ($decision === 'approve') {
            $u = ltrim($contact, '@');
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/D', $u)) throw ApiError::validation(['contact' => 'Enter the Telegram username to contact, like @waizearn.']);
            $contact = '@' . $u;
        } else {
            $contact = '';
        }
        $status = $decision === 'approve' ? 'approved' : 'declined';
        $done = Db::run("UPDATE pm_promo_requests SET status = ?, contact = ?, note = ?, actor = ?, decided_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'pending'",
            [$status, $contact, $note, mb_substr($actor, 0, 64), $id])->rowCount();
        if ($done !== 1) throw ApiError::conflict('This request was already decided.');
        Log::event($actor, 'promo.' . $status, 'member:' . (int) $r['member_id'], ['request' => $id, 'contact' => $contact]);
        $m = Members::byId((int) $r['member_id']);
        Bot::notify($m, $decision === 'approve' ? 'promo_approved' : 'promo_declined', ['contact' => $contact, 'note' => $note, 'name' => (string) $r['name']], 'promo:' . $id . ':' . $status);
        return ['ok' => true, 'status' => $status, 'contact' => $contact];
    }

    public static function pendingCount(): int
    {
        try { return (int) Db::value("SELECT COUNT(*) FROM pm_promo_requests WHERE status = 'pending'"); }
        catch (Throwable $e) { return 0; }
    }

    /** A link a post's button can open: https://, a real host, no spaces, at most 500 characters. */
    public static function validLink(string $link): bool
    {
        if ($link === '' || strlen($link) > 500 || preg_match('/\s/', $link)) return false;
        if (!preg_match('#^https://#i', $link) || filter_var($link, FILTER_VALIDATE_URL) === false) return false;
        $host = (string) parse_url($link, PHP_URL_HOST);
        return $host !== '' && str_contains($host, '.') && !preg_match('/^(localhost|127\.|10\.|192\.168\.)/i', $host);
    }

    /** The stored community keys, in the offer's order. */
    private static function communities(string $csv): array
    {
        return array_values(array_intersect(array_keys(self::COMMUNITIES), explode(',', $csv)));
    }

    /** Stored image paths of a request — only paths of exactly the shape this class writes. */
    private static function paths(string $json): array
    {
        $out = [];
        foreach ((array) (json_decode($json, true) ?: []) as $p) {
            if (is_string($p) && preg_match('#^uploads/pm-promo/pm-[a-f0-9]{32}\.(png|jpg|webp)$#D', $p) && is_file(WAIZ_ROOT . '/' . $p)) $out[] = $p;
        }
        return $out;
    }
}
