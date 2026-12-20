<?php
declare(strict_types=1);

/**
 * THE ENCORE DROP
 *
 * One ticket, one pull, four tiers. The reels decide; the server decides what
 * the reels were always going to land on.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  THE TWIST — and what it deliberately is NOT
 * ─────────────────────────────────────────────────────────────────────────────
 * 2026-10-21: the invite condition is gone. Until then a Legendary prize was
 * banked and could only be collected after INVITE_TO_UNLOCK confirmed friends —
 * a condition players were not told before pulling, on a prize already won.
 * Now every prize pays the moment it lands, and anything that was banked under
 * the old rule can be collected straight away (no invites).
 *
 * It is deliberately NOT a prize nobody can win. Showing someone a cash figure
 * they can never actually receive is a different thing from a surprise
 * condition on a prize that is genuinely theirs — one is a game mechanic, the
 * other is a lie about money. A banked Legendary never expires and pays in full
 * the moment the invites land.
 */
final class RewardService
{
    /** Retired 2026-10-21: no invites are needed to collect anything. */
    public const INVITE_TO_UNLOCK = 0;

    /**
     * The wheel. Weights are out of 1000 and are the ONLY place odds live, so
     * what the player is shown and what the server rolls cannot drift apart.
     */
    public static function table(): array
    {
        $rows = [
            ['tier'=>'common',    'weight'=>420, 'type'=>'points',   'value'=>250,  'label'=>'250 Hearn Coin',    'icon'=>'points'],
            ['tier'=>'common',    'weight'=>250, 'type'=>'points',   'value'=>500,  'label'=>'500 Hearn Coin',    'icon'=>'points'],
            ['tier'=>'rare',      'weight'=>160, 'type'=>'points',   'value'=>1500, 'label'=>'1,500 Hearn Coin',  'icon'=>'points'],
            ['tier'=>'rare',      'weight'=>85,  'type'=>'fragment', 'value'=>1,    'label'=>'Record Fragment',   'icon'=>'record'],
            ['tier'=>'epic',      'weight'=>60,  'type'=>'ticket',   'value'=>1,    'label'=>'+1 Ticket',         'icon'=>'ticket'],
            ['tier'=>'epic',      'weight'=>13,  'type'=>'cash',     'value'=>5,    'label'=>'5 Hearn Cash',      'icon'=>'cash'],
            ['tier'=>'legendary', 'weight'=>12,  'type'=>'cash',     'value'=>50,   'label'=>'50 Hearn Cash',     'icon'=>'cash'],
        ];
        // Hearn Cash v2 (owner, 2026-11-20): the two cash prizes are running minutes (5 and 15 at the default), never
        // pesos — Hearn Cash is earned by running, funded by ads. Same odds, so the wheel's board stays truthful.
        if (class_exists('HearnRunService') && HearnRunService::on()) {
            $m = max(1, HearnRunService::minutesFor('other'));
            foreach ($rows as &$row) {
                if ($row['type'] !== 'cash') continue;
                $min = $row['tier'] === 'legendary' ? 3 * $m : $m;
                $row = ['type' => 'hc_minutes', 'value' => $min, 'label' => '+' . $min . ' min Hearn Cash'] + $row;
            }
            unset($row);
        }
        return $rows;
    }

    /** What the "possible rewards" sheet shows — the same table, no odds. */
    public static function prizeBoard(): array
    {
        $out = [];
        foreach (self::table() as $row) {
            $out[] = ['tier'=>$row['tier'], 'label'=>$row['label'], 'icon'=>$row['icon'],
                      'locked'=>false];
        }
        return $out;
    }

    private static function roll(): array
    {
        $table = self::table();
        $total = array_sum(array_column($table, 'weight'));
        $pick  = random_int(1, $total);
        foreach ($table as $row) {
            $pick -= $row['weight'];
            if ($pick <= 0) return $row;
        }
        return $table[0];
    }

