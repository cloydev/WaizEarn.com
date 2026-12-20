<?php
declare(strict_types=1);

/**
 * Payout reviews with points back (2026-11-04, operator request).
 *
 * When Learnify, Hearnify or Pald Earn approves or pays a withdrawal, the private Telegram receipt carries a
 * "Rate & review · points back" button. It opens review.php with a signed link that names the app, the player
 * and the payout. The player rates the app (1–5 stars, optional text) and gets 3% of their approved payouts back in the
 * app's own Points, once per player per app.
 *
 * Rules that keep this honest (FTC 16 CFR 465 and our published review policy):
 *  - Points back are given for ANY honest rating, 1 to 5 stars. The reward never depends on what the review says.
 *  - Every such review carries a public "Points back" label, explained in the legend on reviews.php.
 *  - Reviews go into the same store as every other review (shared/reviews.php): one per player per app scope,
 *    published as written, editable and deletable by the author, hidden by moderation only with a reason.
 *  - The link is the only key: it is signed with a secret kept in the database and only ever sent in the
 *    player's private chat. It binds the app, the player and the payout; it cannot be turned into another
 *    player's review or a second claim.
 *
 * Crediting happens inside each app, with that app's own ledger, the next time the player opens it
 * (waizPayoutReviewPending / MarkCredited): Learnify in the same database and transaction, Hearnify and
 * Pald Earn by a unique ledger reference, so a retry can never pay twice.
 *
 * Scopes: Learnify reviews keep the 'waizearn' scope (Learnify accounts are the website's accounts, so a player
 * who already wrote a website review updates it). Hearnify and Pald Earn players live in their own databases,
 * so their reviews use the scopes 'hearnify' and 'paldearn' and carry the masked name taken at writing time.
 */

require_once __DIR__ . '/reviews.php';

if (!defined('WAIZ_REVIEW_POINTS_BACK_PCT')) define('WAIZ_REVIEW_POINTS_BACK_PCT', 3.0);

