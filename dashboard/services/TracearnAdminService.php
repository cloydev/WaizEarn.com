<?php
declare(strict_types=1);

/**
 * Tracearn management, for the Waiz Dashboard. Spec §43–§50, §73.
 *
 * It deliberately reuses Tracearn's OWN bootstrap, connection and services
 * rather than re-implementing them here. Two copies of the economy rules is how
 * a dashboard ends up paying a reward the app would have refused — the operator
 * must be acting through exactly the same code the players do.
 *
 * Every method degrades to a safe empty value when Tracearn is not installed or
 * its database is unreachable, so a missing app can never take the dashboard
 * down with it.
 */
final class TracearnAdminService
{
    private static ?bool $available = null;

    public static function playerScope(): bool
    {
        if (!function_exists('isMainAdmin') || !isMainAdmin()) return false;
        require_once dirname(__DIR__,2).'/tracearn/bootstrap.php';
        if (PHP_SAPI!=='cli' && !waizLocalDemoRequest()) return false;
        try {
            \Tracearn\DB::usePlayers();
            \Tracearn\DB::connection()->query('SELECT 1 FROM tr_identity LIMIT 1');
            return self::$available=true;
        } catch (Throwable $e) {
            return self::$available=false;
        }
    }

    /** Load Tracearn once, and remember whether it actually works. */
    public static function available(): bool
    {
        if (self::$available !== null) return self::$available;
        require_once dirname(__DIR__, 2) . '/shared/db-breaker.php';
        require_once dirname(__DIR__,2).'/shared/local-demo.php';
        if (PHP_SAPI !== 'cli' && !waizLocalDemoRequest()) return self::$available = false;
        if (waizDbBreakerOpen('tracearn_midnight_demo')) return self::$available = false;
        try {
            // Resolved, not assumed: the moment Tracearn moves to its own
            // domain folder this becomes a config line rather than an edit.
            require_once dirname(__DIR__, 2) . '/shared/app-paths.php';
            $boot = waizAppPath('tracearn') . '/bootstrap.php';
            if (!is_file($boot)) return self::$available = false;
            require_once $boot;
            \Tracearn\DB::connection()->query('SELECT 1');
            return self::$available = true;
        } catch (Throwable $e) {
            error_log('Tracearn dashboard: ' . $e->getMessage());
            waizDbBreakerTrip('tracearn_midnight_demo', $e->getMessage());
            return self::$available = false;
        }
    }

    public static function db(): ?PDO
    {
        return self::available() ? \Tracearn\DB::connection() : null;
    }

    /** One scalar, never fatal. */
    private static function num(string $sql, array $args = []): float
    {
        try {
            $db = self::db();
            if (!$db) return 0.0;
            $st = $db->prepare($sql);
            $st->execute($args);
            $v = $st->fetchColumn();
            return is_numeric($v) ? (float) $v : 0.0;
        } catch (Throwable $e) {
            error_log('Tracearn dashboard query: ' . $e->getMessage());
            return 0.0;
        }
    }

    private static function rows(string $sql, array $args = []): array
    {
        try {
            $db = self::db();
            if (!$db) return [];
            $st = $db->prepare($sql);
            $st->execute($args);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Tracearn dashboard query: ' . $e->getMessage());
            return [];
        }
    }

    /** §44 — the overview cards. */
    public static function overview(): array
    {
        if (!self::available()) return ['ok' => false];

        $today=(int)self::num("SELECT COUNT(*) FROM tr_solves WHERE play_day=CURDATE()");
        return [
            'ok'=>true,'users'=>(int)self::num("SELECT COUNT(*) FROM tr_users"),
            'active_now'=>(int)self::num("SELECT COUNT(*) FROM tr_users WHERE last_seen>=NOW()-INTERVAL 10 MINUTE"),
            'dau'=>(int)self::num("SELECT COUNT(DISTINCT user_id) FROM tr_solves WHERE play_day=CURDATE()"),
            'routes_today'=>$today,'valid_today'=>$today,'ads_today'=>0,
            'points_today'=>(int)self::num("SELECT COALESCE(SUM(amount),0) FROM tr_point_ledger WHERE amount>0 AND DATE(created_at)=CURDATE()"),
            'points_total'=>(int)self::num("SELECT SUM(points) FROM tr_users"),
            'cash_total'=>self::num("SELECT SUM(trace_cash) FROM tr_users"),
            'pending_wd'=>(int)self::num("SELECT COUNT(*) FROM tr_demo_orders WHERE status='pending'"),
            'open_support'=>(int)self::num("SELECT COUNT(*) FROM tr_tickets WHERE reply IS NULL"),
            'liability_php'=>0,'schema'=>\Tracearn\DB::schema()
        ];
    }