    /** Confirmed friends this listener has actually brought in. */
    private static function confirmedInvites(array $user): int
    {
        try {
            $status = InviteService::status($user);
            $friends = (array) ($status['friends'] ?? []);
            return count(array_filter($friends, static fn(array $f): bool => !empty($f['reached'])));
        } catch (Throwable $e) { return 0; }
    }

    private static function ensureVault(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS hf_drop_vault (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            spin_uuid CHAR(32) NOT NULL,
            reward_type VARCHAR(40) NOT NULL,
            reward_value DECIMAL(14,2) NOT NULL DEFAULT 0,
            label VARCHAR(80) NOT NULL DEFAULT '',
            released TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            released_at DATETIME NULL,
            PRIMARY KEY (id), UNIQUE KEY uniq_spin (spin_uuid), KEY idx_user (user_id, released)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** Anything won but not yet released, with what it takes to release it. */
    public static function vault(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        $rows = [];
        if ($uid > 0 && hfHasDatabase()) {
            try {
                $db = getHearnifyDB();
                self::ensureVault($db);
                $st = $db->prepare('SELECT id, reward_type, reward_value, label, created_at FROM hf_drop_vault WHERE user_id = ? AND released = 0 ORDER BY id DESC');
                $st->execute([$uid]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { $rows = []; }
        }
        // Everything banked under the old invite rule is collectable now.
        return [
            'items'    => $rows,
            'need'     => 0,
            'have'     => 0,
            'unlocked' => true,
        ];
    }

    /**
     * Release everything banked, once the invites are there. Idempotent: a row
     * only pays on the transition from released=0, so a double tap cannot pay
     * the same drop twice.
     */
    public static function release(array $user): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        $vault = self::vault($user);
        if (!$vault['items']) throw new DomainException('NOTHING_TO_RELEASE');

        $db = getHearnifyDB();
        $paid = 0.0; $count = 0;
        foreach ($vault['items'] as $row) {
            $claim = $db->prepare('UPDATE hf_drop_vault SET released = 1, released_at = NOW() WHERE id = ? AND released = 0');
            $claim->execute([(int) $row['id']]);
            if (!$claim->rowCount()) continue;   // somebody else already released it
            $amount = (float) $row['reward_value'];
            $ref = 'drop-release-' . (int) $row['id'];
            if ($row['reward_type'] === 'hc_minutes') {
                if (class_exists('HearnRunService')) HearnRunService::rewardMinutes($db, $uid, $ref, (int) $amount);
                $count++;
                continue;
            }
            // A cash prize banked before v2 ("5 / 50 Hearn Cash") pays that many Hearn Cash: 1,000 = ₱60.
            if ($row['reward_type'] === 'cash' && function_exists('waizCashPhpForUnits') && class_exists('HearnRunService') && HearnRunService::on()) $amount = round(waizCashPhpForUnits($amount), 4);
            if ($row['reward_type'] === 'cash') {
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$amount, $uid]);
                $balance = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'drop_release',?,NOW())")->execute([$uid, $amount, $balance, $ref]);
            } else {
                try { (new PointService())->credit($uid, (int) $amount, 'drop_release', $ref); } catch (Throwable $e) {}
            }
            $paid += $amount; $count++;
        }
        return ['released' => $count, 'amount' => $paid];
    }

