<?php
/**
 * Hearnify in-app announcements — the Inbox feed.
 *
 * ── THE BUG THIS FIXES ────────────────────────────────────────────────────
 * `hf_announcements` was WRITE-ONLY. Three separate dashboard paths inserted
 * into it — the Hearnify announcements page, its API, and the cross-app
 * campaign broadcaster in AnnouncementManagementService — and nothing in the
 * Hearnify app ever read it back. Every announcement ever published to
 * Hearnify went nowhere at all.
 *
 * Meanwhile the Inbox showed exactly ONE thing: the popup-canvas layout, baked
 * into the page at load time through HEARNIFY_BOOT.popup. No history, no second
 * item, no read state, and publishing a new one silently replaced the last.
 *
 * This service joins the two ends together. The Inbox now reads
 * `hf_announcements` — the table the dashboard has been filling all along —
 * as a proper feed: newest first, each post flagged read or unread for this
 * listener, honouring the `starts_at` / `ends_at` schedule the dashboard
 * already collects but nothing ever enforced.
 *
 * ── WHY NOT A NEW TABLE ───────────────────────────────────────────────────
 * Adding `hf_inapp_posts` would have made a FOURTH announcement mechanism in
 * one app and left the existing dashboard page still writing into the void.
 * The richer fields (image, button, badge, pinned) are added to the existing
 * table instead, so old rows keep working and the broadcaster keeps working.
 *
 * The popup canvas is untouched: it is the full-screen takeover, and it is
 * shown pinned at the top of this feed rather than being the whole of it.
 */

declare(strict_types=1);

final class AnnouncementService
{
    private const MAX_FEED = 30;

