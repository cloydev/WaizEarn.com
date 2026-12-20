<?php
declare(strict_types=1);

/**
 * The whole company's people, in one list.
 *
 * Each app owns its own database and its own user table, so "everyone at Waiz"
 * is not a query — it is four queries and a merge. The only honest join key is
 * the **Telegram id**, because that is the one thing the same human carries
 * between apps; internal row ids are per-app and must never be assumed equal
 * (Tracearn's spec §75 says exactly this, and it is true of the other three).
 *
 * A person who plays three apps is ONE row here, with three app badges. A row
 * with no Telegram id cannot be merged with anything, so it stays separate —
 * that is a limit of the data, not a bug, and the count says so.
 */
final class CompanyDirectoryService
{
    public const APPS = [
        'learnify' => ['label' => 'Learnify', 'logo' => '../learnify/images/learnify-logo-256.png'],
        'hearnify' => ['label' => 'Hearnify', 'logo' => '../hearnify/images/hearnify-logo.ico'],
        'paldearn' => ['label' => 'Pald Earn', 'logo' => '../paldearn/assets/fallback/logo.svg?v=20261020'],
        'tracearn' => ['label' => 'Tracearn', 'logo' => '../tracearn/assets/logo.webp'],
    ];

    /**
     * Headline counts per app plus the merged company total.
     *
     * `people` is deliberately NOT the sum of the app counts: someone on three
     * apps is one person. Presenting the sum would inflate the company's real
     * size by however many of its players are loyal, which is exactly backwards.
     */
    public static function summary(): array
    {
        $apps = [];
        $tg = [];
        $noTelegram = 0;

        foreach (array_keys(self::APPS) as $app) {
            [$rows, $error] = self::fetch($app, '', 100000);
            $apps[$app] = [
                'label'  => self::APPS[$app]['label'],
                'logo'   => self::APPS[$app]['logo'],
                'users'  => $error ? 0 : count($rows),
                'error'  => $error,
            ];
            foreach ($rows as $r) {
                if ($r['telegram_id'] !== '') $tg[$r['telegram_id']] = true;
                else $noTelegram++;
            }
        }

        $accounts = 0;
        foreach ($apps as $a) $accounts += (int) $a['users'];

        return [
            'apps'         => $apps,
            'accounts'     => $accounts,               // rows across all databases
            'people'       => count($tg) + $noTelegram, // merged by Telegram id
            'linked'       => count($tg),
            'no_telegram'  => $noTelegram,
        ];
    }

    /**
     * The merged directory.
     *
     * @return array{rows:array,errors:array}
     */
    public static function directory(string $search = '', int $limit = 120): array
    {
        $people = [];
        $errors = [];
        $limit = max(1, min(500, $limit));

        foreach (array_keys(self::APPS) as $app) {
            [$rows, $error] = self::fetch($app, $search, $limit);
            if ($error) { $errors[$app] = $error; continue; }

            foreach ($rows as $r) {
                // Telegram id is the merge key. Without one the account can only
                // ever be itself, so it is keyed by app+id to stay distinct.
                $key = $r['telegram_id'] !== '' ? 'tg:' . $r['telegram_id'] : $app . ':' . $r['id'];
                if (!isset($people[$key])) {
                    $people[$key] = [
                        'key'         => $key,
                        'telegram_id' => $r['telegram_id'],
                        'name'        => $r['name'],
                        'apps'        => [],
                        'last_seen'   => $r['last_seen'],
                        'created_at'  => $r['created_at'],
                    ];
                }
                $people[$key]['apps'][$app] = [
                    'id'     => $r['id'],
                    'name'   => $r['name'],
                    'status' => $r['status'],
                    'points' => $r['points'],
                    'cash' => $r['cash'],
                    'cash_label' => $r['cash_label'],
                    'activity' => $r['activity'],
                ];
                // Show the most recent activity anywhere, not the last app read.
                if ($r['last_seen'] > $people[$key]['last_seen']) $people[$key]['last_seen'] = $r['last_seen'];
                if ($people[$key]['created_at'] === '' || ($r['created_at'] !== '' && $r['created_at'] < $people[$key]['created_at'])) $people[$key]['created_at'] = $r['created_at'];
                if ($people[$key]['name'] === '') $people[$key]['name'] = $r['name'];
            }
        }

        usort($people, static fn(array $a, array $b): int => strcmp((string) $b['last_seen'], (string) $a['last_seen']));
        return ['rows' => array_slice(array_values($people), 0, $limit), 'errors' => $errors];
    }

