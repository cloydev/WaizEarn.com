<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use Throwable;
use Waiz\Promoters\Lib\ApiError;
use Waiz\Promoters\Lib\Db;

/**
 * Build your own app/game (owner, 2026-11-24).
 *
 * In Settings (the member's profile) a member opens "$100 · Build your own app/game": the offer (US$100, a US$50 down
 * payment to start; the app or game earns from AdsGram, RichAds and Monetag ads, paid every 15–30 days all year), then
 * sends a message describing the idea with up to four optional photos. The request lands in Dashboard › Promoters ›
 * App requests, where the team approves it and gives the Telegram contact (@username) who builds it — or declines it
 * with a note. The member sees the answer in the app and the bot tells them.
 *
 * Photos: every image is checked from its bytes (PNG, JPG or WebP of a sane size) and saved under uploads/pm-build/
 * with an unguessable name; only paths of exactly that shape are ever read back from the database.
 */
final class Build
{
    public const PRICE_USD = 100;
    public const DOWN_USD = 50;
    public const MAX_IMAGES = 4;
    public const MAX_IMAGE_BYTES = 2500000;
    /** One request carries the message and up to four compressed photos as data URLs. */
    public const MAX_REQUEST_BYTES = 6000000;
    private const DIR = 'uploads/pm-build';

