<?php
declare(strict_types=1);

require_once __DIR__ . '/DashboardBalanceService.php';

/**
 * The same person, across the three apps.
 *
 * Learnify, Hearnify and PaldEarn each keep their own user table in their own
 * database, so a single person who plays all three is three unrelated rows.
 * The one thing they share is the Telegram id they signed in with, which makes
 * it the only honest join key available.
 *
 * This exists so the User Manager View can answer "what else is this account?"
 * instead of pretending the app you happen to be looking at is the whole story.
 */
final class DashboardIdentityService
{
    /**
     * Every account in the OTHER apps that shares this Telegram id, with the
     * balances that app defines — so each linked card is described in its own
     * app's currencies rather than in Learnify's.
     *
     * A zero or empty Telegram id returns nothing: it would otherwise match
     * every account that never linked Telegram at all.
     */
    public static function linked(string $telegramId, string $exceptApp = ''): array
    {
        $tg = trim($telegramId);
        if ($tg === '' || $tg === '0' || !ctype_digit($tg)) return [];

        $out = [];
        foreach (['learnify', 'hearnify', 'paldearn', 'tracearn'] as $app) {
            if ($app === $exceptApp) continue;
            try {
                $row = self::findByTelegram($app, $tg);
                if (!$row) continue;
                $row['app'] = $app;
                try { $row['balances'] = DashboardBalanceService::snapshot($app, (int) $row['id']); }
                catch (Throwable $e) { $row['balances'] = []; }
                $out[] = $row;
            } catch (Throwable $e) {
                // One app's database being unreachable must not blank the others.
                error_log('Linked accounts (' . $app . '): ' . $e->getMessage());
            }
        }
        return $out;
    }

    private static function findByTelegram(string $app, string $tg): ?array
    {
        if ($app === 'hearnify') {
            if (!hfHasDatabase()) return null;
            $s = getHearnifyDB()->prepare('SELECT id, username, first_name, status, created_at, last_seen_at AS last_seen
                                             FROM hf_users WHERE telegram_id = ? LIMIT 1');
            $s->execute([$tg]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            if (!$r) return null;
            return ['id' => (int) $r['id'], 'label' => 'Hearnify',
                    'name' => $r['username'] ? '@' . $r['username'] : ($r['first_name'] ?: 'Listener'),
                    'status' => (string) $r['status'], 'created_at' => (string) $r['created_at'],
                    'last_seen' => (string) ($r['last_seen'] ?? '')];
        }
        if ($app === 'tracearn') {
            require_once __DIR__ . '/TracearnAdminService.php';
            if (!TracearnAdminService::available()) return null;
            $r = \Tracearn\DB::one('SELECT id, username, status, created_at, last_seen FROM tr_users WHERE telegram_id = ? LIMIT 1', [$tg]);
            if (!$r) return null;
            return ['id' => (int) $r['id'], 'label' => 'Tracearn',
                    'name' => (string) ($r['username'] ?: 'Explorer'), 'status' => (string) $r['status'],
                    'created_at' => (string) $r['created_at'], 'last_seen' => (string) ($r['last_seen'] ?? '')];
        }
        if ($app === 'paldearn') {
            require_once __DIR__ . '/BotManagementService.php';
            $s = BotManagementService::paldDb()->prepare('SELECT id, username, created_at, last_seen FROM pe_users WHERE tg_id = ? LIMIT 1');
            $s->execute([$tg]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            if (!$r) return null;
            return ['id' => (int) $r['id'], 'label' => 'PaldEarn',
                    'name' => (string) ($r['username'] ?: 'Player'), 'status' => 'active',
                    'created_at' => (string) $r['created_at'], 'last_seen' => (string) ($r['last_seen'] ?? '')];
        }
        $s = getDB()->prepare('SELECT id, username, user_code, status, created_at, last_seen
                                 FROM users WHERE COALESCE(NULLIF(telegram_id,0), tg_user_id) = ? LIMIT 1');
        $s->execute([$tg]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        return ['id' => (int) $r['id'], 'label' => 'Learnify',
                'name' => (string) ($r['username'] ?: $r['user_code'] ?: 'User'),
                'status' => (string) $r['status'], 'created_at' => (string) $r['created_at'],
                'last_seen' => (string) ($r['last_seen'] ?? '')];
    }
}