    /**
     * One app's users, normalised.
     *
     * Every app is queried through its OWN connection. A failure returns a
     * message rather than throwing, so one unreachable database degrades that
     * app's column instead of emptying the whole directory.
     *
     * @return array{0:array,1:string}  [rows, errorMessage]
     */
    private static function fetch(string $app, string $search, int $limit): array
    {
        $like = '%' . $search . '%';
        $digits = ctype_digit($search) ? $search : '0';

        try {
            switch ($app) {
                case 'learnify':
                    $sql = "SELECT u.id, u.username AS name, COALESCE(NULLIF(u.telegram_id,0), u.tg_user_id) AS tg,
                                   u.status, u.last_seen, u.created_at, u.points, u.waiz_cash AS cash,
                                   COALESCE(a.correct,0) AS activity, 'Waiz Cash' AS cash_label
                            FROM users u LEFT JOIN (SELECT user_id,SUM(correct_count) correct FROM user_quiz_sessions GROUP BY user_id) a ON a.user_id=u.id";
                    $sql .= $search !== '' ? " WHERE username LIKE ? OR COALESCE(NULLIF(telegram_id,0), tg_user_id) = ?" : '';
                    $sql .= " ORDER BY last_seen DESC LIMIT {$limit}";
                    $st = getDB()->prepare($sql);
                    $st->execute($search !== '' ? [$like, $digits] : []);
                    return [self::normalise($st->fetchAll(PDO::FETCH_ASSOC)), ''];

                case 'hearnify':
                    if (!function_exists('hfHasDatabase') || !hfHasDatabase()) return [[], 'Database not connected'];
                    $sql = "SELECT u.id, COALESCE(NULLIF(u.username,''), u.first_name) AS name, u.telegram_id AS tg,
                                   u.status, u.last_seen_at AS last_seen, u.created_at, u.points_balance AS points,
                                   u.cash_balance AS cash, COALESCE(a.minutes,0) AS activity, 'Hearn Cash' AS cash_label
                            FROM hf_users u LEFT JOIN (SELECT user_id,FLOOR(COALESCE(SUM(cycle_seconds),0)/60) minutes FROM hf_listen_cycles WHERE status='claimed' GROUP BY user_id) a ON a.user_id=u.id";
                    $sql .= $search !== '' ? " WHERE username LIKE ? OR telegram_id = ?" : '';
                    $sql .= " ORDER BY last_seen_at DESC LIMIT {$limit}";
                    $st = getHearnifyDB()->prepare($sql);
                    $st->execute($search !== '' ? [$like, $digits] : []);
                    return [self::normalise($st->fetchAll(PDO::FETCH_ASSOC)), ''];

                case 'paldearn':
                    require_once __DIR__ . '/BotManagementService.php';
                    $sql = "SELECT u.id, u.username AS name, u.tg_id AS tg, 'active' AS status, u.last_seen, u.created_at,
                                   u.points, 0 AS cash, COALESCE(a.runs,0) AS activity, '' AS cash_label
                            FROM pe_users u LEFT JOIN (SELECT user_id,SUM(runs) runs FROM pe_daily_v2 GROUP BY user_id) a ON a.user_id=u.id";
                    $sql .= $search !== '' ? " WHERE username LIKE ? OR tg_id = ?" : '';
                    $sql .= " ORDER BY last_seen DESC LIMIT {$limit}";
                    $st = BotManagementService::paldDb()->prepare($sql);
                    $st->execute($search !== '' ? [$like, $digits] : []);
                    return [self::normalise($st->fetchAll(PDO::FETCH_ASSOC)), ''];

                case 'tracearn':
                    require_once __DIR__ . '/TracearnAdminService.php';
                    if (!TracearnAdminService::available()) return [[], 'Database not connected'];
                    $sql = "SELECT id, CONCAT(display_name,' · @',username) AS name, telegram_id AS tg, status, last_seen, created_at,
                                   points, trace_cash AS cash, total_routes AS activity, 'Trace Cash' AS cash_label FROM tr_users";
                    $sql .= $search !== '' ? " WHERE CONCAT(display_name,' @',username) LIKE ? OR telegram_id = ?" : '';
                    $sql .= " ORDER BY last_seen DESC LIMIT {$limit}";
                    $st = \Tracearn\DB::connection()->prepare($sql);
                    $st->execute($search !== '' ? [$like, $digits] : []);
                    return [self::normalise($st->fetchAll(PDO::FETCH_ASSOC)), ''];
            }
        } catch (Throwable $e) {
            error_log('Company directory (' . $app . '): ' . $e->getMessage());
            return [[], 'Query failed'];
        }
        return [[], 'Unknown app'];
    }

    private static function normalise(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $tg = (string) ($r['tg'] ?? '');
            if ($tg === '0') $tg = '';
            $out[] = [
                'id'          => (int) $r['id'],
                'name'        => (string) ($r['name'] ?? ''),
                'telegram_id' => $tg,
                'status'      => (string) ($r['status'] ?? 'active'),
                'last_seen'   => (string) ($r['last_seen'] ?? ''),
                'created_at'  => (string) ($r['created_at'] ?? ''),
                'points'      => (int) ($r['points'] ?? 0),
                'cash'        => (float) ($r['cash'] ?? 0),
                'cash_label'  => (string) ($r['cash_label'] ?? ''),
                'activity'    => (int) ($r['activity'] ?? 0),
            ];
        }
        return $out;
    }
}
