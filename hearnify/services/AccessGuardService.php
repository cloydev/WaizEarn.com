<?php
declare(strict_types=1);

/**
 * Who is allowed through a closed door, and what the ad guard is told about them.
 *
 * ── THE PROBLEM ───────────────────────────────────────────────────────────
 * Hearnify runs on its own cookie (session_name 'hearnify_session'), so the
 * dashboard's `$_SESSION['dashboard_auth']` is simply not visible here — an
 * operator signed into the dashboard is, as far as this app is concerned, an
 * anonymous listener. That is why maintenance used to lock the operator out of
 * the very app they had just closed in order to fix it.
 *
 * ── THE ANSWER ────────────────────────────────────────────────────────────
 * One admin identity, resolved from three routes, in this order:
 *
 *   1. LOCAL DEMO — `?demo=1` on localhost. Already how Hearnify's demo
 *      listener is opened; it now also counts as the operator.
 *   2. LOCAL OPEN-AS — `?demo_as=<telegram id | #row id | username>`, gated
 *      exactly the way Learnify's is (Host AND remote address must both be this
 *      machine, and demo mode must already be on). It opens the app as a REAL
 *      listener, which is the only honest way to check what that person sees.
 *   3. A SIGNED ADMIN TICKET — `?hf_admin=<ticket>` minted by the dashboard
 *      with mintTicket(). This is the one that works on the live host, where
 *      route 1 and 2 refuse by design.
 *
 * All three land on the SAME latch, so everything downstream — the maintenance
 * bypass, the edge indicator, the ad-guard exemption — asks one question.
 *
 * ── WHY A TICKET AND NOT A SHARED SESSION ─────────────────────────────────
 * Sharing a session between the dashboard and a Telegram Mini App means
 * loosening a cookie that is deliberately tight. A ticket is a short-lived
 * bearer string, signed with a secret that only ever exists on the server, and
 * it expires by itself. Nothing about the dashboard's own session has to move.
 */
final class AccessGuardService
{
    /** A ticket is worth half an hour. Long enough to look; short enough to lose. */
    private const TICKET_TTL = 1800;

    /** How long the latch survives once a ticket has been accepted. */
    private const VIEW_TTL = 7200;

    /* ===================================================================== */
    /*  THE TICKET                                                            */
    /* ===================================================================== */

    /**
     * The signing secret.
     *
     * Config first, so an operator can set one explicitly. Otherwise derived
     * from two values that already exist, are already server-only, and are
     * already different on every install — the bot token and the schema name.
     * A derived secret is better than a constant one and far better than a
     * feature nobody can turn on because it needs a file edit first.
     */
    public static function ticketSecret(): string
    {
        $explicit = trim((string) hfConfig('admin_ticket_secret', ''));
        if ($explicit !== '') return $explicit;
        return hash('sha256', 'hearnify-admin-ticket|'
            . (string) hfConfig('telegram_bot_token', '')
            . '|' . (string) hfConfig('db_name', ''));
    }

    /**
     * Mint a ticket. The dashboard calls this to build an "Open Hearnify as
     * admin" link: index.php?demo=1&hf_admin=<ticket>
     *
     * @param string $openAs optional listener to open the app as, same syntax
     *                       as ?demo_as= (telegram id, #row id, or username).
     */
    public static function mintTicket(string $openAs = '', int $ttlSeconds = self::TICKET_TTL): string
    {
        $expires = time() + max(60, min(86400, $ttlSeconds));
        $openAs = mb_substr(trim($openAs), 0, 40);
        $payload = $expires . '.' . rawurlencode($openAs);
        $sig = hash_hmac('sha256', $payload, self::ticketSecret());
        return $payload . '.' . $sig;
    }

    /** Verify a ticket. Returns the `open_as` string, or null when invalid. */
    public static function readTicket(string $ticket): ?string
    {
        $parts = explode('.', trim($ticket));
        if (count($parts) !== 3) return null;
        [$expires, $openAs, $sig] = $parts;
        if (!ctype_digit($expires) || (int) $expires <= time()) return null;
        $expected = hash_hmac('sha256', $expires . '.' . $openAs, self::ticketSecret());
        if (!hash_equals($expected, $sig)) return null;
        return rawurldecode($openAs);
    }

