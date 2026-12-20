<?php
declare(strict_types=1);

/**
 * Waiz Earn reviews (2026-10-21) — one store for the website and the apps.
 *
 *  - Only signed-in accounts with real activity can review; one review per account per scope, enforced by a
 *    UNIQUE key. The author can edit or delete it; edits are stamped.
 *  - Ratings 1–5 with optional text. The summary (count, average, distribution) is computed from the published
 *    reviews only, and the list is newest first with filters for critical (1–2★) and positive (4–5★) reviews.
 *  - Labels say exactly what they verify, and nothing more:
 *      "Telegram account"         the review was written from a Waiz Earn account linked to Telegram;
 *      "Withdrawal sent on record" our own records show at least one withdrawal sent to this account.
 *    Neither is independent verification.
 *  - Moderation can only HIDE a review (with a reason) or RESTORE it — it can never change the stars or the text —
 *    and every action is kept in waiz_review_moderation. Spam, threats, personal data and demonstrably
 *    inauthentic submissions are the only reasons (see the published review policy on the Terms page).
 *  - No device fingerprint and no IP address is stored: identity is the account, not the device.
 *  - The old device-cookie ratings (app_ratings) stay in the database untouched; only those written by a signed-in
 *    account with activity were imported, once. Anonymous ones are no longer shown or counted.
 */

if (!defined('WAIZ_REVIEW_SCOPE')) define('WAIZ_REVIEW_SCOPE', 'waizearn');