if (!function_exists('waizPayoutReviewApps')) {

    /** The three apps whose payouts invite a review: scope, display name, points name, registry slug. */
    function waizPayoutReviewApps(): array
    {
        return [
            'learnify' => ['scope' => 'waizearn', 'name' => 'Learnify', 'points' => 'Points'],
            'hearnify' => ['scope' => 'hearnify', 'name' => 'Hearnify', 'points' => 'Points'],
            'paldearn' => ['scope' => 'paldearn', 'name' => 'Pald Earn', 'points' => 'Points'],
        ];
    }

    /** Queue keys and slugs ('waiz', 'hear', 'pald', full slugs) → 'learnify' | 'hearnify' | 'paldearn' | ''. */
    function waizPayoutReviewAppKey(string $app): string
    {
        return ['waiz' => 'learnify', 'learnify' => 'learnify', 'hear' => 'hearnify', 'hearnify' => 'hearnify',
                'pald' => 'paldearn', 'paldearn' => 'paldearn'][strtolower(trim($app))] ?? '';
    }

    /** Columns and tables. DDL implicit-commits, so this never runs inside a transaction. */
    function waizPayoutReviewEnsure(PDO $db): void
    {
        static $done = false;
        if ($done || $db->inTransaction()) return;
        $flag = waizSchemaFlag($db, 'payout-reviews-schema-v1');
        $installed = $flag !== '' && is_file($flag);
        if (!$installed) waizReviewsEnsure($db);
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_review_points_back (
            id INT AUTO_INCREMENT PRIMARY KEY,
            app VARCHAR(16) NOT NULL,
            app_user_id INT NOT NULL,
            review_id INT NOT NULL DEFAULT 0,
            redeem_id INT NOT NULL DEFAULT 0,
            payout_php DECIMAL(12,2) NOT NULL DEFAULT 0,
            pct DECIMAL(5,2) NOT NULL DEFAULT 3.00,
            points INT NOT NULL DEFAULT 0,
            state VARCHAR(12) NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            last_error VARCHAR(200) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            credited_at DATETIME NULL,
            UNIQUE KEY uniq_points_back_user (app, app_user_id),
            KEY idx_points_back_state (app, state)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Existing installations may still have the old 3% default. Updating
        // the default does not alter historical claims; every new claim also
        // stores its signed offer percentage explicitly.
        $pctColumn = $db->query("SHOW COLUMNS FROM waiz_review_points_back LIKE 'pct'")->fetch(PDO::FETCH_ASSOC) ?: [];
        if ((string) ($pctColumn['Default'] ?? '') !== '3.00') {
            $db->exec('ALTER TABLE waiz_review_points_back MODIFY pct DECIMAL(5,2) NOT NULL DEFAULT 3.00');
        }
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_review_invites (
            app VARCHAR(16) NOT NULL,
            app_user_id INT NOT NULL,
            delivery_bot VARCHAR(32) NOT NULL DEFAULT '',
            redeem_id INT NOT NULL DEFAULT 0,
            sent_at DATETIME NOT NULL,
            PRIMARY KEY (app, app_user_id, delivery_bot)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Upgrade installations that already have the once-per-app-user
        // invite key. The bot is part of the delivery identity so a player can
        // receive the app-bot message and the matching WaizEarn hub message,
        // while retries on either route remain idempotent.
        $inviteCols = $db->query('SHOW COLUMNS FROM waiz_review_invites')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!in_array('delivery_bot', $inviteCols, true)) {
            $db->exec("ALTER TABLE waiz_review_invites ADD COLUMN delivery_bot VARCHAR(32) NOT NULL DEFAULT '' AFTER app_user_id");
        }
        $db->exec("UPDATE waiz_review_invites SET delivery_bot = CASE app
                    WHEN 'learnify' THEN 'learnify' WHEN 'hearnify' THEN 'hearnify' WHEN 'paldearn' THEN 'paldearn'
                    ELSE 'learnify' END WHERE delivery_bot = ''");
        $indexes = $db->query('SHOW INDEX FROM waiz_review_invites')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $primary = [];
        foreach ($indexes as $index) if ((string) ($index['Key_name'] ?? '') === 'PRIMARY') $primary[(int) $index['Seq_in_index']] = (string) $index['Column_name'];
        ksort($primary);
        if (array_values($primary) !== ['app', 'app_user_id', 'delivery_bot']) {
            if ($primary) $db->exec('ALTER TABLE waiz_review_invites DROP PRIMARY KEY');
            $db->exec('ALTER TABLE waiz_review_invites ADD PRIMARY KEY (app, app_user_id, delivery_bot)');
        }
        $done = true;
        if ($flag !== '') @file_put_contents($flag, gmdate('c'));
    }

    /** The signing secret: 32 random bytes, created once and kept in the database (never in a page or a log). */
    function waizPayoutReviewKey(PDO $db): string
    {
        static $key = null;
        if ($key !== null) return $key;
        waizPayoutReviewEnsure($db);
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_reviews_meta (k VARCHAR(40) PRIMARY KEY, v VARCHAR(190) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->prepare("INSERT IGNORE INTO waiz_reviews_meta (k, v) VALUES ('payout_review_key', ?)")->execute([bin2hex(random_bytes(32))]);
        $v = (string) $db->query("SELECT v FROM waiz_reviews_meta WHERE k = 'payout_review_key'")->fetchColumn();
        if (strlen($v) < 64) throw new RuntimeException('Review link key unavailable.');
        return $key = $v;
    }

    function waizPayoutReviewB64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    function waizPayoutReviewUnB64(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

    /** A signed token for one player's combined eligible payout total in one app. */
    function waizPayoutReviewToken(PDO $db, string $app, int $uid, int $redeemId, float $php, ?float $pct = null): string
    {
        $app = waizPayoutReviewAppKey($app);
        if ($app === '' || $uid <= 0 || $redeemId <= 0) throw new InvalidArgumentException('Not a reviewable payout.');
        $pct = max(0.0, min(100.0, $pct ?? WAIZ_REVIEW_POINTS_BACK_PCT));
        $body = waizPayoutReviewB64(json_encode(['a' => $app, 'u' => $uid, 'r' => $redeemId, 'p' => (int) round(max(0, $php) * 100),
            'x' => (int) round($pct * 100), 'i' => time()], JSON_UNESCAPED_SLASHES));
        return 'v1.' . $body . '.' . substr(hash_hmac('sha256', 'payout-review|' . $body, waizPayoutReviewKey($db)), 0, 32);
    }

    /** The token's contents, or null when it is malformed or not ours. */
    function waizPayoutReviewParse(PDO $db, string $token): ?array
    {
        if (!preg_match('/^v1\.([A-Za-z0-9_-]{10,400})\.([a-f0-9]{32})$/D', trim($token), $m)) return null;
        $want = substr(hash_hmac('sha256', 'payout-review|' . $m[1], waizPayoutReviewKey($db)), 0, 32);
        if (!hash_equals($want, $m[2])) return null;
        $d = json_decode(waizPayoutReviewUnB64($m[1]), true);
        if (!is_array($d)) return null;
        $app = waizPayoutReviewAppKey((string) ($d['a'] ?? ''));
        $uid = (int) ($d['u'] ?? 0); $rid = (int) ($d['r'] ?? 0);
        if ($app === '' || $uid <= 0 || $rid <= 0) return null;
        // Old signed links omitted the rate. Keep honoring their original 3%
        // offer instead of silently changing the reward after it was sent.
        $pct = array_key_exists('x', $d) ? max(0.0, min(100.0, (int) $d['x'] / 100)) : 3.0;
        return ['app' => $app, 'uid' => $uid, 'redeem_id' => $rid, 'php' => max(0, (int) ($d['p'] ?? 0)) / 100,
                'pct' => $pct, 'issued' => (int) ($d['i'] ?? 0)];
    }

    /** Points per ₱1 for the app, from the hub registry (wh_apps), else 1,000. */
    function waizPayoutReviewPointsPerPeso(PDO $db, string $app): float
    {
        try {
            $q = $db->prepare('SELECT points_per_peso FROM wh_apps WHERE slug = ? LIMIT 1');
            $q->execute([$app]);
            $v = (float) $q->fetchColumn();
            if ($v > 0) return $v;
        } catch (Throwable $e) { /* the registry is optional here */ }
        return 1000.0;
    }

    /** 3% of approved payout value, converted into the app's Points. */
    function waizPayoutReviewPoints(PDO $db, string $app, float $php, ?float $pct = null): int
    {
        $pct = max(0.0, min(100.0, $pct ?? WAIZ_REVIEW_POINTS_BACK_PCT));
        if ($php <= 0 || $pct <= 0) return 0;
        return max(0, (int) round($php * waizPayoutReviewPointsPerPeso($db, $app) * $pct / 100));
    }

    function waizPayoutReviewClaim(PDO $db, string $app, int $uid): ?array
    {
        waizPayoutReviewEnsure($db);
        $q = $db->prepare('SELECT * FROM waiz_review_points_back WHERE app = ? AND app_user_id = ?');
        $q->execute([$app, $uid]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    function waizPayoutReviewMine(PDO $db, string $app, int $uid): ?array
    {
        $apps = waizPayoutReviewApps();
        if (!isset($apps[$app])) return null;
        waizPayoutReviewEnsure($db);
        $st = $db->prepare("SELECT id, stars, title, body, display_mode, status, moderation_reason, created_at, edited_at, points_back FROM waiz_reviews WHERE user_id = ? AND scope = ? AND status <> 'deleted'");
        $st->execute([$uid, $apps[$app]['scope']]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** The site address for links sent in Telegram: the canonical domain on the host, this computer's folder locally. */
    function waizPayoutReviewSiteBase(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '' && preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host)) {
            require_once __DIR__ . '/app-paths.php';
            return 'http://' . $host . waizSiteUrlBase() . '/';
        }
        return 'https://waizearn.com/';
    }

    /**
     * What a receipt offers: ['points' => int, 'url' => string, 'app_name' => string] — or null when this app does
     * not invite reviews, the payout cannot be valued, or the player already used their points back.
     */
    function waizPayoutReviewOffer(PDO $db, string $app, int $uid, int $redeemId, float $php): ?array
    {
        $app = waizPayoutReviewAppKey($app);
        $apps = waizPayoutReviewApps();
        if ($app === '' || $uid <= 0 || $redeemId <= 0 || $php <= 0) return null;
        try {
            if (waizPayoutReviewClaim($db, $app, $uid)) return null;
            $php = round($php, 2);
            $points = waizPayoutReviewPoints($db, $app, $php, WAIZ_REVIEW_POINTS_BACK_PCT);
            if ($points <= 0) return null;
            return ['points' => $points, 'php' => round($php, 2), 'pct' => WAIZ_REVIEW_POINTS_BACK_PCT,
                    'url' => waizPayoutReviewSiteBase() . 'review.php?t=' . rawurlencode(waizPayoutReviewToken($db, $app, $uid, $redeemId, $php, WAIZ_REVIEW_POINTS_BACK_PCT)),
                    'app_name' => $apps[$app]['name'], 'points_name' => $apps[$app]['points']];
        } catch (Throwable $e) {
            error_log('payout review offer: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Save the review a signed link asked for and, the first time, record the points back.
     * $authorName is the player's username in their app (masked here before it is stored).
     */
    function waizPayoutReviewSubmit(PDO $db, array $tok, int $stars, string $title, string $body, string $display, string $authorName): array
    {
        $apps = waizPayoutReviewApps();
        $app = (string) ($tok['app'] ?? '');
        $uid = (int) ($tok['uid'] ?? 0);
        if (!isset($apps[$app]) || $uid <= 0) return ['ok' => false, 'msg' => 'This review link is not valid.'];
        if ($stars < 1 || $stars > 5) return ['ok' => false, 'msg' => 'Choose 1 to 5 stars.', 'field' => 'stars'];
        $t = waizReviewCleanText($title, 80); if (!$t['ok']) return $t + ['field' => 'title'];
        $b = waizReviewCleanText($body, 600); if (!$b['ok']) return $b + ['field' => 'body'];
        $display = $display === 'anonymous' ? 'anonymous' : 'masked';
        waizPayoutReviewEnsure($db);
        require_once __DIR__ . '/public-names.php';
        $masked = trim($authorName) === '' ? '' : mb_substr(waizMaskPublicName($authorName), 0, 40);
        $scope = $apps[$app]['scope'];
        $pct = max(0.0, min(100.0, (float) ($tok['pct'] ?? 3.0)));
        $points = waizPayoutReviewPoints($db, $app, (float) ($tok['php'] ?? 0), $pct);

        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT id, status, moderation_reason, TIMESTAMPDIFF(SECOND, COALESCE(edited_at, updated_at, created_at), NOW()) since_write FROM waiz_reviews WHERE user_id = ? AND scope = ? FOR UPDATE');
            $q->execute([$uid, $scope]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if ($row && $row['status'] === 'hidden') {
                $db->rollBack();
                return ['ok' => false, 'msg' => 'This review was hidden by moderation (' . $row['moderation_reason'] . '). Contact support from the app if you disagree.'];
            }
            if ($row && $row['since_write'] !== null && (int) $row['since_write'] < 60 && $row['status'] !== 'deleted') {
                $db->rollBack();
                return ['ok' => false, 'msg' => 'Please wait a minute before changing your review again.'];
            }
            $c = $db->prepare('SELECT * FROM waiz_review_points_back WHERE app = ? AND app_user_id = ? FOR UPDATE');
            $c->execute([$app, $uid]);
            $claim = $c->fetch(PDO::FETCH_ASSOC) ?: null;
            $newClaim = !$claim && $points > 0;
            if ($row) {
                $reviewId = (int) $row['id'];
                $db->prepare("UPDATE waiz_reviews SET stars = ?, title = ?, body = ?, display_mode = ?, status = 'published', source = 'payout', app = ?, author_name = ?, redeem_id = IF(redeem_id = 0, ?, redeem_id),
                              points_back = IF(? > 0, ?, points_back), updated_at = NOW(), edited_at = NOW() WHERE id = ?")
                   ->execute([$stars, $t['text'], $b['text'], $display, $app, $masked, (int) $tok['redeem_id'], $newClaim ? 1 : 0, $points, $reviewId]);
                $db->prepare("INSERT INTO waiz_review_moderation (review_id, action, reason, actor, created_at) VALUES (?, ?, '', 'author', NOW())")
                   ->execute([$reviewId, $row['status'] === 'deleted' ? 'author_republish' : 'author_edit']);
            } else {
                $db->prepare("INSERT INTO waiz_reviews (user_id, scope, app, stars, title, body, display_mode, author_name, status, source, redeem_id, points_back, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'published', 'payout', ?, ?, NOW())")
                   ->execute([$uid, $scope, $app, $stars, $t['text'], $b['text'], $display, $masked, (int) $tok['redeem_id'], $newClaim ? $points : 0]);
                $reviewId = (int) $db->lastInsertId();
            }
            if ($newClaim) {
                $db->prepare("INSERT INTO waiz_review_points_back (app, app_user_id, review_id, redeem_id, payout_php, pct, points, state, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())")
                   ->execute([$app, $uid, $reviewId, (int) $tok['redeem_id'], round((float) $tok['php'], 2), $pct, $points]);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('payout review submit: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Your review could not be saved right now. Nothing was changed — please try again.'];
        }
        $claim = waizPayoutReviewClaim($db, $app, $uid);
        return ['ok' => true, 'new_claim' => $newClaim, 'claim' => $claim, 'review' => waizPayoutReviewMine($db, $app, $uid),
                'msg' => $newClaim ? 'Thank you — your review is published.' : 'Your review was updated.'];
    }

    /** Claims waiting for the app to credit them (normally zero or one). */
    function waizPayoutReviewPending(PDO $db, string $app, int $uid): array
    {
        if ($uid <= 0) return [];
        try {
            waizPayoutReviewEnsure($db);
            $q = $db->prepare("SELECT * FROM waiz_review_points_back WHERE app = ? AND app_user_id = ? AND state IN ('pending','failed') AND attempts < 20");
            $q->execute([waizPayoutReviewAppKey($app), $uid]);
            return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('payout review pending: ' . $e->getMessage());
            return [];
        }
    }

    function waizPayoutReviewMarkCredited(PDO $db, int $claimId): void
    {
        $db->prepare("UPDATE waiz_review_points_back SET state = 'credited', credited_at = COALESCE(credited_at, NOW()), last_error = '' WHERE id = ?")->execute([$claimId]);
    }

    function waizPayoutReviewMarkFailed(PDO $db, int $claimId, string $error): void
    {
        $db->prepare("UPDATE waiz_review_points_back SET state = 'failed', attempts = attempts + 1, last_error = ? WHERE id = ? AND state <> 'credited'")->execute([mb_substr($error, 0, 200), $claimId]);
    }

    /** A short, honest description of the offer for receipts and pages. */
    function waizPayoutReviewOfferText(array $offer): string
    {
        return 'Your approved payouts total ₱' . number_format((float) ($offer['php'] ?? 0), 2) . '. Rate your payout experience honestly: any star rating gets '
            . number_format((int) $offer['points']) . ' ' . $offer['points_name'] . ' back (' . number_format((float) ($offer['pct'] ?? WAIZ_REVIEW_POINTS_BACK_PCT), 2) . '% of that total). Once per player.';
    }

    /** Whether an app database has a table or column; deployed app schemas can be at different migration levels. */
    function waizPayoutReviewSchemaObject(PDO $db, string $table, ?string $column = null): bool
    {
        static $cache = [];
        $key = spl_object_id($db) . ':' . $table . ':' . ($column ?? '');
        if (array_key_exists($key, $cache)) return $cache[$key];
        try {
            if ($column === null) {
                $q = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
                $q->execute([$table]);
            } else {
                $q = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
                $q->execute([$table, $column]);
            }
            return $cache[$key] = (bool) $q->fetchColumn();
        } catch (Throwable $e) { return $cache[$key] = false; }
    }

    /**
     * Sum every currently approved or paid cash payout by app user. Amounts are converted row-wise to PHP before
     * summing, so mixed-currency accounts still receive the configured percentage of their combined approved value. The latest
     * eligible redeem id is retained for the signed link's payout validation.
     */
    function waizPayoutReviewApprovedTotals(PDO $main, string $app, ?int $onlyUid = null): array
    {
        $app = waizPayoutReviewAppKey($app);
        if ($app === '' || ($onlyUid !== null && $onlyUid <= 0)) return [];
        require_once __DIR__ . '/app-dbs.php';
        $raw = [];
        $params = $onlyUid === null ? [] : [$onlyUid];

        try {
            if ($app === 'learnify') {
                $whereUser = $onlyUid === null ? '' : ' AND rt.user_id = ?';
                $currency = waizPayoutReviewSchemaObject($main, 'redeem_transactions', 'currency')
                    ? "COALESCE(NULLIF(rt.currency,''),'PHP')" : "'PHP'";
                $q = $main->prepare("SELECT rt.user_id uid, MAX(rt.id) redeem_id, {$currency} currency, SUM(COALESCE(rt.pesos,0)) amount,
                                            COALESCE(u.username,'') name
                                     FROM redeem_transactions rt LEFT JOIN users u ON u.id=rt.user_id
                                     WHERE LOWER(COALESCE(rt.status,'')) IN ('success','approved','paid','completed'){$whereUser}
                                     GROUP BY rt.user_id, {$currency}, u.username ORDER BY MAX(rt.id) DESC");
                $q->execute($params);
                $raw = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } elseif ($app === 'hearnify') {
                $hf = waizHearnifyPdo();
                if (!$hf) return [];
                $whereUser = $onlyUid === null ? '' : ' AND r.user_id = ?';
                $amount = waizPayoutReviewSchemaObject($hf, 'hf_redemptions', 'net_amount')
                    ? 'COALESCE(NULLIF(r.net_amount,0),r.cash_amount,0)' : 'COALESCE(r.cash_amount,0)';
                $q = $hf->prepare("SELECT r.user_id uid, MAX(r.id) redeem_id, COALESCE(NULLIF(r.currency_code,''),'PHP') currency,
                                          SUM({$amount}) amount, COALESCE(NULLIF(u.username,''),u.first_name,'') name
                                   FROM hf_redemptions r LEFT JOIN hf_users u ON u.id=r.user_id
                                   WHERE LOWER(COALESCE(r.status,'')) IN ('approved','paid','completed','success'){$whereUser}
                                   GROUP BY r.user_id, COALESCE(NULLIF(r.currency_code,''),'PHP'), u.username, u.first_name
                                   ORDER BY MAX(r.id) DESC");
                $q->execute($params);
                $raw = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } else {
                $pe = waizPaldearnPdo();
                if (!$pe) return [];
                $whereUserModern = $onlyUid === null ? '' : ' AND w.user_id = ?';
                $whereUserLegacy = $onlyUid === null ? '' : ' AND r.user_id = ?';
                $hasV2 = waizPayoutReviewSchemaObject($pe, 'pe_withdrawals_v2');
                if ($hasV2) {
                    $cashOnly = waizPayoutReviewSchemaObject($pe, 'pe_withdrawals_v2', 'kind')
                        ? " AND w.kind='cash'"
                        : (waizPayoutReviewSchemaObject($pe, 'pe_withdrawals_v2', 'item_json') ? ' AND w.item_json IS NULL' : '');
                    $q = $pe->prepare("SELECT w.user_id uid, MAX(COALESCE(w.redeem_id,w.id)) redeem_id,
                                              COALESCE(NULLIF(w.currency,''),'PHP') currency,
                                              SUM(COALESCE(w.payout_minor,0))/100 amount, COALESCE(u.username,'') name
                                       FROM pe_withdrawals_v2 w LEFT JOIN pe_users u ON u.id=w.user_id
                                       WHERE LOWER(COALESCE(w.status,'')) IN ('approved','processing','paid'){$cashOnly}{$whereUserModern}
                                       GROUP BY w.user_id, COALESCE(NULLIF(w.currency,''),'PHP'), u.username
                                       ORDER BY MAX(COALESCE(w.redeem_id,w.id)) DESC");
                    $q->execute($params);
                    $raw = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
                }
                // Include pre-v2 cash redemptions, while excluding any row whose modern record is authoritative.
                $hasItemLabel = waizPayoutReviewSchemaObject($pe, 'pe_redeem', 'item_label');
                $notModern = $hasV2 ? ' AND NOT EXISTS (SELECT 1 FROM pe_withdrawals_v2 w WHERE w.redeem_id=r.id)' : '';
                $notItem = $hasItemLabel ? " AND COALESCE(r.item_label,'')=''" : '';
                $legacy = $pe->prepare("SELECT r.user_id uid, MAX(r.id) redeem_id, 'PHP' currency, SUM(COALESCE(r.pesos,0)) amount,
                                               COALESCE(u.username,'') name
                                        FROM pe_redeem r LEFT JOIN pe_users u ON u.id=r.user_id
                                        WHERE LOWER(COALESCE(r.status,'')) IN ('success','approved','paid','completed'){$notModern}{$notItem}{$whereUserLegacy}
                                        GROUP BY r.user_id, u.username ORDER BY MAX(r.id) DESC");
                $legacy->execute($params);
                $raw = array_merge($raw, $legacy->fetchAll(PDO::FETCH_ASSOC) ?: []);
            }
        } catch (Throwable $e) {
            error_log('payout review approved totals (' . $app . '): ' . $e->getMessage());
            return [];
        }

        $out = [];
        foreach ($raw as $r) {
            $uid = (int) ($r['uid'] ?? 0);
            if ($uid <= 0) continue;
            if (!isset($out[$uid])) $out[$uid] = ['uid' => $uid, 'redeem_id' => 0, 'php' => 0.0, 'name' => (string) ($r['name'] ?? '')];
            $out[$uid]['redeem_id'] = max((int) $out[$uid]['redeem_id'], (int) ($r['redeem_id'] ?? 0));
            $out[$uid]['php'] += waizPayoutReviewToPhp((float) ($r['amount'] ?? 0), (string) ($r['currency'] ?? 'PHP'));
            if ($out[$uid]['name'] === '' && !empty($r['name'])) $out[$uid]['name'] = (string) $r['name'];
        }
        $out = array_values(array_filter($out, static fn(array $r): bool => $r['redeem_id'] > 0 && $r['php'] > 0));
        usort($out, static fn(array $a, array $b): int => $b['redeem_id'] <=> $a['redeem_id']);
        return $out;
    }

    function waizPayoutReviewApprovedTotal(PDO $main, string $app, int $uid): ?array
    {
        foreach (waizPayoutReviewApprovedTotals($main, $app, $uid) as $row) return $row;
        return null;
    }

    /** Resolve a supported app-bot route or the WaizEarn hub route. */
    function waizPayoutReviewDeliveryBot(string $app, string $deliveryBot = ''): string
    {
        $app = waizPayoutReviewAppKey($app);
        $deliveryBot = strtolower(trim($deliveryBot));
        if ($deliveryBot === '') $deliveryBot = $app;
        return in_array($deliveryBot, ['learnify', 'hearnify', 'paldearn', 'company'], true) ? $deliveryBot : '';
    }

    /** Past approved or paid recipients, with all eligible payout values summed, excluding a prior claim or same-route invite. */
    function waizPayoutReviewPastRecipients(PDO $main, string $app, int $limit = 500, string $deliveryBot = ''): array
    {
        $app = waizPayoutReviewAppKey($app);
        if ($app === '') return [];
        $deliveryBot = waizPayoutReviewDeliveryBot($app, $deliveryBot);
        if ($deliveryBot === '') return [];
        waizPayoutReviewEnsure($main);
        $limit = max(1, min(2000, $limit));
        $out = [];
        $seen = $main->prepare('SELECT 1 FROM waiz_review_points_back WHERE app = ? AND app_user_id = ? UNION SELECT 1 FROM waiz_review_invites WHERE app = ? AND app_user_id = ? AND delivery_bot = ? LIMIT 1');
        foreach (waizPayoutReviewApprovedTotals($main, $app) as $r) {
            if ($r['uid'] <= 0 || $r['php'] <= 0) continue;
            $seen->execute([$app, $r['uid'], $app, $r['uid'], $deliveryBot]);
            if ($seen->fetchColumn()) continue;
            $out[] = $r;
            if (count($out) >= $limit) break;
        }
        return $out;
    }

    /** Queue up to $limit invitations once per app-user and delivery bot; reservation and outbox insertion commit together. */
    function waizPayoutReviewQueueInvites(PDO $main, string $app, int $limit = 50, string $deliveryBot = ''): array
    {
        $app = waizPayoutReviewAppKey($app);
        if ($app === '') return ['queued' => 0, 'skipped' => 0];
        $deliveryBot = waizPayoutReviewDeliveryBot($app, $deliveryBot);
        if ($deliveryBot === '') return ['queued' => 0, 'skipped' => 0];
        require_once __DIR__ . '/payout-receipt-outbox.php';
        require_once __DIR__ . '/bot-update-buttons.php';
        waizPayoutReviewEnsure($main);
        waizEnsureReceiptOutbox($main);
        $short = ['learnify' => 'waiz', 'hearnify' => 'hear', 'paldearn' => 'pald'][$app];
        $name = waizPayoutReviewApps()[$app]['name'];
        $queued = 0; $skipped = 0;
        foreach (waizPayoutReviewPastRecipients($main, $app, 2000, $deliveryBot) as $r) {
            if ($queued >= max(1, min(100, $limit))) break;
            $offer = waizPayoutReviewOffer($main, $app, (int) $r['uid'], (int) $r['redeem_id'], (float) $r['php']);
            $bot = $deliveryBot;
            $tg = function_exists('waizRedeemReceiptTelegramId') ? (int) waizRedeemReceiptTelegramId($short, (int) $r['uid'], $bot) : 0;
            // Telegram won't let a bot initiate a private chat. For the hub
            // route, require that the player already started @waizearn_bot.
            if ($bot === 'company' && $tg > 0) {
                try {
                    $sub = $main->prepare('SELECT 1 FROM waiz_telegram_bot_subscribers WHERE bot = ? AND telegram_id = ? AND active = 1 LIMIT 1');
                    $sub->execute([$bot, $tg]);
                    if (!$sub->fetchColumn()) $tg = 0;
                } catch (Throwable $e) { $tg = 0; }
            }
            if (function_exists('waizBotToken') && waizBotToken($bot) === '') $tg = 0;
            if (!$offer || $tg <= 0) { $skipped++; continue; }
            $text = '<b>' . htmlspecialchars('⭐ Rate ' . $name . ' — points back', ENT_QUOTES, 'UTF-8') . "</b>\n\n"
                . htmlspecialchars('Thank you for using ' . $name . '. ' . waizPayoutReviewOfferText($offer), ENT_QUOTES, 'UTF-8');
            $kb = waizBotUpdateKeyboard($bot, [[['text' => '⭐ Rate & review · +' . number_format((int) $offer['points']) . ' points back', 'url' => $offer['url']]]]);
            try {
                $main->beginTransaction();
                $claim = $main->prepare('SELECT 1 FROM waiz_review_points_back WHERE app=? AND app_user_id=? LIMIT 1 FOR UPDATE');
                $claim->execute([$app, (int) $r['uid']]);
                if ($claim->fetchColumn()) { $main->rollBack(); $skipped++; continue; }
                $reserve = $main->prepare('INSERT IGNORE INTO waiz_review_invites(app,app_user_id,delivery_bot,redeem_id,sent_at) VALUES(?,?,?,?,NOW())');
                $reserve->execute([$app, (int) $r['uid'], $bot, (int) $r['redeem_id']]);
                if ($reserve->rowCount() !== 1) { $main->rollBack(); continue; }
                $kind = $bot === 'company' ? 'review_invite_company' : 'review_invite';
                waizQueueReceipt($main, $short, (int) $r['redeem_id'], $kind, $bot, $tg,
                    ['text' => $text, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $kb]]);
                $main->commit();
                $queued++;
            } catch (Throwable $e) {
                if ($main->inTransaction()) $main->rollBack();
                error_log('payout review invite queue (' . $app . '): ' . $e->getMessage());
                $skipped++;
            }
        }
        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /** ₱ value of an amount stored in another currency (plain rate, as receipts report it). */
    function waizPayoutReviewToPhp(float $amount, string $currency): float
    {
        $currency = strtoupper(trim($currency)) ?: 'PHP';
        if ($currency === 'PHP') return $amount;
        if (!function_exists('waizConvertToPhp') && is_file(dirname(__DIR__) . '/waiz-locale.php')) require_once dirname(__DIR__) . '/waiz-locale.php';
        if (function_exists('waizConvertToPhp')) return (float) waizConvertToPhp($amount, $currency);
        if ($currency === 'USD') return $amount * 60;
        return 0.0;
    }
}
