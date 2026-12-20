<?php
declare(strict_types=1);

if (is_file(dirname(__DIR__, 2) . '/hearnify/services/PointHoldService.php')) require_once dirname(__DIR__, 2) . '/hearnify/services/PointHoldService.php';

/**
 * Hearnify points hold (owner, 2026-11-27: "a button with a functions that all users who 200k+ points will cut to half and
 * the half will on hold, because the system is bankrupt"; then: "how they can release the points from on hold points").
 *
 * One run is a batch: every listener whose points balance is at least the threshold (200,000) moves HALF of it (rounded
 * down) to their own "On hold" points — the same hold the app already shows for converted points (PointHoldService,
 * hf_points_hold): the listener releases it 500 at a time with the daily mission, a watched ad or an AdsGram task (up to 5
 * a day), as for converted points. Each move is a guarded debit with its own ledger row ('points_hold'), so the money guard
 * (a balance never above its ledger) still holds; a listener is held at most once per batch (UNIQUE batch + listener, and the
 * hold event's reference). Release gives back, once per listener, what of that batch is still on hold
 * ('points_hold_release'). Dashboard › Hearnify › Economy; API: api/hearnify/points-hold.php (main admin only).
 */
final class HearnifyPointsHoldService
{
    public const THRESHOLD = 200000;
    private const CHUNK = 200;

    /** DDL commits an open transaction: called before any. */
    public static function schema(PDO $db): void
    {
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db->exec("CREATE TABLE IF NOT EXISTS hf_points_hold_batches (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, threshold BIGINT UNSIGNED NOT NULL,
            listeners INT UNSIGNED NOT NULL DEFAULT 0, points_held BIGINT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(12) NOT NULL DEFAULT 'running',
            actor VARCHAR(80) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, finished_at DATETIME NULL, released_at DATETIME NULL,
            released_by VARCHAR(80) NOT NULL DEFAULT '', KEY idx_hf_phb_status (status, id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_points_holds (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, batch_id INT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL, points BIGINT UNSIGNED NOT NULL, balance_before BIGINT UNSIGNED NOT NULL, state VARCHAR(10) NOT NULL DEFAULT 'held',
            released_points BIGINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, released_at DATETIME NULL,
            UNIQUE KEY uq_hf_points_hold (batch_id, user_id), KEY idx_hf_points_hold_user (user_id, state)) $t");
        // The listener's own "On hold" points (the app's release cards read them).
        if (class_exists('PointHoldService')) PointHoldService::ensureSchema($db);
    }

    private static function has(PDO $db, string $table): bool
    {
        try { $q = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'); $q->execute([$table]); return (bool) $q->fetchColumn(); }
        catch (Throwable $e) { return false; }
    }

    /** What a run would do now, every batch so far and what all listeners hold. Reads only (no DDL). */
    public static function preview(PDO $db, int $threshold = self::THRESHOLD): array
    {
        $q = $db->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(points_balance), 0) AS total, COALESCE(SUM(FLOOR(points_balance / 2)), 0) AS half FROM hf_users WHERE points_balance >= ?');
        $q->execute([$threshold]);
        $s = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        $top = $db->prepare("SELECT id, COALESCE(NULLIF(username, ''), first_name, 'Listener') AS name, telegram_id, points_balance FROM hf_users WHERE points_balance >= ? ORDER BY points_balance DESC LIMIT 8");
        $top->execute([$threshold]);
        $held = ['listeners' => 0, 'points' => 0];
        if (self::has($db, 'hf_points_hold')) {
            $h = $db->query('SELECT COUNT(*) AS n, COALESCE(SUM(held_points), 0) AS p FROM hf_points_hold WHERE held_points > 0')->fetch(PDO::FETCH_ASSOC) ?: [];
            $held = ['listeners' => (int) ($h['n'] ?? 0), 'points' => (int) ($h['p'] ?? 0)];
        }
        return ['threshold' => $threshold, 'listeners' => (int) ($s['n'] ?? 0), 'points' => (int) ($s['total'] ?? 0), 'to_hold' => (int) ($s['half'] ?? 0),
            'held_now' => $held,
            'top' => array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'telegram_id' => (string) $r['telegram_id'],
                'points' => (int) $r['points_balance'], 'hold' => intdiv((int) $r['points_balance'], 2)], $top->fetchAll(PDO::FETCH_ASSOC) ?: []),
            'batches' => self::batches($db)];
    }