if (!function_exists('waizReviewsEnsure')) {

    /**
     * A flag file that says this install's review tables are current, so the hot paths (the apps refresh their
     * balances every minute and settle points back there) skip the DDL and information_schema checks. Keyed by
     * the database name; deleting it, or a cleaned temp folder, only makes the next request check again. '' = none.
     */
    function waizSchemaFlag(PDO $db, string $what): string
    {
        try { $name = (string) $db->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) { return ''; }
        $dir = sys_get_temp_dir();
        if ($dir === '' || !@is_writable($dir)) return '';
        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'waiz-' . $what . '-' . md5(__DIR__ . '|' . $name) . '.flag';
    }

    function waizReviewsEnsure(PDO $db): void
    {
        static $done = false;
        if ($done || $db->inTransaction()) return;
        $flag = waizSchemaFlag($db, 'reviews-schema-v2');
        if ($flag !== '' && is_file($flag)) { $done = true; return; }
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_reviews (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            scope VARCHAR(20) NOT NULL DEFAULT 'waizearn',
            stars TINYINT NOT NULL,
            title VARCHAR(80) NOT NULL DEFAULT '',
            body VARCHAR(600) NOT NULL DEFAULT '',
            display_mode VARCHAR(12) NOT NULL DEFAULT 'masked',
            status VARCHAR(16) NOT NULL DEFAULT 'published',
            moderation_reason VARCHAR(200) NOT NULL DEFAULT '',
            source VARCHAR(16) NOT NULL DEFAULT 'web',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            edited_at DATETIME NULL,
            UNIQUE KEY uniq_review_user_scope (user_id, scope),
            KEY idx_review_list (scope, status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_review_moderation (
            id INT AUTO_INCREMENT PRIMARY KEY,
            review_id INT NOT NULL,
            action VARCHAR(20) NOT NULL,
            reason VARCHAR(200) NOT NULL DEFAULT '',
            actor VARCHAR(80) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY idx_review_mod (review_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Payout reviews (2026-11-04, shared/payout-reviews.php): which app, the masked name taken at writing time
        // (Hearnify and Pald Earn players are not website accounts), the payout that invited it and the points back.
        $have = [];
        foreach ($db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_reviews'")->fetchAll(PDO::FETCH_COLUMN) ?: [] as $c) $have[strtolower((string) $c)] = true;
        foreach ([
            'app' => "ALTER TABLE waiz_reviews ADD COLUMN app VARCHAR(16) NOT NULL DEFAULT '' AFTER scope",
            'author_name' => "ALTER TABLE waiz_reviews ADD COLUMN author_name VARCHAR(40) NOT NULL DEFAULT '' AFTER display_mode",
            'redeem_id' => "ALTER TABLE waiz_reviews ADD COLUMN redeem_id INT NOT NULL DEFAULT 0 AFTER source",
            'points_back' => "ALTER TABLE waiz_reviews ADD COLUMN points_back INT NOT NULL DEFAULT 0 AFTER redeem_id",
        ] as $col => $sql) if (empty($have[$col])) $db->exec($sql);
        $done = true;
        waizReviewsImportLegacy($db);
        if ($flag !== '') @file_put_contents($flag, gmdate('c'));
    }

    /** The site-wide scope covers every app's reviews: website/Learnify accounts plus Hearnify and Pald Earn players. */
    function waizReviewScopes(string $scope): array
    {
        return $scope === WAIZ_REVIEW_SCOPE ? ['waizearn', 'hearnify', 'paldearn'] : [$scope];
    }

    /** Display name of the app a review is about ('' when it is about Waiz Earn in general). */
    function waizReviewAppName(string $app, string $scope): string
    {
        $k = $app !== '' ? $app : ($scope === 'waizearn' ? '' : $scope);
        return ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn'][$k] ?? '';
    }

    /** One-time: legacy app_ratings written by a signed-in account with activity (newest per account). */
    function waizReviewsImportLegacy(PDO $db): void
    {
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_reviews_meta (k VARCHAR(40) PRIMARY KEY, v VARCHAR(190) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            if ($db->query("SELECT v FROM waiz_reviews_meta WHERE k = 'legacy_import'")->fetchColumn()) return;
            $has = (bool) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_ratings'")->fetchColumn();
            $n = 0;
            if ($has) {
                $rows = $db->query("SELECT r.user_id, r.stars, r.title, r.body, r.created_at FROM app_ratings r
                                     JOIN (SELECT user_id, MAX(id) mid FROM app_ratings WHERE user_id IS NOT NULL GROUP BY user_id) x ON x.mid = r.id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $ins = $db->prepare("INSERT IGNORE INTO waiz_reviews (user_id, scope, stars, title, body, status, source, created_at)
                                     VALUES (?, 'waizearn', ?, ?, ?, 'published', 'legacy', ?)");
                foreach ($rows as $r) {
                    $uid = (int) $r['user_id'];
                    if (!waizReviewEligibility($db, $uid)['ok']) continue;
                    $stars = max(1, min(5, (int) $r['stars']));
                    $ins->execute([$uid, $stars, mb_substr(trim((string) $r['title']), 0, 80), mb_substr(trim((string) $r['body']), 0, 600), (string) $r['created_at']]);
                    $n += $ins->rowCount();
                }
            }
            $db->prepare("INSERT INTO waiz_reviews_meta (k, v) VALUES ('legacy_import', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
               ->execute([gmdate('c') . ' imported ' . $n]);
        } catch (Throwable $e) { error_log('waizReviewsImportLegacy: ' . $e->getMessage()); }
    }

    /** Can this account review? A real, active account with at least one earning on record (no staff, no managed accounts). */
    function waizReviewEligibility(PDO $db, int $uid): array
    {
        if ($uid <= 0) return ['ok' => false, 'reason' => 'Sign in to write a review.'];
        try {
            $u = $db->prepare('SELECT * FROM users WHERE id = ?');
            $u->execute([$uid]);
            $row = $u->fetch(PDO::FETCH_ASSOC);
            if (!$row) return ['ok' => false, 'reason' => 'Sign in to write a review.'];
            if ((int) ($row['is_dummy'] ?? 0) === 1 || (int) ($row['is_admin'] ?? 0) === 1
                || in_array(strtolower((string) ($row['dashboard_role'] ?? 'user')), ['admin', 'manager'], true)) {
                return ['ok' => false, 'reason' => 'Staff and managed accounts cannot review.'];
            }
            if (in_array(strtolower((string) ($row['status'] ?? 'active')), ['suspended', 'merged', 'banned', 'deleted'], true)
                || (int) ($row['merged_into'] ?? 0) > 0) {
                return ['ok' => false, 'reason' => 'This account cannot review.'];
            }
            $act = $db->prepare("SELECT 1 FROM points_history WHERE user_id = ? AND points > 0 AND COALESCE(status, 'success') NOT IN ('declined', 'pending') LIMIT 1");
            $act->execute([$uid]);
            if (!$act->fetchColumn()) {
                $wd = $db->prepare('SELECT 1 FROM redeem_transactions WHERE user_id = ? LIMIT 1');
                $wd->execute([$uid]);
                if (!$wd->fetchColumn()) return ['ok' => false, 'reason' => 'Reviews open after your first reward in an app.'];
            }
            return ['ok' => true, 'reason' => ''];
        } catch (Throwable $e) {
            return ['ok' => false, 'reason' => 'Reviews are not available right now.'];
        }
    }

    /** Text as stored: plain, single-spaced, and without phone numbers, emails or wallet numbers. '' when empty. */
    function waizReviewCleanText(string $raw, int $max): array
    {
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '');
        if (mb_strlen($t) > $max) return ['ok' => false, 'msg' => 'Please keep it under ' . $max . ' characters.'];
        if ($t !== '' && (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $t) || preg_match('/(?:\d[\s-]?){9,}/', $t))) {
            return ['ok' => false, 'msg' => 'Please leave out phone numbers, email addresses and wallet numbers — reviews are public.'];
        }
        return ['ok' => true, 'text' => $t];
    }

    function waizReviewMine(PDO $db, int $uid, string $scope = WAIZ_REVIEW_SCOPE): ?array
    {
        waizReviewsEnsure($db);
        $st = $db->prepare("SELECT id, stars, title, body, display_mode, status, moderation_reason, created_at, edited_at FROM waiz_reviews WHERE user_id = ? AND scope = ? AND status <> 'deleted'");
        $st->execute([$uid, $scope]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    function waizReviewSave(PDO $db, int $uid, int $stars, string $title, string $body, string $display = 'masked', string $source = 'web', string $scope = WAIZ_REVIEW_SCOPE): array
    {
        waizReviewsEnsure($db);
        $el = waizReviewEligibility($db, $uid);
        if (!$el['ok']) return ['ok' => false, 'msg' => $el['reason']];
        if ($stars < 1 || $stars > 5) return ['ok' => false, 'msg' => 'Choose 1 to 5 stars.'];
        $t = waizReviewCleanText($title, 80); if (!$t['ok']) return $t;
        $b = waizReviewCleanText($body, 600); if (!$b['ok']) return $b;
        $display = $display === 'anonymous' ? 'anonymous' : 'masked';
        $mine = waizReviewMine($db, $uid, $scope);
        if ($mine && $mine['status'] === 'hidden') {
            return ['ok' => false, 'msg' => 'This review was hidden by moderation (' . $mine['moderation_reason'] . '). Contact support if you disagree.'];
        }
        $existing = $db->prepare('SELECT id, status, edited_at, TIMESTAMPDIFF(SECOND, COALESCE(edited_at, updated_at, created_at), NOW()) since_write FROM waiz_reviews WHERE user_id = ? AND scope = ?');
        $existing->execute([$uid, $scope]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if ($row['since_write'] !== null && (int) $row['since_write'] < 60) return ['ok' => false, 'msg' => 'Please wait a minute before changing your review again.'];
            $db->prepare("UPDATE waiz_reviews SET stars = ?, title = ?, body = ?, display_mode = ?, status = 'published', source = ?, updated_at = NOW(), edited_at = NOW() WHERE id = ?")
               ->execute([$stars, $t['text'], $b['text'], $display, $source, (int) $row['id']]);
            $db->prepare("INSERT INTO waiz_review_moderation (review_id, action, reason, actor, created_at) VALUES (?, ?, '', 'author', NOW())")
               ->execute([(int) $row['id'], $row['status'] === 'deleted' ? 'author_republish' : 'author_edit']);
            return ['ok' => true, 'msg' => 'Your review was updated.', 'review' => waizReviewMine($db, $uid, $scope)];
        }
        $db->prepare("INSERT INTO waiz_reviews (user_id, scope, stars, title, body, display_mode, status, source, created_at) VALUES (?, ?, ?, ?, ?, ?, 'published', ?, NOW())")
           ->execute([$uid, $scope, $stars, $t['text'], $b['text'], $display, $source]);
        return ['ok' => true, 'msg' => 'Thank you — your review is published.', 'review' => waizReviewMine($db, $uid, $scope)];
    }

    function waizReviewDelete(PDO $db, int $uid, string $scope = WAIZ_REVIEW_SCOPE): array
    {
        waizReviewsEnsure($db);
        $st = $db->prepare("SELECT id FROM waiz_reviews WHERE user_id = ? AND scope = ? AND status <> 'deleted'");
        $st->execute([$uid, $scope]);
        $id = (int) $st->fetchColumn();
        if (!$id) return ['ok' => false, 'msg' => 'You have no review to delete.'];
        $db->prepare("UPDATE waiz_reviews SET status = 'deleted', updated_at = NOW() WHERE id = ?")->execute([$id]);
        $db->prepare("INSERT INTO waiz_review_moderation (review_id, action, reason, actor, created_at) VALUES (?, 'author_delete', '', 'author', NOW())")->execute([$id]);
        return ['ok' => true, 'msg' => 'Your review was deleted.'];
    }

    function waizReviewsSummary(PDO $db, string $scope = WAIZ_REVIEW_SCOPE): array
    {
        // 'ok' (2026-11-04): false when the query failed, so a page can say "could not load" instead of
        // presenting a failure as "no reviews yet". Callers that ignore the key are unaffected.
        $out = ['count' => 0, 'average' => null, 'dist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0], 'ok' => false];
        try {
            waizReviewsEnsure($db);
            $scopes = waizReviewScopes($scope);
            $st = $db->prepare("SELECT stars, COUNT(*) c FROM waiz_reviews WHERE scope IN (" . implode(',', array_fill(0, count($scopes), '?')) . ") AND status = 'published' GROUP BY stars");
            $st->execute($scopes);
            $sum = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $s = (int) $r['stars']; if ($s < 1 || $s > 5) continue;
                $out['dist'][$s] = (int) $r['c']; $out['count'] += (int) $r['c']; $sum += $s * (int) $r['c'];
            }
            if ($out['count'] > 0) $out['average'] = round($sum / $out['count'], 2);
            $out['ok'] = true;
        } catch (Throwable $e) { error_log('waizReviewsSummary: ' . $e->getMessage()); }
        return $out;
    }

    /**
     * Published reviews, newest first. $filter: all | critical (1–2★) | mixed (3★) | positive (4–5★) | 1..5.
     * Names are masked (j******a) or "Anonymous player" by the author's choice; labels as described above.
     */
    function waizReviewsList(PDO $db, string $filter = 'all', int $limit = 20, int $offset = 0, string $scope = WAIZ_REVIEW_SCOPE): array
    {
        try {
            waizReviewsEnsure($db);
            $scopes = waizReviewScopes($scope);
            $where = 'r.scope IN (' . implode(',', array_fill(0, count($scopes), '?')) . ") AND r.status = 'published'"; $args = $scopes;
            if ($filter === 'critical') $where .= ' AND r.stars <= 2';
            elseif ($filter === 'mixed') $where .= ' AND r.stars = 3';
            elseif ($filter === 'positive') $where .= ' AND r.stars >= 4';
            elseif (preg_match('/^[1-5]$/', $filter)) { $where .= ' AND r.stars = ?'; $args[] = (int) $filter; }
            $limit = max(1, min(50, $limit)); $offset = max(0, $offset);
            $tg = [];
            foreach (['telegram_id', 'tg_user_id'] as $c) {
                $q = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?");
                $q->execute([$c]); if ($q->fetchColumn()) $tg[] = "COALESCE(u.{$c}, 0) <> 0";
            }
            $tgSql = $tg ? '(' . implode(' OR ', $tg) . ')' : '0';
            $st = $db->prepare("SELECT r.id, r.stars, r.title, r.body, r.display_mode, r.created_at, r.edited_at, r.source, r.scope, r.app, r.author_name, r.points_back,
                                       COALESCE(u.username, '') username, (r.scope <> 'waizearn' OR {$tgSql}) tg,
                                       (r.redeem_id > 0 OR (r.scope = 'waizearn' AND EXISTS (SELECT 1 FROM redeem_transactions rt WHERE rt.user_id = r.user_id
                                               AND LOWER(COALESCE(rt.status,'')) IN ('success','approved','paid','completed')))) sent
                                  FROM waiz_reviews r LEFT JOIN users u ON u.id = r.user_id AND r.scope = 'waizearn'
                                 WHERE {$where} ORDER BY r.created_at DESC, r.id DESC LIMIT {$limit} OFFSET {$offset}");
            $st->execute($args);
            require_once __DIR__ . '/public-names.php';
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $labels = [];
                if ((int) $r['tg']) $labels[] = 'Telegram account';
                if ((int) $r['sent']) $labels[] = 'Withdrawal sent on record';
                if ((int) $r['points_back'] > 0) $labels[] = 'Points back';
                $name = 'Anonymous player';
                if ($r['display_mode'] !== 'anonymous') {
                    if ((string) $r['author_name'] !== '') $name = (string) $r['author_name'];
                    elseif ($r['username'] !== '') $name = waizMaskPublicName((string) $r['username']);
                }
                $out[] = [
                    'id' => (int) $r['id'], 'stars' => (int) $r['stars'], 'title' => (string) $r['title'], 'body' => (string) $r['body'],
                    'name' => $name, 'app' => waizReviewAppName((string) $r['app'], (string) $r['scope']),
                    'date' => substr((string) $r['created_at'], 0, 10), 'edited' => $r['edited_at'] !== null, 'labels' => $labels,
                ];
            }
            return $out;
        } catch (Throwable $e) {
            error_log('waizReviewsList: ' . $e->getMessage());
            return [];
        }
    }

    /** The meaning of each label, shown next to the list. */
    function waizReviewLabelsLegend(): array
    {
        return [
            'Telegram account' => 'Written from a Waiz Earn account linked to Telegram.',
            'Withdrawal sent on record' => 'Our own records show at least one withdrawal sent to this account. This is not independent verification.',
            'Points back' => 'The author received the amount stated in their payout review offer in the app\'s Points. Points back are given for any rating, from 1 to 5 stars, once per player per app.',
        ];
    }

    /** Dashboard list: every review in a status (published | hidden | deleted | all), newest first, with its author. */
    function waizReviewsAdminList(PDO $db, string $status = 'all', int $limit = 50, int $offset = 0): array
    {
        waizReviewsEnsure($db);
        $where = '1'; $args = [];
        if (in_array($status, ['published', 'hidden', 'deleted'], true)) { $where = 'r.status = ?'; $args[] = $status; }
        $limit = max(1, min(200, $limit)); $offset = max(0, $offset);
        $st = $db->prepare("SELECT r.id, r.user_id, r.scope, r.app, r.stars, r.title, r.body, r.display_mode, r.status, r.moderation_reason, r.source, r.points_back,
                                   r.created_at, r.edited_at, r.updated_at, COALESCE(NULLIF(r.author_name, ''), u.username, '') username,
                                   (SELECT COUNT(*) FROM waiz_review_moderation m WHERE m.review_id = r.id) actions
                              FROM waiz_reviews r LEFT JOIN users u ON u.id = r.user_id AND r.scope = 'waizearn'
                             WHERE {$where} ORDER BY r.created_at DESC, r.id DESC LIMIT {$limit} OFFSET {$offset}");
        $st->execute($args);
        $counts = ['published' => 0, 'hidden' => 0, 'deleted' => 0];
        foreach ($db->query("SELECT status, COUNT(*) c FROM waiz_reviews GROUP BY status")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            if (isset($counts[$c['status']])) $counts[$c['status']] = (int) $c['c'];
        }
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'counts' => $counts];
    }

    /** Every recorded action on one review (author edits/deletes and moderation), oldest first. */
    function waizReviewHistory(PDO $db, int $reviewId): array
    {
        waizReviewsEnsure($db);
        $st = $db->prepare('SELECT action, reason, actor, created_at FROM waiz_review_moderation WHERE review_id = ? ORDER BY id');
        $st->execute([$reviewId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** Moderation: hide (reason required) or restore. Stars and text are never changed. Every action is logged. */
    function waizReviewModerate(PDO $db, int $reviewId, string $action, string $reason, string $actor): array
    {
        waizReviewsEnsure($db);
        $reason = trim(mb_substr(preg_replace('/\s+/u', ' ', $reason) ?? '', 0, 200));
        if (!in_array($action, ['hide', 'restore'], true)) return ['ok' => false, 'msg' => 'Unknown action.'];
        if ($action === 'hide' && $reason === '') return ['ok' => false, 'msg' => 'A reason is required to hide a review.'];
        $st = $db->prepare('SELECT status FROM waiz_reviews WHERE id = ?');
        $st->execute([$reviewId]);
        $status = $st->fetchColumn();
        if ($status === false) return ['ok' => false, 'msg' => 'Review not found.'];
        if ($status === 'deleted') return ['ok' => false, 'msg' => 'The author deleted this review.'];
        $db->prepare('UPDATE waiz_reviews SET status = ?, moderation_reason = ?, updated_at = NOW() WHERE id = ?')
           ->execute([$action === 'hide' ? 'hidden' : 'published', $action === 'hide' ? $reason : '', $reviewId]);
        $db->prepare('INSERT INTO waiz_review_moderation (review_id, action, reason, actor, created_at) VALUES (?, ?, ?, ?, NOW())')
           ->execute([$reviewId, $action, $reason, mb_substr($actor, 0, 80)]);
        return ['ok' => true, 'msg' => $action === 'hide' ? 'Review hidden.' : 'Review restored.'];
    }
}