    public static function economy(): array
    {
        if (!self::available()) return ['ok' => false];
        $s = \Tracearn\Settings::all();
        $perPeso = max(1, (int) $s['points_per_peso']);
        $o = self::overview();

        $revenue = (float) $s['estimated_daily_revenue'];
        $minted  = (float) $o['today_php'];

        $rankMax   = \Tracearn\RankingService::maxLiability();
        $seasonMax = (float) $s['weekly_cash'];

        return [
            'ok' => true,
            'settings'      => $s,
            'points_today'  => $o['points_today'],
            'today_php'     => $minted,
            'liability_php' => $o['liability_php'],
            'cash_total'    => $o['cash_total'],
            'cash_held'     => $o['cash_held'],
            'pending_php'   => $o['pending_php'],
            'paid_php'      => $o['paid_php'],
            'rank_max_points'  => $rankMax,
            'rank_max_php'     => round($rankMax / $perPeso, 2),
            'season_max_cash'  => $seasonMax,
            'daily_cap'     => (int) $s['daily_points_cap'],
            'daily_cap_php' => round((int) $s['daily_points_cap'] / $perPeso, 2),
            'revenue'       => $revenue,
            'ratio'         => $revenue > 0 ? round($minted / $revenue * 100, 1) : null,
        ];
    }

    /**
     * §46 — reward simulator.
     *
     * Answers one question before a setting is saved: at the configured DAU,
     * what is the most this change can cost in a day? It is a ceiling, not a
     * forecast, which is the only honest thing to show.
     */
    public static function simulate(int $meterReward, ?int $dau = null): array
    {
        if (!self::available()) return ['ok' => false];
        $s = \Tracearn\Settings::all();
        $dau = $dau ?? (int) $s['simulator_dau'];
        $perPeso = max(1, (int) $s['points_per_peso']);
        $cap = (int) $s['daily_points_cap'];

        // The daily cap bounds each player, so exposure is per-player min(cap,
        // claims x reward) — ignoring the cap would overstate the risk and get
        // the operator ignoring the warning.
        $claims  = max(1, (int) floor($cap / max(1, $meterReward)));
        $perUser = min($cap, $claims * $meterReward);
        $php     = round($dau * $perUser / $perPeso, 2);
        $safe    = (float) $s['safe_liability_php'];

        return [
            'ok' => true, 'dau' => $dau, 'reward' => $meterReward,
            'claims_per_user' => $claims, 'points_per_user' => $perUser,
            'php' => $php, 'safe' => $safe,
            'level' => $php <= $safe * 0.5 ? 'LOW' : ($php <= $safe ? 'MEDIUM' : 'HIGH'),
        ];
    }

    public static function users(string $search = '', int $limit = 60): array
    {
        $where = '';
        $args = [];
        if ($search !== '') {
            $where = 'WHERE u.username LIKE ? OR u.telegram_id = ?';
            $args = ['%' . $search . '%', ctype_digit($search) ? (int) $search : 0];
        }
        $limit = max(1, min(200, $limit));
        return self::rows(
            "SELECT u.id,u.telegram_id,u.username,u.points,u.trace_cash,u.level,u.xp,
                    u.total_routes,u.perfect_routes,u.streak_days,u.status,u.created_at,u.last_seen
             FROM tr_users u {$where} ORDER BY u.total_routes DESC, u.id DESC LIMIT {$limit}",
            $args
        );
    }

    public static function withdrawals(string $status = 'pending', int $limit = 80): array
    {
        $limit = max(1, min(300, $limit));
        return self::rows(
            "SELECT r.*, u.username, u.telegram_id
             FROM tr_redemptions r JOIN tr_users u ON u.id=r.user_id
             WHERE r.status=? ORDER BY r.id DESC LIMIT {$limit}",
            [$status]
        );
    }

    public static function journeys(): array
    {
        return self::rows(
            "SELECT j.*, u.username FROM tr_master_journeys j JOIN tr_users u ON u.id=j.user_id
             ORDER BY FIELD(j.status,'active','completed','refunded'), j.id DESC LIMIT 80"
        );
    }

    public static function security(int $limit = 60): array
    {
        $limit = max(1, min(200, $limit));
        return self::rows("SELECT * FROM tr_security_events ORDER BY id DESC LIMIT {$limit}");
    }

    public static function adStats(): array
    {
        return [
            'issued'   => (int) self::num("SELECT COUNT(*) FROM tr_ad_claims"),
            'consumed' => (int) self::num("SELECT COUNT(*) FROM tr_ad_claims WHERE status='consumed'"),
            'pending'  => (int) self::num("SELECT COUNT(*) FROM tr_ad_claims WHERE status='pending' AND expires_at>NOW()"),
            'expired'  => (int) self::num("SELECT COUNT(*) FROM tr_ad_claims WHERE status='pending' AND expires_at<=NOW()"),
            'today'    => (int) self::num("SELECT COUNT(*) FROM tr_ad_claims WHERE status='consumed' AND DATE(consumed_at)=CURDATE()"),
            'users'    => (int) self::num("SELECT COUNT(DISTINCT user_id) FROM tr_ad_claims WHERE status='consumed'"),
        ];
    }