    /**
     * Add the presentation columns to the existing table, plus the per-listener
     * read marks.
     *
     * ADD COLUMN IF NOT EXISTS keeps this safe to run against an installation
     * that already has them (MySQL 8 / MariaDB 10.2+). The whole thing is
     * wrapped so an older server that lacks the syntax degrades to the plain
     * title/body announcement rather than breaking the Inbox.
     */
    public static function ensureSchema(PDO $db): void
    {
        static $done = false;
        if ($done) return;
        // DDL implicit-commits in MySQL. Never inside a caller's transaction,
        // and only latch the flag once the work actually ran — otherwise one
        // badly-timed call disables the self-heal for the whole request.
        if ($db->inTransaction()) return;
        $done = true;
        try {
            $db->exec("ALTER TABLE hf_announcements
                ADD COLUMN IF NOT EXISTS image_url VARCHAR(255) NULL,
                ADD COLUMN IF NOT EXISTS button_label VARCHAR(60) NULL,
                ADD COLUMN IF NOT EXISTS button_url VARCHAR(255) NULL,
                ADD COLUMN IF NOT EXISTS badge VARCHAR(24) NOT NULL DEFAULT 'NEWS',
                ADD COLUMN IF NOT EXISTS pinned TINYINT(1) NOT NULL DEFAULT 0");
        } catch (Throwable $e) { /* older server: plain announcements still work */ }
        try {
            // Read marks live in their own table rather than the session,
            // because the Telegram WebView drops cookies often enough that a
            // session-based "read" flag would keep resurrecting the red dot.
            $db->exec("CREATE TABLE IF NOT EXISTS hf_announcement_reads (
                user_id BIGINT UNSIGNED NOT NULL,
                announcement_id BIGINT UNSIGNED NOT NULL,
                read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, announcement_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Throwable $e) { error_log('AnnouncementService schema: ' . $e->getMessage()); }
    }

    /**
     * A post is live when it is enabled AND inside its schedule window.
     * `starts_at` in the future hides it; `ends_at` in the past retires it.
     * The dashboard has always collected both dates — this is the first thing
     * that actually honours them.
     */
    private const LIVE_WHERE = "a.enabled = 1
        AND (a.starts_at IS NULL OR a.starts_at <= NOW())
        AND (a.ends_at   IS NULL OR a.ends_at   >  NOW())";

    /** Columns that only exist after ensureSchema() succeeded. */
    private static function hasRichColumns(PDO $db): bool
    {
        static $has = null;
        if ($has !== null) return $has;
        try {
            $db->query('SELECT badge FROM hf_announcements LIMIT 0');
            $has = true;
        } catch (Throwable $e) { $has = false; }
        return $has;
    }

    /** The listener's feed: live posts, pinned first, newest first. */
    public static function feed(array $user): array
    {
        $out = ['posts' => [], 'unread' => 0];
        if (!hfHasDatabase()) return $out;
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $rich = self::hasRichColumns($db);
            $cols = $rich
                ? 'a.image_url, a.button_label, a.button_url, a.badge, a.pinned'
                : "NULL AS image_url, NULL AS button_label, NULL AS button_url, 'NEWS' AS badge, 0 AS pinned";
            $order = $rich ? 'a.pinned DESC, a.id DESC' : 'a.id DESC';
            $st = $db->prepare(
                "SELECT a.id, a.title, a.body, a.created_at, {$cols},
                        (r.announcement_id IS NOT NULL) AS is_read
                   FROM hf_announcements a
                   LEFT JOIN hf_announcement_reads r
                          ON r.announcement_id = a.id AND r.user_id = ?
                  WHERE " . self::LIVE_WHERE . "
                  ORDER BY {$order}
                  LIMIT " . self::MAX_FEED);
            $st->execute([(int) $user['id']]);
            $unread = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $read = (int) $row['is_read'] === 1;
                if (!$read) $unread++;
                $out['posts'][] = [
                    'id'           => (int) $row['id'],
                    'title'        => (string) $row['title'],
                    'body'         => (string) ($row['body'] ?? ''),
                    'image_url'    => (string) ($row['image_url'] ?? ''),
                    'button_label' => (string) ($row['button_label'] ?? ''),
                    'button_url'   => (string) ($row['button_url'] ?? ''),
                    'badge'        => (string) ($row['badge'] ?? 'NEWS'),
                    'pinned'       => (int) ($row['pinned'] ?? 0) === 1,
                    'created_at'   => (string) $row['created_at'],
                    'read'         => $read,
                ];
            }
            $out['unread'] = $unread;
        } catch (Throwable $e) {
            error_log('AnnouncementService::feed ' . $e->getMessage());
        }
        return $out;
    }

    /** How many live posts this listener has not opened yet. Never throws. */
    public static function unreadCount(array $user): int
    {
        if (!hfHasDatabase()) return 0;
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $st = $db->prepare(
                "SELECT COUNT(*) FROM hf_announcements a
                  LEFT JOIN hf_announcement_reads r
                         ON r.announcement_id = a.id AND r.user_id = ?
                 WHERE " . self::LIVE_WHERE . " AND r.announcement_id IS NULL");
            $st->execute([(int) $user['id']]);
            return (int) $st->fetchColumn();
        } catch (Throwable $e) {
            error_log('AnnouncementService::unreadCount ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Mark posts read. With no ids, marks the whole live feed — which is what
     * opening the Inbox means.
     */
    public static function markRead(array $user, array $ids = []): array
    {
        if (!hfHasDatabase()) return ['unread' => 0];
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $uid = (int) $user['id'];
            if ($ids) {
                $clean = array_values(array_filter(array_map('intval', $ids), static fn($n) => $n > 0));
                if (!$clean) return ['unread' => self::unreadCount($user)];
                $marks = implode(',', array_fill(0, count($clean), '(?,?)'));
                $args = [];
                foreach ($clean as $id) { $args[] = $uid; $args[] = $id; }
                $db->prepare("INSERT IGNORE INTO hf_announcement_reads (user_id, announcement_id) VALUES {$marks}")
                   ->execute($args);
            } else {
                $db->prepare(
                    "INSERT IGNORE INTO hf_announcement_reads (user_id, announcement_id)
                     SELECT ?, a.id FROM hf_announcements a WHERE " . self::LIVE_WHERE)
                   ->execute([$uid]);
            }
        } catch (Throwable $e) {
            error_log('AnnouncementService::markRead ' . $e->getMessage());
        }
        return ['unread' => self::unreadCount($user)];
    }

    // ------------------------------------------------------------- dashboard

    /** Every announcement, live or not, with how many listeners opened it. */
    public static function adminList(): array
    {
        if (!hfHasDatabase()) return [];
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            return $db->query(
                "SELECT a.*, (SELECT COUNT(*) FROM hf_announcement_reads r WHERE r.announcement_id = a.id) AS `reads`
                   FROM hf_announcements a ORDER BY a.id DESC LIMIT 200")
                ->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('AnnouncementService::adminList ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Create or update one announcement, including the presentation fields the
     * older dashboard form does not send. Returns its id.
     */
    public static function adminSave(array $in): int
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $id    = (int) ($in['id'] ?? 0);
        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '') throw new DomainException('ANNOUNCEMENT_TITLE_REQUIRED');

        $when = static function (mixed $v): ?string {
            $v = trim((string) $v);
            if ($v === '') return null;
            $ts = strtotime($v);
            return $ts === false ? null : date('Y-m-d H:i:s', $ts);
        };
        $starts = $when($in['starts_at'] ?? '');
        $ends   = $when($in['ends_at'] ?? '');
        if ($starts && $ends && $ends <= $starts) throw new DomainException('ANNOUNCEMENT_BAD_WINDOW');

        $rich = self::hasRichColumns($db);
        $args = [
            mb_substr($title, 0, 160),
            mb_substr((string) ($in['body'] ?? ''), 0, 4000),
            !empty($in['enabled']) ? 1 : 0,
            $starts,
            $ends,
        ];
        $set = 'title=?, body=?, enabled=?, starts_at=?, ends_at=?';
        $ins = '(title, body, enabled, starts_at, ends_at';
        $val = '(?,?,?,?,?';
        if ($rich) {
            $set .= ', image_url=?, button_label=?, button_url=?, badge=?, pinned=?';
            $ins .= ', image_url, button_label, button_url, badge, pinned';
            $val .= ',?,?,?,?,?';
            array_push($args,
                mb_substr((string) ($in['image_url'] ?? ''), 0, 255) ?: null,
                mb_substr((string) ($in['button_label'] ?? ''), 0, 60) ?: null,
                mb_substr((string) ($in['button_url'] ?? ''), 0, 255) ?: null,
                mb_substr((string) ($in['badge'] ?? 'NEWS'), 0, 24) ?: 'NEWS',
                !empty($in['pinned']) ? 1 : 0);
        }
        if ($id > 0) {
            $args[] = $id;
            $db->prepare("UPDATE hf_announcements SET {$set} WHERE id=?")->execute($args);
            return $id;
        }
        $db->prepare("INSERT INTO hf_announcements {$ins}, created_at) VALUES {$val}, NOW())")->execute($args);
        return (int) $db->lastInsertId();
    }

    /**
     * Delete an announcement and its read marks.
     *
     * The read marks go too: leaving them behind would let a NEW announcement
     * reuse the deleted id (AUTO_INCREMENT does reuse after a server restart)
     * and show as already-read to everyone who had opened the old one.
     */
    public static function adminDelete(int $id): bool
    {
        if ($id <= 0) return false;
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $db->prepare('DELETE FROM hf_announcement_reads WHERE announcement_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM hf_announcements WHERE id = ?')->execute([$id]);
        return true;
    }
}
