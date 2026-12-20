<?php
declare(strict_types=1);

/**
 * PaldEarn player directory.
 *
 * The same operations the other two apps expose — search, detail, activities,
 * status — so the User Manager View behaves identically whichever app the
 * account belongs to. Balances are handled by the shared api/balance.php.
 *
 * PaldEarn has no status column, so "status" here is the ban flag the app
 * already understands: points frozen at zero is not a status, so instead this
 * exposes only what the schema really has.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/services/BotManagementService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

try {
    $db = BotManagementService::paldDb();

    if ($op === 'list') {
        $q = trim((string) ($input['q'] ?? ''));
        $sql = 'SELECT id, tg_id, username, avatar, points, total_earned, stars, ad_count,
                       streak_count, geo_country, language, last_seen, created_at
                  FROM pe_users';
        $params = [];
        if ($q !== '') {
            $sql .= ' WHERE username LIKE ? OR CAST(id AS CHAR) LIKE ? OR CAST(tg_id AS CHAR) LIKE ?';
            $params = array_fill(0, 3, '%' . $q . '%');
        }
        $sql .= ' ORDER BY id DESC LIMIT 200';
        $s = $db->prepare($sql);
        $s->execute($params);
        dashJson(['success' => true, 'rows' => $s->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    if ($op === 'detail') {
        $uid = (int) ($input['user_id'] ?? 0);
        $s = $db->prepare('SELECT * FROM pe_users WHERE id = ?');
        $s->execute([$uid]);
        $u = $s->fetch(PDO::FETCH_ASSOC);
        if (!$u) dashJson(['success' => false, 'message' => 'Player not found.'], 404);

        $r = $db->prepare('SELECT COUNT(*) c, COALESCE(SUM(status = "pending"), 0) p FROM pe_redeem WHERE user_id = ?');
        $r->execute([$uid]);
        $redeem = $r->fetch(PDO::FETCH_ASSOC) ?: ['c' => 0, 'p' => 0];
        $u['redeem_count']   = (int) $redeem['c'];
        $u['redeem_pending'] = (int) $redeem['p'];
        // The same person on Learnify and Hearnify, matched on Telegram id.
        require_once dirname(__DIR__, 2) . '/services/DashboardIdentityService.php';
        $u['linked'] = DashboardIdentityService::linked((string) $u['tg_id'], 'paldearn');
        dashJson(['success' => true, 'user' => $u]);
    }

    if ($op === 'activities') {
        $uid = (int) ($input['user_id'] ?? 0);
        $l = $db->prepare('SELECT type, points, note, created_at FROM pe_log WHERE user_id = ? ORDER BY id DESC LIMIT 30');
        $l->execute([$uid]);
        $r = $db->prepare('SELECT id, points, pesos, method, acc_number, status, created_at
                             FROM pe_redeem WHERE user_id = ? ORDER BY id DESC LIMIT 25');
        $r->execute([$uid]);
        dashJson([
            'success' => true,
            'log'     => $l->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'redeems' => $r->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ]);
    }

    if ($op === 'delete_user') {
        $uid = (int) ($input['user_id'] ?? 0);
        if ($uid <= 0) dashJson(['success' => false, 'message' => 'Choose a player.'], 422);
        // The ledgers name the player, so they go with the row rather than
        // dangling against an id that no longer resolves.
        foreach (['pe_log', 'pe_redeem', 'pe_daily', 'pe_ad_claims', 'pe_transfers'] as $t) {
            try { $db->prepare("DELETE FROM {$t} WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
        }
        $db->prepare('DELETE FROM pe_users WHERE id = ?')->execute([$uid]);
        dashJson(['success' => true, 'message' => 'Player deleted.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('PaldEarn users API: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That player operation could not be completed.'], 500);
}