    /**
     * §69 — diagnostics that name the actual schema.
     *
     * "Never report only: CONNECTED. Also identify actual database/schema."
     * A connection to the wrong database looks exactly like a healthy one until
     * someone notices every number is zero.
     */
    public static function diagnostics(): array
    {
        $ok = self::available();
        $out = [
            'available' => $ok,
            'php'       => PHP_VERSION,
            'schema'    => '',
            'db_version'=> '',
            'users'     => 0,
            'route_test'=> 'not run',
            'monetag'   => 'off',
            'last_ad'   => '—',
            'last_error'=> '—',
        ];
        if (!$ok) { $out['last_error'] = 'Tracearn database unreachable — check tracearn/config/app.php.'; return $out; }

        $out['schema']     = (string) (self::rows('SELECT DATABASE() d')[0]['d'] ?? '');
        $out['db_version'] = (string) (self::rows('SELECT VERSION() v')[0]['v'] ?? '');
        $out['users']      = (int) self::num('SELECT COUNT(*) FROM tr_users');
        $out['empty']      = $out['users'] === 0;

        // A live generator test: a real seeded route, checked for shape.
        try {
            $r = \Tracearn\RouteGeneratorService::generate('diag-' . date('YmdH'), 'classic', 0, \Tracearn\Settings::all());
            $pts = $r['public']['points'] ?? [];
            $inBounds = true;
            foreach ($pts as $p) if ($p[0] < 0 || $p[0] > 1 || $p[1] < 0 || $p[1] > 1) $inBounds = false;
            $out['route_test'] = (count($pts) >= 2 && $inBounds)
                ? 'OK — ' . count($pts) . ' nodes, in bounds'
                : 'FAILED — malformed route';
        } catch (Throwable $e) {
            $out['route_test'] = 'FAILED — ' . $e->getMessage();
        }

        $zone = (string) \Tracearn\Settings::get('monetag_zone');
        $out['monetag'] = (int) \Tracearn\Settings::get('ad_enabled') === 1 && $zone !== ''
            ? 'zone ' . $zone : 'off';
        $last = self::rows("SELECT consumed_at FROM tr_ad_claims WHERE status='consumed' ORDER BY consumed_at DESC LIMIT 1");
        $out['last_ad'] = (string) ($last[0]['consumed_at'] ?? '—');
        $err = self::rows("SELECT detail,created_at FROM tr_security_events WHERE kind='client_error' ORDER BY id DESC LIMIT 1");
        $out['last_error'] = $err ? mb_substr((string) $err[0]['detail'], 0, 160) : '—';

        return $out;
    }

    /** Operator balance adjustment — through the app's own ledger, always. */
    public static function adjust(int $uid, int $points, float $cash, string $admin, string $note, ?string $requestId=null): array
    {
        if (!self::available()) throw new RuntimeException('Tracearn is unavailable.');
        if ($points === 0 && abs($cash) < 0.005) throw new DomainException('Nothing to change.');

        $ref = 'admin-' . $uid . '-' . ($requestId ? hash('sha256',$admin.'|'.$requestId) : bin2hex(random_bytes(12)));
        return \Tracearn\DB::transaction(static function () use ($uid, $points, $cash, $admin, $note, $ref) {
            \Tracearn\DB::user($uid, true);
            if ($points !== 0) \Tracearn\EconomyService::change($uid, $points, 'admin_adjust', $ref . '-p');
            if (abs($cash) >= 0.005) \Tracearn\EconomyService::cash($uid, $cash, 'admin_adjust', $ref . '-c');
            \Tracearn\AdminService::log($admin, 'balance_adjust',
                ['user' => $uid], ['points' => $points, 'cash' => $cash, 'note' => $note]);
            \Tracearn\NotificationService::send($uid, $ref, 'Balance updated', mb_substr($note, 0, 200));
            return ['ok' => true];
        });
    }

    public static function setStatus(int $uid, string $status, string $admin): array
    {
        if (!in_array($status, ['active', 'restricted', 'suspended'], true)) throw new DomainException('Unknown status.');
        $db = self::db();
        if (!$db) throw new RuntimeException('Tracearn is unavailable.');
        return \Tracearn\DB::transaction(static function()use($uid,$status,$admin){
            $old=\Tracearn\DB::user($uid,true);
            \Tracearn\DB::query('UPDATE tr_users SET status=? WHERE id=?',[$status,$uid]);
            \Tracearn\AdminService::log($admin,'user_status',['user'=>$uid,'status'=>$old['status']],['status'=>$status]);
            return ['ok'=>true];
        });
    }
}