    /** Batches, newest first. still_held: what of the batch is still in the listeners' holds (they may have released some). */
    public static function batches(PDO $db, int $limit = 20): array
    {
        if (!self::has($db, 'hf_points_holds')) return [];
        $join = self::has($db, 'hf_points_hold')
            ? '(SELECT COALESCE(SUM(LEAST(h.points, COALESCE(p.held_points, 0))), 0) FROM hf_points_holds h LEFT JOIN hf_points_hold p ON p.user_id = h.user_id WHERE h.batch_id = b.id AND h.state = \'held\')'
            : '0';
        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'threshold' => (int) $r['threshold'], 'listeners' => (int) $r['listeners'],
            'points_held' => (int) $r['points_held'], 'status' => (string) $r['status'], 'actor' => (string) $r['actor'], 'created_at' => (string) $r['created_at'],
            'released_at' => $r['released_at'], 'released_by' => (string) $r['released_by'], 'still_held' => (int) $r['still_held']],
            $db->query("SELECT b.*, $join AS still_held FROM hf_points_hold_batches b ORDER BY b.id DESC LIMIT " . max(1, min(100, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** Cut every balance at or above the threshold in half; the other half goes to the listener's "On hold" points. */
    public static function run(PDO $db, string $actor, int $threshold = self::THRESHOLD): array
    {
        if ($threshold < 1000) throw new DomainException('The threshold is too low.');
        if (!class_exists('PointHoldService')) throw new DomainException('The Hearnify points hold is not installed on this server.');
        self::schema($db);
        if ((int) $db->query("SELECT GET_LOCK('hf_points_hold', 0)")->fetchColumn() !== 1) throw new DomainException('A points hold is running right now. Wait for it to finish.');
        try {
            // A second click (or a second operator) within two minutes is refused: the list below shows what already ran.
            if ($db->query("SELECT id FROM hf_points_hold_batches WHERE created_at > NOW() - INTERVAL 2 MINUTE LIMIT 1")->fetchColumn())
                throw new DomainException('A points hold ran a moment ago. Check the list before running another one.');
            $db->prepare("INSERT INTO hf_points_hold_batches (threshold, status, actor, created_at) VALUES (?, 'running', ?, NOW())")->execute([$threshold, mb_substr($actor, 0, 80)]);
            $batch = (int) $db->lastInsertId();
            $ids = $db->prepare('SELECT id FROM hf_users WHERE points_balance >= ? ORDER BY id');
            $ids->execute([$threshold]);
            $held = 0; $listeners = 0; $error = '';
            foreach (array_chunk(array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN) ?: []), self::CHUNK) as $chunk) {
                $db->beginTransaction();
                try {
                    [$n, $p] = self::holdChunk($db, $batch, $chunk, $threshold);
                    $db->commit();
                    $listeners += $n; $held += $p;
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    error_log('Hearnify points hold #' . $batch . ': ' . $e->getMessage());
                    $error = 'Stopped part-way: ' . $e->getMessage();
                    break;
                }
            }
            $db->prepare('UPDATE hf_points_hold_batches SET listeners = ?, points_held = ?, status = ?, finished_at = NOW() WHERE id = ?')
               ->execute([$listeners, $held, $error === '' ? 'held' : 'partial', $batch]);
            return ['batch' => $batch, 'listeners' => $listeners, 'points_held' => $held, 'status' => $error === '' ? 'held' : 'partial', 'error' => $error];
        } finally {
            $db->query("SELECT RELEASE_LOCK('hf_points_hold')");
        }
    }

    /** One transaction: lock each listener, settle the app's one-time hold set-up, hold half of the balance read under the
     *  lock. [listeners, points]. */
    private static function holdChunk(PDO $db, int $batch, array $ids, int $threshold): array
    {
        $lock = $db->prepare('SELECT points_balance FROM hf_users WHERE id = ? FOR UPDATE');
        $mark = $db->prepare("INSERT IGNORE INTO hf_points_holds (batch_id, user_id, points, balance_before, state, created_at) VALUES (?, ?, ?, ?, 'held', NOW())");
        $debit = $db->prepare('UPDATE hf_users SET points_balance = points_balance - ? WHERE id = ? AND points_balance >= ?');
        $toHold = $db->prepare('UPDATE hf_points_hold SET held_points = held_points + ? WHERE user_id = ?');
        $event = $db->prepare("INSERT INTO hf_points_hold_events (user_id, event_type, amount, reference_id, created_at) VALUES (?, 'admin_hold', ?, ?, NOW())");
        $ledger = $db->prepare("INSERT INTO hf_point_ledger (user_id, direction, points, balance_after, event_type, reference_id, created_at) VALUES (?, 'debit', ?, ?, 'points_hold', ?, NOW())");
        $n = 0; $total = 0;
        foreach ($ids as $uid) {
            $lock->execute([$uid]);
            $balance = (int) $lock->fetchColumn();
            // The app moves earlier converted points to the hold once per listener; it happens first, as when they open the app.
            PointHoldService::migrateLocked($db, $uid, $balance);
            $lock->execute([$uid]);
            $balance = (int) $lock->fetchColumn();
            if ($balance < $threshold) continue;
            $half = intdiv($balance, 2);
            if ($half <= 0) continue;
            $mark->execute([$batch, $uid, $half, $balance]);
            if ($mark->rowCount() !== 1) continue;                 // already held in this batch
            $debit->execute([$half, $uid, $half]);
            if ($debit->rowCount() !== 1) throw new RuntimeException('balance of listener ' . $uid . ' changed');
            $toHold->execute([$half, $uid]);
            if ($toHold->rowCount() !== 1) throw new RuntimeException('no hold row for listener ' . $uid);
            $event->execute([$uid, $half, 'admin-hold-' . $batch]);
            $ledger->execute([$uid, $half, $balance - $half, 'hold-' . $batch . '-' . $uid]);
            $n++; $total += $half;
        }
        return [$n, $total];
    }

    /** Give back what of a batch is still on hold — once per listener (they may have released part of it already). */
    public static function release(PDO $db, int $batchId, string $actor): array
    {
        if (!class_exists('PointHoldService')) throw new DomainException('The Hearnify points hold is not installed on this server.');
        self::schema($db);
        $b = $db->prepare('SELECT * FROM hf_points_hold_batches WHERE id = ?');
        $b->execute([$batchId]);
        if (!$b->fetch(PDO::FETCH_ASSOC)) throw new DomainException('That hold was not found.');
        if ((int) $db->query("SELECT GET_LOCK('hf_points_hold', 5)")->fetchColumn() !== 1) throw new DomainException('A points hold is running right now. Try again in a moment.');
        try {
            $rows = $db->prepare("SELECT id, user_id, points FROM hf_points_holds WHERE batch_id = ? AND state = 'held' ORDER BY id");
            $rows->execute([$batchId]);
            $lockUser = $db->prepare('SELECT points_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lockHold = $db->prepare('SELECT held_points FROM hf_points_hold WHERE user_id = ? FOR UPDATE');
            $close = $db->prepare("UPDATE hf_points_holds SET state = 'released', released_points = ?, released_at = NOW() WHERE id = ? AND state = 'held'");
            $fromHold = $db->prepare('UPDATE hf_points_hold SET held_points = held_points - ? WHERE user_id = ? AND held_points >= ?');
            $credit = $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?');
            $event = $db->prepare("INSERT INTO hf_points_hold_events (user_id, event_type, amount, reference_id, created_at) VALUES (?, 'admin_release', ?, ?, NOW())");
            $ledger = $db->prepare("INSERT INTO hf_point_ledger (user_id, direction, points, balance_after, event_type, reference_id, created_at) VALUES (?, 'credit', ?, ?, 'points_hold_release', ?, NOW())");
            $n = 0; $total = 0;
            foreach (array_chunk($rows->fetchAll(PDO::FETCH_ASSOC) ?: [], self::CHUNK) as $chunk) {
                $db->beginTransaction();
                try {
                    foreach ($chunk as $h) {
                        $uid = (int) $h['user_id'];
                        $lockUser->execute([$uid]);
                        $balance = (int) $lockUser->fetchColumn();
                        $lockHold->execute([$uid]);
                        $take = min((int) $h['points'], max(0, (int) $lockHold->fetchColumn()));
                        $close->execute([$take, (int) $h['id']]);
                        if ($close->rowCount() !== 1) continue;           // released already
                        if ($take <= 0) continue;                         // they released all of it themselves
                        $fromHold->execute([$take, $uid, $take]);
                        if ($fromHold->rowCount() !== 1) throw new RuntimeException('hold of listener ' . $uid . ' changed');
                        $credit->execute([$take, $uid]);
                        $event->execute([$uid, $take, 'admin-release-' . $batchId]);
                        $ledger->execute([$uid, $take, $balance + $take, 'hold-release-' . $batchId . '-' . $uid]);
                        $n++; $total += $take;
                    }
                    $db->commit();
                } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
            }
            $left = $db->prepare("SELECT COUNT(*) FROM hf_points_holds WHERE batch_id = ? AND state = 'held'");
            $left->execute([$batchId]);
            if ((int) $left->fetchColumn() === 0)
                $db->prepare("UPDATE hf_points_hold_batches SET status = 'released', released_at = NOW(), released_by = ? WHERE id = ?")->execute([mb_substr($actor, 0, 80), $batchId]);
            return ['batch' => $batchId, 'listeners' => $n, 'points_released' => $total];
        } finally {
            $db->query("SELECT RELEASE_LOCK('hf_points_hold')");
        }
    }
}
