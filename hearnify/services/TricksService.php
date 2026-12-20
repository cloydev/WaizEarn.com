<?php
declare(strict_types=1);

/**
 * TRICKS — admin-curated guides, the Learnify feature ported to Hearnify.
 *
 * Same data model, same information architecture, on purpose: one operator
 * writes both, and a Trick that means one thing in Learnify and another in
 * Hearnify is a support ticket waiting to happen. A trick is a post — a title
 * and one line of summary on a compact card, and an ORDERED STACK of content
 * blocks (heading / text / image / video / button) when it opens. A trick can
 * instead be a plain LINK card (card_mode = 'link'), which is how the Telegram
 * channel and other outbound rows are expressed without a second table.
 *
 * `stamp` is the one behaviour worth naming: it is the edit time, not the
 * creation time, so the client red-dots a card that was CHANGED as well as one
 * that is new. A guide that was corrected is worth reading again, and a
 * creation-only marker would never say so.
 *
 * Every read fails open. A guide list that throws must never be the reason the
 * home screen does not paint.
 */
final class TricksService
{
    /** Block types a trick may contain. Anything else is dropped silently. */
    private const BLOCK_TYPES = ['heading', 'text', 'image', 'video', 'button'];

    /** How many cards the list endpoint will ever return. */
    private const MAX_CARDS = 60;
    /** Learnify's cards keep their own ids, offset so they never meet Hearnify's. */
    public const LEARNIFY_OFFSET = 100000000;

    public static function ensureSchema(PDO $db): void
    {
        static $done = false;
        if ($done) return;
        if ($db->inTransaction()) return;   // DDL implicit-commits
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS hf_tricks (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                title VARCHAR(160) NOT NULL DEFAULT '',
                short_desc VARCHAR(300) NOT NULL DEFAULT '',
                blocks LONGTEXT DEFAULT NULL,
                card_mode VARCHAR(16) NOT NULL DEFAULT 'post',
                link_url VARCHAR(500) NOT NULL DEFAULT '',
                active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_hf_tricks_active (active, sort_order, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $done = true;
        } catch (Throwable $e) {
            error_log('Hearnify tricks schema: ' . $e->getMessage());
        }
    }

    /**
     * A link a card may point at: an absolute http(s) URL, or a relative path
     * inside the app. Anything else — javascript:, data:, a mangled paste —
     * becomes an empty string and the card renders without an action.
     */
    public static function href(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';
        if (preg_match('~^https?://~i', $value)) return mb_substr($value, 0, 400);
        if (preg_match('~^[A-Za-z0-9_./?=&#%+-]+$~', $value)) return mb_substr($value, 0, 200);
        return '';
    }

    /**
     * Media a block may show.
     *
     * Hearnify keeps its own uploads under /uploads/, and the operator also
     * writes tricks that reuse an image already published elsewhere, so an
     * absolute https URL is allowed too. A relative path is normalised to
     * root-absolute, because these cards are rendered from more than one depth.
     */
    public static function mediaUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';
        if (preg_match('~^https://~i', $value)) return mb_substr($value, 0, 400);
        if (str_starts_with($value, '/')) return mb_substr($value, 0, 300);
        if (preg_match('~^[A-Za-z0-9_./-]+$~', $value)) return '/' . ltrim(mb_substr($value, 0, 300), '/');
        return '';
    }

    /** Normalise a block stack coming from the dashboard or the database. */
    public static function sanitizeBlocks($blocks): array
    {
        if (is_string($blocks)) $blocks = json_decode($blocks, true);
        if (!is_array($blocks)) return [];
        $out = [];
        foreach ($blocks as $block) {
            if (!is_array($block)) continue;
            $type = (string) ($block['type'] ?? '');
            if (!in_array($type, self::BLOCK_TYPES, true)) continue;
            $clean = ['type' => $type];
            if ($type === 'heading' || $type === 'text') {
                $clean['text'] = mb_substr((string) ($block['text'] ?? ''), 0, $type === 'heading' ? 160 : 4000);
                if (trim($clean['text']) === '') continue;
            } elseif ($type === 'image' || $type === 'video') {
                $clean['src'] = self::mediaUrl((string) ($block['src'] ?? ''));
                if ($clean['src'] === '') continue;
                if ($type === 'video') {
                    $clean['autoplay'] = !empty($block['autoplay']) ? 1 : 0;
                    $clean['loop'] = !empty($block['loop']) ? 1 : 0;
                    $clean['controls'] = array_key_exists('controls', $block) ? (!empty($block['controls']) ? 1 : 0) : 1;
                }
            } else {
                $clean['text'] = mb_substr((string) ($block['text'] ?? 'Open'), 0, 80);
                $clean['href'] = self::href((string) ($block['href'] ?? ''));
            }
            $out[] = $clean;
            if (count($out) >= 40) break;   // a guide, not a book
        }
        return $out;
    }