    /* ===================================================================== */
    /*  LOCAL ROUTES                                                          */
    /* ===================================================================== */

    /** Is this request coming from the machine the code is running on? */
    public static function isLocalRequest(): bool
    {
        require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
        if (!waizLocalDemoRequest()) return false;
        try { return waizLocalDemoDatabase(getHearnifyDB()); }
        catch (Throwable $e) { return false; }
    }

    /**
     * Telegram id, #row id, or username → hf_users.id. 0 when nothing matches.
     * The bare-number order matches Learnify's: a number is a Telegram id
     * first, because that is what a sign-in actually binds to.
     */
    public static function resolveListener(string $who): int
    {
        $who = trim($who);
        if ($who === '' || !hfHasDatabase()) return 0;
        try {
            $db = getHearnifyDB();
            if (preg_match('/^#(\d+)$/', $who, $m)) {
                $st = $db->prepare('SELECT id FROM hf_users WHERE id = ? LIMIT 1');
                $st->execute([(int) $m[1]]);
                return (int) ($st->fetchColumn() ?: 0);
            }
            if (ctype_digit($who)) {
                $st = $db->prepare('SELECT id FROM hf_users WHERE telegram_id = ? ORDER BY id DESC LIMIT 1');
                $st->execute([$who]);
                $id = (int) ($st->fetchColumn() ?: 0);
                if ($id > 0) return $id;
                $st = $db->prepare('SELECT id FROM hf_users WHERE id = ? LIMIT 1');
                $st->execute([(int) $who]);
                return (int) ($st->fetchColumn() ?: 0);
            }
            $st = $db->prepare('SELECT id FROM hf_users WHERE username = ? ORDER BY id DESC LIMIT 1');
            $st->execute([ltrim($who, '@')]);
            return (int) ($st->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            error_log('AccessGuardService::resolveListener: ' . $e->getMessage());
            return 0;
        }
    }

    /** Load a listener row into the session, the same shape auth.php builds. */
    private static function openAs(int $userId): bool
    {
        if ($userId <= 0 || !hfHasDatabase()) return false;
        try {
            $st = getHearnifyDB()->prepare('SELECT id,telegram_id,username,first_name,last_name,photo_url,
                                                   language_code AS language,country_code,currency_code,
                                                   points_balance AS points,tickets_balance AS tickets,cash_balance
                                              FROM hf_users WHERE id = ? LIMIT 1');
            $st->execute([$userId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) return false;
            $_SESSION['hf_user'] = $row + ['cycles_today' => 0, 'streak' => 0, 'fragments' => 0];
            $_SESSION['hf_admin_open_as'] = $userId;
            return true;
        } catch (Throwable $e) {
            error_log('AccessGuardService::openAs: ' . $e->getMessage());
            return false;
        }
    }

    /* ===================================================================== */
    /*  THE LATCH                                                             */
    /* ===================================================================== */

    /**
     * Resolve admin identity for this request and latch it.
     *
     * Called from bootstrap.php, which runs before index.php's maintenance
     * guard — that ordering is the whole point, because the guard reads the
     * latch through waizMaintenanceAdminView().
     */
    public static function boot(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        if (session_status() !== PHP_SESSION_ACTIVE) return;

        // Route 3 first: a ticket is the only route that works off this machine,
        // and accepting it must not depend on local demo being on.
        $ticket = trim((string) ($_GET['hf_admin'] ?? ''));
        if ($ticket !== '') {
            $openAs = self::readTicket($ticket);
            if ($openAs !== null) {
                $_SESSION['hf_demo_forced'] = true;
                self::grant();
                if ($openAs !== '') {
                    $target = self::resolveListener($openAs);
                    if ($target > 0) self::openAs($target);
                }
            }
        }

        // Route 1: ?demo=1 on this machine. index.php sets the same flag a few
        // lines later; setting it here too is what lets the maintenance guard
        // see it, because that guard runs first.
        if ((string) ($_GET['demo'] ?? '') === '1' && self::isLocalRequest()) {
            $_SESSION['hf_demo_forced'] = true;
            if (!isset($_GET['demo_as'])) unset($_SESSION['hf_user'], $_SESSION['hf_admin_open_as']);
            self::grant();
        }

        // Route 2: ?demo_as=… on this machine, once demo mode is already on.
        if (isset($_GET['demo_as']) && self::isLocalRequest() && !empty($_SESSION['hf_demo_forced'])) {
            $who = trim((string) $_GET['demo_as']);
            if ($who === '' || strtolower($who) === 'off') {
                unset($_SESSION['hf_user'], $_SESSION['hf_admin_open_as']);
            } else {
                $target = self::resolveListener($who);
                if ($target > 0) { self::openAs($target); self::grant(); }
            }
        }

        // Route 4: the signed-in listener IS one of the operator's Telegram
        // ids. The only route that works from a phone with no dashboard, and
        // the one the Access screen has been configuring all along.
        if (self::isConfiguredAdmin()) self::grant();

        // An already-latched admin keeps the maintenance grant alive across
        // navigations, so the bypass does not evaporate on the second screen.
        if (self::isAdminViewer()) self::grant();
    }

    /** Record the admin view for the shared maintenance guard. */
    private static function grant(): void
    {
        $_SESSION['hf_admin_view'] = time() + self::VIEW_TTL;
        $path = dirname(HEARNIFY_ROOT) . '/shared/maintenance.php';
        if (is_file($path)) {
            require_once $path;
            waizMaintenanceGrantAdminView('hearnify', self::VIEW_TTL);
        }
    }

    /**
     * Is the signed-in listener on the operator's own list?
     *
     * Reads hf_reward_settings, which the dashboard's Access screen writes:
     * `admin_demo_bypass` (the master switch) and `admin_demo_ids` (a comma
     * list of Telegram ids). Matching is on the TELEGRAM id, never on the row
     * id — a row id is reassigned when a listener is deleted and recreated,
     * and handing the admin view to whoever inherits it is not a mistake worth
     * risking for the convenience.
     */
    public static function isConfiguredAdmin(): bool
    {
        // Memoised per request: isAdminViewer() is asked several times on a
        // page and hfSettings() reads the whole settings table every call.
        // Keyed on the id, so a ?demo_as switch is not answered out of the
        // previous listener's cache.
        static $seen = [];
        $tg = (int) ($_SESSION['hf_user']['telegram_id'] ?? 0);
        if (array_key_exists($tg, $seen)) return $seen[$tg];
        return $seen[$tg] = self::resolveConfiguredAdmin($tg);
    }

    private static function resolveConfiguredAdmin(int $tg): bool
    {
        if ($tg <= 0) return false;
        $settings = hfSettings();
        if ((int) ($settings['admin_demo_bypass'] ?? 1) !== 1) return false;
        $ids = preg_split('/[^0-9]+/', (string) ($settings['admin_demo_ids'] ?? '')) ?: [];
        foreach ($ids as $id) if ($id !== '' && (int) $id === $tg) return true;
        return false;
    }

    /** Which edge the indicator sits on. Operator-set; right by default. */
    public static function badgeEdge(): string
    {
        return ((string) (hfSettings()['admin_stage_badge_side'] ?? 'right') === 'left') ? 'left' : 'right';
    }

    /** The one question everything downstream asks. */
    public static function isAdminViewer(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return false;
        $until = (int) ($_SESSION['hf_admin_view'] ?? 0);
        if ($until > time()) return true;
        if ($until > 0) unset($_SESSION['hf_admin_view']);
        // Local demo on this machine is always the operator, latch or not: it
        // cannot be reached from anywhere else.
        if (!empty($_SESSION['hf_demo_forced']) && self::isLocalRequest()) return true;
        // And the operator's own account, wherever they are opening it from.
        return self::isConfiguredAdmin();
    }

    /**
     * What the client renders on the edge of the phone frame.
     *
     * `active` is false for everyone who is not an admin, and false for an
     * admin when nothing is closed — so the client can render this
     * unconditionally and it simply will not appear.
     */
    public static function adminBadge(): array
    {
        $off = ['admin' => false, 'active' => false, 'kind' => '', 'label' => '',
                'message' => '', 'until' => 0, 'starts_at' => 0, 'edge' => 'right', 'open_as' => 0];
        if (!self::isAdminViewer()) return $off;
        $path = dirname(HEARNIFY_ROOT) . '/shared/maintenance.php';
        if (!is_file($path)) return ['admin' => true] + array_slice($off, 1);
        require_once $path;
        $badge = waizMaintenanceAdminBadge('hearnify');
        return [
            'admin'     => true,
            'active'    => !empty($badge['active']),
            'kind'      => (string) $badge['kind'],
            'label'     => (string) $badge['label'],
            'message'   => (string) $badge['message'],
            'until'     => (int) $badge['until'],
            'starts_at' => (int) $badge['starts_at'],
            // Right by default: the left is where Telegram puts its own back
            // control inside the Mini App frame, and an indicator underneath it
            // is an indicator nobody can read. The operator can still move it.
            'edge'      => self::badgeEdge(),
            'open_as'   => (int) ($_SESSION['hf_admin_open_as'] ?? 0),
        ];
    }

    /* ===================================================================== */
    /*  THE AD GUARD                                                          */
    /* ===================================================================== */

    private static function guardModule(): bool
    {
        $path = dirname(HEARNIFY_ROOT) . '/shared/adblock-guard.php';
        if (!is_file($path)) return false;
        require_once $path;
        return function_exists('waizAdGuardBlocked');
    }

    /** Config for the browser module, including the control probe on our origin. */
    public static function adGuardConfig(): array
    {
        if (!self::guardModule()) return ['enabled' => false, 'bypass' => true];
        $base = rtrim((string) hfConfig('base_path', '/waiz/hearnify'), '/');
        $player = (array) ($_SESSION['hf_user'] ?? []);
        $localeHint = waizAdGuardLocaleHint((string) ($player['country_code'] ?? ''), (string) ($player['language'] ?? $player['language_code'] ?? ''));
        return waizAdGuardClientConfig(
            'hearnify',
            $base . '/api/adguard.php',
            // Our own origin. Without this answering, nothing is ever blocked.
            $base . '/images/hearnify-logo.ico',
            self::isAdminViewer()
        ) + ['message' => waizAdGuardMessage('Hearnify'), 'locale_hint' => $localeHint];
    }

    /** Record a browser report and answer with the verdict. */
    public static function adGuardReport(array $report, array $user): array
    {
        if (!self::guardModule()) return ['blocked' => false, 'signals' => 0, 'threshold' => 0];
        $flags = waizAdGuardRecordVerdict('hearnify', $report, (string) (int) ($user['id'] ?? 0));
        if (!empty($flags['blocked'])) self::logSecurityEvent($user, $report, $flags);
        if (self::isAdminViewer()) $flags['blocked'] = false;
        return $flags + ['message' => waizAdGuardMessage('Hearnify')];
    }

    /** Is this listener currently barred from earning? */
    public static function adGuardBlocked(array $user): bool
    {
        if (!self::guardModule()) return false;
        return waizAdGuardBlocked('hearnify', (string) (int) ($user['id'] ?? 0), self::isAdminViewer());
    }

    /**
     * A durable trail for the dashboard. The session and the shared file are
     * both short-lived by design; hf_security_events is where an operator can
     * see that a payout request came from a device that never loaded an ad.
     */
    private static function logSecurityEvent(array $user, array $report, array $flags): void
    {
        if (!hfHasDatabase()) return;
        try {
            $db = getHearnifyDB();
            if ($db->inTransaction()) return;
            $db->prepare('INSERT INTO hf_security_events(user_id,event_type,severity,ip_hash,details_json,created_at)
                          VALUES(?,?,?,?,?,NOW())')
               ->execute([
                   ((int) ($user['id'] ?? 0)) ?: null,
                   'adguard_blocked',
                   'high',
                   hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')),
                   json_encode(['signals' => $flags['signals'] ?? 0,
                                'control' => (string) ($report['control'] ?? ''),
                                'probes'  => array_slice((array) ($report['probes'] ?? []), 0, 8)],
                               JSON_UNESCAPED_SLASHES),
               ]);
        } catch (Throwable $e) {
            error_log('AccessGuardService::logSecurityEvent: ' . $e->getMessage());
        }
    }
}