    /** The member's view: the offer and their latest requests with the team's answer. */
    public static function state(array $m): array
    {
        $rows = Db::all('SELECT id, message, images, status, contact, note, created_at, decided_at FROM pm_build_requests
                          WHERE member_id = ? ORDER BY id DESC LIMIT 5', [(int) $m['id']]);
        $list = array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'message' => (string) $r['message'], 'images' => count(self::paths((string) $r['images'])),
            'status' => (string) $r['status'], 'contact' => (string) $r['contact'], 'note' => (string) $r['note'],
            'at' => (string) $r['created_at'], 'decided_at' => $r['decided_at'] ? (string) $r['decided_at'] : null,
        ], $rows);
        $pending = false;
        foreach ($list as $r) if ($r['status'] === 'pending') { $pending = true; break; }
        return ['price_usd' => self::PRICE_USD, 'down_usd' => self::DOWN_USD, 'max_images' => self::MAX_IMAGES,
                'can_send' => !$pending, 'requests' => $list];
    }

    /** Send a request: the idea (10–2,000 characters) and up to four optional photos (data URLs). One open request at a time. */
    public static function send(array $m, string $message, array $images): array
    {
        $message = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $message)) ?? '');
        $message = preg_replace("/\n{3,}/", "\n\n", $message) ?? $message;
        if (mb_strlen($message) < 10) throw ApiError::validation(['message' => 'Describe your app or game idea (at least 10 characters).']);
        if (mb_strlen($message) > 2000) throw ApiError::validation(['message' => 'Keep the message under 2,000 characters.']);
        $images = array_values(array_filter($images, static fn($v) => is_string($v) && $v !== ''));
        if (count($images) > self::MAX_IMAGES) throw ApiError::validation(['images' => 'Add up to ' . self::MAX_IMAGES . ' photos.']);
        if (Db::value("SELECT id FROM pm_build_requests WHERE member_id = ? AND status = 'pending' LIMIT 1", [(int) $m['id']])) {
            throw ApiError::conflict('Your request is already with the team. You will get an answer here and in the bot.');
        }
        $paths = [];
        try {
            foreach ($images as $i => $dataUrl) $paths[] = self::storeImage($dataUrl, 'Photo ' . ($i + 1) . ': ');
            Db::insert('pm_build_requests', ['member_id' => (int) $m['id'], 'message' => $message, 'images' => json_encode($paths),
                'status' => 'pending', 'created_at' => Day::utcNow()]);
        } catch (Throwable $e) {
            foreach ($paths as $p) @unlink(WAIZ_ROOT . '/' . $p);   // nothing half-saved stays on disk
            throw $e;
        }
        Log::event('member:' . (int) $m['id'], 'build.request', 'member:' . (int) $m['id'], ['images' => count($paths)]);
        return self::state($m);
    }

    /** Dashboard › Promoters › App requests. */
    public static function adminList(string $status = 'pending'): array
    {
        $where = in_array($status, ['pending', 'approved', 'declined'], true) ? 'WHERE b.status = ' . Db::pdo()->quote($status) : '';
        $rows = Db::all("SELECT b.*, m.first_name, m.last_name, m.tg_username, m.telegram_id, m.country
                           FROM pm_build_requests b JOIN pm_members m ON m.id = b.member_id {$where} ORDER BY b.id DESC LIMIT 200");
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'member_id' => (int) $r['member_id'],
            'name' => trim((string) $r['first_name'] . ' ' . (string) $r['last_name']) ?: 'Member', 'tg_username' => (string) $r['tg_username'],
            'telegram_id' => (string) $r['telegram_id'], 'country' => (string) $r['country'], 'message' => (string) $r['message'],
            'images' => array_map(static fn(string $p): string => '../' . $p, self::paths((string) $r['images'])),
            'status' => (string) $r['status'], 'contact' => (string) $r['contact'], 'note' => (string) $r['note'], 'actor' => (string) $r['actor'],
            'at' => (string) $r['created_at'], 'decided_at' => $r['decided_at'] ? (string) $r['decided_at'] : null,
        ], $rows);
    }

    /** Approve (with the Telegram contact who builds it) or decline (with a note). The bot tells the member. */
    public static function decide(int $id, string $decision, string $contact, string $note, string $actor): array
    {
        if (!in_array($decision, ['approve', 'decline'], true)) throw ApiError::validation(['decision' => 'Choose approve or decline.']);
        $r = Db::one('SELECT * FROM pm_build_requests WHERE id = ?', [$id]);
        if (!$r) throw ApiError::notFound('That request');
        $note = mb_substr(trim(preg_replace('/\s+/u', ' ', $note) ?? ''), 0, 500);
        $contact = trim($contact);
        if ($decision === 'approve') {
            // A Telegram username: 5–32 letters, digits or underscores (the leading @ is optional when typed).
            $u = ltrim($contact, '@');
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/D', $u)) throw ApiError::validation(['contact' => 'Enter the Telegram username to contact, like @waizearn.']);
            $contact = '@' . $u;
        } else {
            $contact = '';
        }
        $status = $decision === 'approve' ? 'approved' : 'declined';
        Db::run('UPDATE pm_build_requests SET status = ?, contact = ?, note = ?, actor = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?',
            [$status, $contact, $note, mb_substr($actor, 0, 64), $id]);
        Log::event($actor, 'build.' . $status, 'member:' . (int) $r['member_id'], ['request' => $id, 'contact' => $contact]);
        $m = Members::byId((int) $r['member_id']);
        Bot::notify($m, $decision === 'approve' ? 'build_approved' : 'build_declined', ['contact' => $contact, 'note' => $note], 'build:' . $id . ':' . $status);
        return ['ok' => true, 'status' => $status, 'contact' => $contact];
    }

    public static function pendingCount(): int
    {
        try { return (int) Db::value("SELECT COUNT(*) FROM pm_build_requests WHERE status = 'pending'"); }
        catch (Throwable $e) { return 0; }
    }

    /** Stored photo paths of a request — only paths of exactly the shape this class writes. */
    private static function paths(string $json): array
    {
        $out = [];
        foreach ((array) (json_decode($json, true) ?: []) as $p) {
            if (is_string($p) && preg_match('#^uploads/pm-build/pm-[a-f0-9]{32}\.(png|jpg|webp)$#D', $p) && is_file(WAIZ_ROOT . '/' . $p)) $out[] = $p;
        }
        return $out;
    }

    /** Check one photo from its bytes and save it with an unguessable name (also the invite card's image, InviteCard). */
    public static function storeImage(string $dataUrl, string $label, string $dir = self::DIR): string
    {
        $field = ['images' => $label];
        if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#D', trim($dataUrl), $mm)) {
            throw ApiError::validation(['images' => $field['images'] . 'choose a PNG, JPG or WebP image.']);
        }
        $bytes = base64_decode(str_replace(["\r", "\n"], '', $mm[2]), true);
        if ($bytes === false || $bytes === '') throw ApiError::validation(['images' => $field['images'] . 'the image could not be read. Choose it again.']);
        if (strlen($bytes) > self::MAX_IMAGE_BYTES) throw ApiError::validation(['images' => $field['images'] . 'the image is too large.']);
        $info = @getimagesizefromstring($bytes);
        $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'];
        if (defined('IMAGETYPE_WEBP')) $types[IMAGETYPE_WEBP] = 'webp';
        if (!$info || !isset($types[$info[2]])) throw ApiError::validation(['images' => $field['images'] . 'that file is not a PNG, JPG or WebP image.']);
        if ($info[0] < 40 || $info[1] < 40 || $info[0] > 8000 || $info[1] > 8000) throw ApiError::validation(['images' => $field['images'] . 'use a normal photo or screenshot.']);
        if (function_exists('finfo_buffer')) {
            $mime = (string) @finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $bytes);
            if ($mime !== '' && !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                throw ApiError::validation(['images' => $field['images'] . 'that file is not a PNG, JPG or WebP image.']);
            }
        }
        $abs = WAIZ_ROOT . '/' . $dir;
        if (!is_dir($abs) && !@mkdir($abs, 0755, true) && !is_dir($abs)) throw new ApiError('STORAGE_UNAVAILABLE', 'Photos cannot be saved right now. Try again later.', 503, true);
        if (!is_file($abs . '/index.html')) @file_put_contents($abs . '/index.html', '');
        $name = 'pm-' . bin2hex(random_bytes(16)) . '.' . $types[$info[2]];
        if (@file_put_contents($abs . '/' . $name, $bytes, LOCK_EX) !== strlen($bytes)) {
            @unlink($abs . '/' . $name);
            throw new ApiError('STORAGE_UNAVAILABLE', 'Photos cannot be saved right now. Try again later.', 503, true);
        }
        return $dir . '/' . $name;
    }
}
