<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
// Player Operations moves streak and releases queued payouts, and both of those
// go through the app's own services — never a hand-written UPDATE.
require_once dirname(__DIR__, 3) . '/hearnify/services/HearnCashService.php';
require_once __DIR__ . '/_admin.php';
if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
$input = dashInput();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
dashRequireCsrf($input + $_POST);
$op = (string) ($input['operation'] ?? $_POST['operation'] ?? '');

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');

/* ---------------------------------------------------------------------------
   Account operations, matching what the Learnify directory offers.
   Password reset is deliberately absent: Hearnify authenticates through
   Telegram, so there is no password to reset and a button implying otherwise
   would be a lie about how the account works.
   --------------------------------------------------------------------------- */
if ($op === 'detail') {
    $uid = (int) ($input['user_id'] ?? 0);
    if ($uid <= 0) dashJson(['success' => false, 'message' => 'Choose a listener.'], 422);
    try {
        $db = getHearnifyDB();
        $q = $db->prepare('SELECT id, telegram_id, username, first_name, last_name, photo_url, language_code,
                                  country_code, points_balance, tickets_balance, cash_balance, status, risk_score,
                                  created_at, last_seen_at, login_streak
                             FROM hf_users WHERE id = ?');
        $q->execute([$uid]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) dashJson(['success' => false, 'message' => 'That listener does not exist.'], 404);

        $minutes = 0;
        try {
            $m = $db->prepare('SELECT COALESCE(SUM(listen_seconds),0) FROM hf_activity_daily WHERE user_id = ?');
            $m->execute([$uid]);
            $minutes = (int) floor(((int) $m->fetchColumn()) / 60);
        } catch (Throwable $e) { }

        $subscriber = false;
        try {
            $s = getDB()->prepare('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE telegram_id = ? AND active = 1');
            $s->execute([(int) $row['telegram_id']]);
            $subscriber = ((int) $s->fetchColumn()) > 0;
        } catch (Throwable $e) { }

        $row['listen_minutes'] = $minutes;
        $row['bot_subscriber'] = $subscriber;
        if (class_exists('AutobotService')) {
            AutobotService::tick();
            $row['autobot'] = AutobotService::get($uid);
        }
        // The same person on Learnify and PaldEarn, matched on Telegram id.
        require_once dirname(__DIR__, 2) . '/services/DashboardIdentityService.php';
        $row['linked'] = DashboardIdentityService::linked((string) $row['telegram_id'], 'hearnify');
        dashJson(['success' => true, 'user' => $row]);
    } catch (Throwable $e) {
        error_log('Hearnify user detail: ' . $e->getMessage());
        dashJson(['success' => false, 'message' => 'Could not load that listener.'], 500);
    }
}

if ($op === 'activities') {
    $uid = (int) ($input['user_id'] ?? 0);
    if ($uid <= 0) dashJson(['success' => false, 'message' => 'Choose a listener.'], 422);
    try {
        $db = getHearnifyDB();
        $rows = [];
        $q = $db->prepare("SELECT 'coin' AS kind, direction, points AS amount, event_type, created_at
                             FROM hf_point_ledger WHERE user_id = ?
                            ORDER BY id DESC LIMIT 25");
        $q->execute([$uid]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        try {
            $c = $db->prepare("SELECT 'cash' AS kind, direction, amount, event_type, created_at
                                 FROM hf_cash_ledger WHERE user_id = ?
                                ORDER BY id DESC LIMIT 25");
            $c->execute([$uid]);
            $rows = array_merge($rows, $c->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) { }
        try {
            // Tickets get their own tab in the modal, so they need their own rows.
            $t = $db->prepare("SELECT 'ticket' AS kind, direction, tickets AS amount, event_type, created_at
                                 FROM hf_ticket_ledger WHERE user_id = ?
                                ORDER BY id DESC LIMIT 25");
            $t->execute([$uid]);
            $rows = array_merge($rows, $t->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) { }
        usort($rows, static fn(array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
        dashJson(['success' => true, 'rows' => array_slice($rows, 0, 75)]);
    } catch (Throwable $e) {
        dashJson(['success' => false, 'message' => 'Could not read that ledger.'], 500);
    }
}

if ($op === 'set_status') {
    $uid = (int) ($input['user_id'] ?? 0);
    $status = (string) ($input['status'] ?? '');
    if ($uid <= 0 || !in_array($status, ['active', 'restricted', 'suspended'], true)) {
        dashJson(['success' => false, 'message' => 'Choose a valid status.'], 422);
    }
    try {
        getHearnifyDB()->prepare('UPDATE hf_users SET status = ? WHERE id = ?')->execute([$status, $uid]);
        dashJson(['success' => true, 'message' => 'Status set to ' . $status . '.', 'status' => $status]);
    } catch (Throwable $e) {
        dashJson(['success' => false, 'message' => 'Could not change that status.'], 500);
    }
}

if ($op === 'adjust_balance') {
    $uid  = (int) ($input['user_id'] ?? 0);
    $kind = (string) ($input['kind'] ?? 'coin');
    $amt  = (float) ($input['amount'] ?? 0);
    if ($uid <= 0 || !in_array($kind, ['coin', 'cash'], true) || $amt === 0.0) {
        dashJson(['success' => false, 'message' => 'Enter an amount.'], 422);
    }
    if (abs($amt) > 10000000) dashJson(['success' => false, 'message' => 'That amount is too large.'], 422);
    try {
        $db = getHearnifyDB();
        $ref = 'admin-adjust-' . bin2hex(random_bytes(8));
        $db->beginTransaction();
        if ($kind === 'coin') {
            $amt = (int) round($amt);
            $db->prepare('UPDATE hf_users SET points_balance = GREATEST(0, points_balance + ?) WHERE id = ?')->execute([$amt, $uid]);
            $bal = (int) $db->query('SELECT points_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
            $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                          VALUES(?,?,?,?,'admin_adjust',?,NOW())")
               ->execute([$uid, $amt >= 0 ? 'credit' : 'debit', abs($amt), $bal, $ref]);
        } else {
            $amt = round($amt, 2);
            $db->prepare('UPDATE hf_users SET cash_balance = GREATEST(0, cash_balance + ?) WHERE id = ?')->execute([$amt, $uid]);
            $bal = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
            $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                          VALUES(?,?,?,?,'admin_adjust',?,NOW())")
               ->execute([$uid, $amt >= 0 ? 'credit' : 'debit', abs($amt), $bal, $ref]);
        }
        $db->commit();
        dashJson(['success' => true, 'message' => 'Balance updated.', 'balance' => $bal]);
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) $db->rollBack();
        error_log('Hearnify adjust balance: ' . $e->getMessage());
        dashJson(['success' => false, 'message' => 'Could not change that balance.'], 500);
    }
}

/* Auto Bot: removed 2026-10-23 (operator) with the managed accounts — rankings hold real listeners only. */
if ($op === 'autobot_save') {
    dashJson(['success' => false, 'message' => 'Auto Bot was removed — rankings hold real listeners only.'], 410);
    $uid = (int) ($input['user_id'] ?? 0);
    try {
        $cfg = AutobotService::save($uid, $input);
        AutobotService::tick(true);
        $cfg = AutobotService::get($uid);
        // Pulse is the only live ranking since 2026-10-03; the two retired
        // boards are named only while a period they already ran is closing.
        $runs = array_filter([$cfg['pulse_live'] ? 'Solo score until the week closes' : '',
                              !empty($cfg['pf_live']) ? 'Friends (' . (int) $cfg['pf_invites'] . ((int) $cfg['pf_invites'] === 1 ? ' friend + ' : ' friends + ') . (int) $cfg['pf_score'] . ' score every ' . (int) $cfg['pf_hours'] . ' h)' : '',
                              $cfg['week_live'] ? 'listening until the retired Weekly Listening Chart closes' : '',
                              $cfg['month_live'] ? 'invited friends until the retired Monthly Invite League closes' : '']);
        dashJson(['success' => true, 'message' => $cfg['active'] ? 'Auto Bot on: ' . implode('; ', $runs) . '.' : 'Auto Bot saved (off).', 'autobot' => $cfg]);
    } catch (DomainException $e) {
        dashJson(['success' => false, 'message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('Hearnify autobot save: ' . $e->getMessage());
        dashJson(['success' => false, 'message' => 'Could not save the Auto Bot.'], 500);
    }
}

if ($op === 'delete_user') {
    $uid = (int) ($input['user_id'] ?? 0);
    if ($uid <= 0) dashJson(['success' => false, 'message' => 'Choose a listener.'], 422);
    try {
        /* NOT every child cascades: nine tables (point and ticket ledgers,
           redemptions, listen sessions/cycles, referrals, streaks, spins, daily
           progress, record fragments) reference hf_users without ON DELETE
           CASCADE, so a plain DELETE failed for anyone who had ever earned.
           The shared directory erases children first, in one transaction. */
        require_once dirname(__DIR__, 2) . '/services/AppUserDirectoryService.php';
        $name = (string) (getHearnifyDB()->query('SELECT COALESCE(NULLIF(username,\'\'), first_name) FROM hf_users WHERE id = ' . $uid)->fetchColumn());
        $confirm = trim((string) ($input['confirmation'] ?? $name));
        dashJson(AppUserDirectoryService::act('hearnify', 'delete_user', ['id' => $uid, 'confirmation' => $confirm]));
    } catch (DomainException $e) {
        dashJson(['success' => false, 'message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('Hearnify delete user: ' . $e->getMessage());
        dashJson(['success' => false, 'message' => 'Could not delete that listener.'], 500);
    }
}

    $db = getHearnifyDB();

    if ($op === 'save_profile') {
        $id = (int) ($input['id'] ?? 0);
        $first = mb_substr(trim((string) ($input['first_name'] ?? '')), 0, 80);
        $username = mb_substr(ltrim(trim((string) ($input['username'] ?? '')), '@'), 0, 60);
        if ($id <= 0 || $first === '') throw new DomainException('A user and display name are required.');
        $db->prepare('UPDATE hf_users SET first_name = ?, username = ? WHERE id = ?')->execute([$first, $username !== '' ? $username : null, $id]);
        dashJson(['success' => true, 'message' => 'Profile updated.']);
    }
    if ($op === 'upload_avatar') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0 || empty($_FILES['photo']) || !is_array($_FILES['photo'])) throw new DomainException('Choose a user and an image.');
        $file = $_FILES['photo'];
        if ((int) $file['error'] !== UPLOAD_ERR_OK || (int) $file['size'] > 5 * 1024 * 1024) throw new DomainException('Choose a JPG, PNG, WebP, or GIF up to 5 MB.');
        $mime = (string) (@mime_content_type((string) $file['tmp_name']) ?: '');
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (!isset($allowed[$mime])) throw new DomainException('That image format is not supported.');
        $dir = dirname(__DIR__, 3) . '/uploads/hearnify_avatars';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Upload directory is unavailable.');
        $name = 'hf_avatar_' . $id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the uploaded image.');
        // Root-relative URL that resolves both locally (/waiz/…) and live (/…).
        $root = preg_replace('~/hearnify$~', '', (string) hfConfig('base_path'));
        $url = $root . '/uploads/hearnify_avatars/' . $name;
        $db->prepare('UPDATE hf_users SET photo_url = ? WHERE id = ?')->execute([$url, $id]);
        dashJson(['success' => true, 'message' => 'Profile picture updated.', 'photo' => '..' . $url]);
    }
    /* =====================================================================
       PLAYER OPERATIONS — streak and payout review.

       Everything here either reads, or calls a service. A payout released from
       this console takes exactly the same path as one released by the app:
       HearnCashService::releaseQueued(), one lock, one redemption row.
       ===================================================================== */

    if ($op === 'payout_state') {
        $uid = (int) ($input['user_id'] ?? 0);
        if ($uid <= 0) throw new DomainException('Choose a listener.');
        if (function_exists('waizLocaleEngine')) waizLocaleEngine();
        QueueService::ensureSchema();
        StreakService::ensureSchema();
        $user = hfAdminUser($db, $uid);

        $row = QueueService::open($db, $uid);
        // present() only — never state(), which would RELEASE the payout as a
        // side effect of an admin opening a panel to look at it.
        $queue = $row ? QueueService::present($row) : null;
        $ledger = [];
        try {
            $q = $db->prepare('SELECT direction, amount, balance_after, event_type, created_at
                                 FROM hf_streak_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 12');
            $q->execute([$uid]);
            $ledger = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { /* no ledger yet on a fresh install */ }

        dashJson(['success' => true,
            'streak'   => ['balance' => StreakService::balance($uid), 'earned' => StreakService::lifetimeEarned($uid),
                           'convert' => StreakService::convertCost() . ' → ' . hfAdminMoney(StreakService::convertPhp())],
            'queue'    => $queue,
            'cash'     => (float) ($user['cash_balance'] ?? 0),
            'ledger'   => $ledger,
        ]);
    }

    if ($op === 'grant_streak') {
        $uid    = (int) ($input['user_id'] ?? 0);
        $amount = (int) ($input['amount'] ?? 0);
        $reason = mb_substr(trim((string) ($input['reason'] ?? '')), 0, 120);
        if ($uid <= 0) throw new DomainException('Choose a listener.');
        if ($amount === 0) throw new DomainException('Enter an amount. Use a minus sign to deduct.');
        if ($reason === '') throw new DomainException('A reason is required — it is written to the ledger.');
        StreakService::ensureSchema();
        // The reference is unique per adjustment, which is what stops a
        // double-tapped Apply from paying twice.
        $ref = 'admin-streak-' . $uid . '-' . time() . '-' . bin2hex(random_bytes(3));
        try {
            if ($amount > 0) {
                $after = StreakService::credit($uid, $amount, 'admin_grant', $ref);
            } else {
                $db->beginTransaction();
                try {
                    $after = StreakService::spendIn($db, $uid, abs($amount), 'admin_deduct', $ref);
                    $db->commit();
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    throw $e;
                }
            }
        } catch (DomainException $e) {
            throw new DomainException($e->getMessage() === 'NOT_ENOUGH_STREAK'
                ? 'That listener does not have that much streak.' : 'That streak change was refused.');
        }
        try {
            logDashboardActivity('hearnify_streak_adjust', 'user', $uid,
                ($amount > 0 ? 'Granted ' : 'Deducted ') . abs($amount) . ' streak', ['reason' => $reason, 'balance' => $after]);
        } catch (Throwable $e) { }
        dashJson(['success' => true, 'message' => 'Streak updated.', 'balance' => $after]);
    }

    if ($op === 'force_release') {
        $uid = (int) ($input['user_id'] ?? 0);
        if ($uid <= 0) throw new DomainException('Choose a listener.');
        QueueService::ensureSchema();
        $user = hfAdminUser($db, $uid);
        $row  = QueueService::open($db, $uid);
        if (!$row) throw new DomainException('That listener has no request in the queue.');
        // Paid by the operator OUTSIDE the payout fund (2026-10-23): the line's fund is not spent, so nobody
        // waiting in the line loses their turn.
        try {
            $paid = HearnCashService::releaseQueued($user, $row, 'operator');
        } catch (DomainException $e) {
            throw new DomainException($e->getMessage() === 'TIER_NOT_REACHED'
                ? 'Their Hearn Cash balance no longer covers the amount they requested.'
                : 'The payout could not be released.');
        }
        try {
            logDashboardActivity('hearnify_queue_release', 'user', $uid,
                'Moved a Hearn Cash request into payout review', ['queue_id' => (int) $row['id']]);
        } catch (Throwable $e) { }
        dashJson(['success' => true, 'message' => 'Moved to payout review, paid from operator funds (the line\'s fund is untouched).', 'payout' => $paid]);
    }

    if ($op === 'cancel_queue') {
        $uid = (int) ($input['user_id'] ?? 0);
        if ($uid <= 0) throw new DomainException('Choose a listener.');
        $user = hfAdminUser($db, $uid);
        if (!HearnCashService::cancelQueue($user)) throw new DomainException('That listener has no request in the queue.');
        try {
            logDashboardActivity('hearnify_queue_cancel', 'user', $uid, 'Cancelled a queued Hearn Cash request', []);
        } catch (Throwable $e) { }
        // Nothing was debited when they joined, so nothing is refunded here.
        dashJson(['success' => true, 'message' => 'Request cancelled. Their balance was never debited, so it is untouched.']);
    }

    throw new DomainException('Unknown user operation.');
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify users admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The user operation could not be completed safely.'], 500);
}