    /**
     * Active tricks for the app.
     *
     * `stamp` changes whenever the operator edits a trick, so the client can
     * red-dot both brand-new AND updated cards from a value it has already got.
     */
    public static function active(): array
    {
        if (!hfHasDatabase()) return [];
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $rows = $db->query('SELECT id, title, short_desc, blocks, card_mode, link_url, created_at, updated_at
                                  FROM hf_tricks WHERE active = 1
                              ORDER BY sort_order ASC, id DESC LIMIT ' . self::MAX_CARDS)
                       ->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out = [];
            foreach ($rows as $row) {
                $out[] = self::shape($row);
            }
            return array_merge($out, self::learnify());
        } catch (Throwable $e) {
            error_log('Hearnify tricks list: ' . $e->getMessage());
            return self::learnify();
        }
    }

    /**
     * The cards the operator publishes in Learnify's Tricks (waiz_tricks, MAIN
     * database), shown here too (2026-10-03) — one place to write a guide, both
     * apps read it. Read-only and fail-open: without the main database the
     * Hearnify cards still show. Switch: tricks_share_learnify (default on).
     */
    public static function learnify(?int $onlyId = null): array
    {
        if ((int) (hfSettings()['tricks_share_learnify'] ?? 1) !== 1) return [];
        $db = function_exists('waizAdSettingsDb') ? waizAdSettingsDb() : null;
        if (!$db instanceof PDO) return [];
        try {
            $sql = 'SELECT id, title, short_desc, blocks, card_mode, link_url, created_at, updated_at FROM waiz_tricks WHERE active = 1';
            if ($onlyId !== null) {
                $st = $db->prepare($sql . ' AND id = ? LIMIT 1');
                $st->execute([$onlyId]);
            } else {
                $st = $db->query($sql . ' ORDER BY id DESC LIMIT ' . self::MAX_CARDS);
            }
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $card = self::shape($row);
                $card['id'] = self::LEARNIFY_OFFSET + (int) $row['id'];
                $card['source'] = 'learnify';
                // A Learnify-relative link means a Learnify page.
                $fix = static fn(string $h): string => ($h === '' || preg_match('~^(https?:)?//|^/~i', $h)) ? $h : '/learnify/' . ltrim($h, './');
                $card['link_url'] = $fix($card['link_url']);
                foreach ($card['blocks'] as &$b) if (($b['type'] ?? '') === 'button') $b['href'] = $fix((string) $b['href']);
                unset($b);
                $out[] = $card;
            }
            return $out;
        } catch (Throwable $e) {
            // No waiz_tricks table yet (Learnify never published one) is normal.
            if (stripos($e->getMessage(), "doesn't exist") === false) error_log('Hearnify learnify tricks: ' . $e->getMessage());
            return [];
        }
    }

    /** One trick, for the detail sheet. Null when it is gone or switched off. */
    public static function find(int $id): ?array
    {
        if ($id > self::LEARNIFY_OFFSET) return self::learnify($id - self::LEARNIFY_OFFSET)[0] ?? null;
        if ($id <= 0 || !hfHasDatabase()) return null;
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $st = $db->prepare('SELECT id, title, short_desc, blocks, card_mode, link_url, created_at, updated_at
                                  FROM hf_tricks WHERE id = ? AND active = 1 LIMIT 1');
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return $row ? self::shape($row) : null;
        } catch (Throwable $e) {
            error_log('Hearnify trick detail: ' . $e->getMessage());
            return null;
        }
    }

    /** The newest stamp across all active tricks — one number for the red dot. */
    public static function latestStamp(): string
    {
        if (!hfHasDatabase()) return '0';
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $value = $db->query('SELECT MAX(COALESCE(updated_at, created_at)) FROM hf_tricks WHERE active = 1')->fetchColumn();
            $own = (int) (strtotime((string) $value) ?: 0);
            $theirs = array_map(static fn($c) => (int) $c['stamp'], self::learnify());
            return (string) max($own, $theirs ? max($theirs) : 0);
        } catch (Throwable $e) {
            return '0';
        }
    }

    /** One short version of the whole list (ids + stamps) — the Tricks dot's "is there something new". */
    public static function version(): string
    {
        $cards = self::active();
        if (!$cards) return '';
        return substr(hash('sha256', json_encode(array_map(static fn($c) => [$c['id'], $c['stamp']], $cards))), 0, 16);
    }

    private static function shape(array $row): array
    {
        $blocks = json_decode((string) ($row['blocks'] ?? '[]'), true);
        return [
            'id'         => (int) $row['id'],
            'title'      => (string) $row['title'],
            'short_desc' => (string) $row['short_desc'],
            'card_mode'  => ((string) ($row['card_mode'] ?? 'post') === 'link') ? 'link' : 'post',
            'link_url'   => self::href((string) ($row['link_url'] ?? '')),
            'blocks'     => self::sanitizeBlocks(is_array($blocks) ? $blocks : []),
            'stamp'      => (string) (strtotime((string) ($row['updated_at'] ?: $row['created_at'])) ?: 0),
        ];
    }
}