    public function spin(array $user): array
    {
        if ((int) ($user['tickets'] ?? 0) < 1) throw new DomainException('NO_TICKETS');
        $reward = self::roll();
        $spinId = bin2hex(random_bytes(16));
        // Every prize pays when it lands — nothing is banked behind invites (2026-10-21).
        $banked = false;

        if (!hfHasDatabase()) {
            $_SESSION['hf_demo']['tickets']--;
            if (!$banked) {
                if ($reward['type'] === 'points')   $_SESSION['hf_demo']['points'] += (int) $reward['value'];
                if ($reward['type'] === 'fragment') $_SESSION['hf_demo']['fragments'] = min(3, (int) ($_SESSION['hf_demo']['fragments'] ?? 0) + 1);
                if ($reward['type'] === 'ticket')   $_SESSION['hf_demo']['tickets'] += (int) $reward['value'];
            }
            return $reward + ['banked'=>$banked, 'need'=>self::INVITE_TO_UNLOCK, 'have'=>self::confirmedInvites($user),
                              'tickets'=>(int) $_SESSION['hf_demo']['tickets'], 'points'=>(int) $_SESSION['hf_demo']['points']];
        }

        $db = getHearnifyDB();
        self::ensureVault($db);
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT tickets_balance,points_balance FROM hf_users WHERE id=? FOR UPDATE');
            $lock->execute([(int) $user['id']]);
            $balances = $lock->fetch();
            if (!$balances || (int) $balances['tickets_balance'] < 1) throw new DomainException('NO_TICKETS');
            $uid = (int) $user['id'];
            $tickets = (int) $balances['tickets_balance'] - 1;
            $points  = (int) $balances['points_balance'];

            $db->prepare('UPDATE hf_users SET tickets_balance=? WHERE id=?')->execute([$tickets, $uid]);
            $db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at)
                          VALUES(?,'debit',1,?,'drop_spin',?,NOW())")->execute([$uid, $tickets, 'spin-debit-' . $spinId]);

            if ($banked) {
                $db->prepare('INSERT INTO hf_drop_vault(user_id,spin_uuid,reward_type,reward_value,label,created_at) VALUES(?,?,?,?,?,NOW())')
                   ->execute([$uid, $spinId, $reward['type'], (float) $reward['value'], (string) $reward['label']]);
            } elseif ($reward['type'] === 'points') {
                $points += (int) $reward['value'];
                $db->prepare('UPDATE hf_users SET points_balance=? WHERE id=?')->execute([$points, $uid]);
                $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'drop_spin',?,NOW())")->execute([$uid, (int) $reward['value'], $points, 'spin-' . $spinId]);
            } elseif ($reward['type'] === 'hc_minutes') {
                if (class_exists('HearnRunService')) HearnRunService::rewardMinutes($db, $uid, 'spin-' . $spinId, (int) $reward['value']);
            } elseif ($reward['type'] === 'cash') {
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id=?')->execute([(float) $reward['value'], $uid]);
                $balance = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'drop_spin',?,NOW())")->execute([$uid, (float) $reward['value'], $balance, 'spin-' . $spinId]);
            } elseif ($reward['type'] === 'fragment') {
                $db->prepare('INSERT INTO hf_record_fragments(user_id,fragment_count,updated_at) VALUES(?,1,NOW())
                              ON DUPLICATE KEY UPDATE fragment_count=LEAST(3,fragment_count+1),updated_at=NOW()')->execute([$uid]);
            } elseif ($reward['type'] === 'ticket') {
                $tickets += (int) $reward['value'];
                $db->prepare('UPDATE hf_users SET tickets_balance=? WHERE id=?')->execute([$tickets, $uid]);
                $db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'drop_spin',?,NOW())")->execute([$uid, (int) $reward['value'], $tickets, 'spin-credit-' . $spinId]);
            }

            $db->prepare('INSERT INTO hf_spin_history(spin_uuid,user_id,reward_type,reward_value,created_at) VALUES(?,?,?,?,NOW())')
               ->execute([$spinId, $uid, $reward['type'], (string) $reward['value']]);
            $db->commit();
            $_SESSION['hf_user']['tickets'] = $tickets;
            $_SESSION['hf_user']['points']  = $points;
            return $reward + ['banked'=>$banked, 'need'=>self::INVITE_TO_UNLOCK, 'have'=>self::confirmedInvites($user),
                              'tickets'=>$tickets, 'points'=>$points];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
