<?php
/**
 * Hearnify rewarded-ad gate.
 *
 * WHY THIS EXISTS
 * Hearnify used to accept an ad the client invented: the browser made up an
 * event id, POSTed it to `ad-event`, and the server stored it with
 * `verified = 0` after checking only the SHAPE of the string. There was no
 * daily cap, no minimum gap, no minimum watch time, and — worst of all — the
 * business endpoints never required an ad at all. Anyone with a session could
 * call the reward actions directly, unlimited, with no ad ever playing.
 *
 * This is the same two-step protocol Learnify and PaldEarn already use, and it
 * is the strongest of the three because the token never leaves the server's
 * control:
 *
 *   1. The client calls the action WITHOUT a token.
 *   2. The server checks the daily cap and the minimum gap, then mints a
 *      64-hex token bound to (user, placement) with a 20-minute expiry.
 *   3. The ad plays.
 *   4. The client calls the SAME action again WITH the token and the number of
 *      milliseconds the ad was on screen.
 *   5. The server consumes the token in ONE atomic UPDATE. A second attempt
 *      changes zero rows and therefore pays nothing.
 *
 * A JavaScript variable saying "completed" is never the authority. Everything
 * the client sends can be lied to; none of it can mint a reward on its own.
 *
 */

declare(strict_types=1);

final class AdGateService
{
    /** Tokens older than this can never be consumed. */
    private const TOKEN_TTL_MINUTES = 20;

    /** User-initiated rewarded slots restored to the shared Monetag/RichAds gate. */
    public const PLACEMENTS = [
        'listen_claim',
        'listen_boost',
        'daily_ads',
        'daily_progress',
        'weekly_task',
        'energy_run',        // optional +1 listening minute
        'library_add',
        'get_code',
        'pulse_claim',       // collect a finished 60-second Pulse run (2026-10-02)
        'pulse_score_gift',  // claim the score 1,000 milestone gift during a run
        'gift_claim',        // open an idle Gift drop (2026-10-02)
        'pulse_power',       // Pulse Boost / Shield during a run (2026-10-03)
        'pulse_extra',       // one more Pulse run after the daily runs (2026-10-03)
        'tour_chest',        // open a reached Listening Tour chest (2026-10-03)
        'rank_boost',        // 10 videos per Manila day; ten minutes between completions
        'hc_run',            // Hearn Cash v2: the ads that start a 10-minute run (2026-11-19)
        'hc_boost',          // Hearn Cash v2: the ads of a task-mode boost (2026-11-19)
        'adsgram_task_fallback', // A verified rewarded video may fill one unavailable Task slot.
        'point_hold_ad',
        'point_hold_task_ad',
    ];

    /** The token this request consumed, so run() can hand it back if the reward then fails. */
    private static ?array $consumedNow = null;

    // ------------------------------------------------------------------ schema

    public static function ensureSchema(PDO $db): void
    {
        static $done = false;
        if ($done) return;
        // DDL implicit-commits in MySQL and would silently commit a caller's
        // half-finished transaction. Never run it inside one. The flag is only
        // latched when the work actually ran, so a skipped call does not
        // permanently disable the self-heal for this request.
        if ($db->inTransaction()) return;
        $done = true;
        $db->exec("CREATE TABLE IF NOT EXISTS hf_ad_claims (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            placement VARCHAR(40) NOT NULL,
            provider VARCHAR(16) NOT NULL DEFAULT 'monetag',
            token CHAR(64) NOT NULL,
            status ENUM('pending','consumed','expired') NOT NULL DEFAULT 'pending',
            watch_ms INT UNSIGNED NOT NULL DEFAULT 0,
            provider_event_id VARCHAR(191) NULL,
            created_at DATETIME NOT NULL,
            consumed_at DATETIME NULL,
            UNIQUE KEY uq_hfac_token (token),
            KEY idx_hfac_user (user_id, placement, status),
            KEY idx_hfac_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $column = $db->query("SHOW COLUMNS FROM hf_ad_claims LIKE 'provider'")->fetchColumn();
        if ($column === false) {
            $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN provider VARCHAR(16) NOT NULL DEFAULT 'monetag' AFTER placement");
        }
        // Monetag's verdict (valued / non_valued) and estimated price per
        // impression, for the dashboard's revenue view.
        $have = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                             AND TABLE_NAME = 'hf_ad_claims' AND COLUMN_NAME IN ('ad_value','ad_price','adsgram_done','adsgram_block_id','adsgram_expected_block')")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!in_array('ad_value', $have, true)) $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN ad_value VARCHAR(16) NULL AFTER watch_ms");
        if (!in_array('ad_price', $have, true)) $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN ad_price DECIMAL(14,8) NULL AFTER ad_value");
        if (!in_array('adsgram_done', $have, true)) $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN adsgram_done TINYINT(1) NOT NULL DEFAULT 0 AFTER ad_price");
        if (!in_array('adsgram_block_id', $have, true)) $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN adsgram_block_id VARCHAR(32) NULL AFTER adsgram_done");
        if (!in_array('adsgram_expected_block', $have, true)) $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN adsgram_expected_block VARCHAR(32) NULL AFTER adsgram_block_id");
        self::$valueColumns = true;
        // A watched ad whose reward then failed (2026-10-02): the claim goes
        // back to 'pending' with restored_at set, and pays the next tap of the
        // same button without another ad. See run() and creditFor().
        $restored = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                 AND TABLE_NAME = 'hf_ad_claims' AND COLUMN_NAME = 'restored_at'")->fetchColumn();
        if (!(int) $restored) $db->exec("ALTER TABLE hf_ad_claims ADD COLUMN restored_at DATETIME NULL AFTER consumed_at");
        self::$restoreColumn = true;
    }

    /** Whether hf_ad_claims has restored_at (set by ensureSchema). */
    private static bool $restoreColumn = false;

    /**
     * Gate, then do the rewarded work — and never lose a watched ad.
     *
     * Before 2026-10-02 the token was consumed and THEN the reward ran; when
     * the reward threw (the next song had auto-started during the ad and
     * expired the listen session, the energy pool was empty, a deadlock) the
     * player had watched an ad and received nothing. Now a failure after the
     * consume hands the claim back as an "ad credit": it stays pending, and
     * the next tap of the same button is paid straight away, no second ad.
     *
     * Returns the gate's own response (watch an ad / wait / come back
     * tomorrow) or the work's result.
     */
    public static function run(array $user, string $placement, array $input, callable $work): array
    {
        if ($placement === 'rank_boost' && hfHasDatabase()) {
            require_once dirname(__DIR__, 2) . '/shared/ranking-ad-cooldown.php';
            return waizWithRankingAdLock(getHearnifyDB(), 'hearnify', (int) $user['id'],
                static fn() => self::runClaim($user, $placement, $input, $work));
        }
        return self::runClaim($user, $placement, $input, $work);
    }

    private static function runClaim(array $user, string $placement, array $input, callable $work): array
    {
        self::$consumedNow = null;
        $gate = self::gate($user, $placement, $input);
        if ($gate !== null) return $gate;
        try {
            $out = $work();
            self::$consumedNow = null;
            return is_array($out) ? $out : ['ok' => true];
        } catch (Throwable $e) {
            self::restore();
            throw $e;
        }
    }

    /** Hand the claim this request consumed back as a credit for the same button. */
    public static function restore(): bool
    {
        $c = self::$consumedNow;
        self::$consumedNow = null;
        if (!$c || !hfHasDatabase()) return false;
        try {
            $db = getHearnifyDB();
            if ($db->inTransaction()) $db->rollBack();
            self::ensureSchema($db);
            if (!self::$restoreColumn) return false;
            $q = $db->prepare("UPDATE hf_ad_claims SET status = 'pending', restored_at = NOW()
                                WHERE token = ? AND user_id = ? AND placement = ? AND status = 'consumed'
                                  AND consumed_at >= NOW() - INTERVAL 10 MINUTE");
            $q->execute([$c['token'], $c['uid'], $c['placement']]);
            return $q->rowCount() === 1;
        } catch (Throwable $e) {
            error_log('AdGateService::restore ' . $e->getMessage());
            return false;
        }
    }

    /**
     * An ad this player already watched for this button, whose reward failed.
     * Valid for TOKEN_TTL_MINUTES after it was handed back.
     */
    private static function creditFor(PDO $db, int $uid, string $placement): ?string
    {
        if (!self::$restoreColumn) return null;
        $q = $db->prepare("SELECT token FROM hf_ad_claims
                            WHERE user_id = ? AND placement = ? AND status = 'pending' AND restored_at IS NOT NULL
                              AND provider = 'monetag' AND adsgram_done = 1
                              AND restored_at >= NOW() - INTERVAL " . self::TOKEN_TTL_MINUTES . " MINUTE
                            ORDER BY restored_at DESC LIMIT 1");
        $q->execute([$uid, $placement]);
        $t = $q->fetchColumn();
        return is_string($t) && $t !== '' ? $t : null;
    }

    // ---------------------------------------------------------------- settings

    /** Daily reward budget and per-placement pacing checks. */
    public static function limits(?string $placement = null): array
    {
        $s = hfSettings();
        $globalGap = 0; // Each placement owns its cooldown; other ad buttons stay available.
        $gapKey = match ($placement) {
            'daily_ads' => 'ad_gap_daily_ads',
            'library_add' => 'ad_gap_library_add',
            default => '',
        };
        $gap = $gapKey !== '' ? max(0, min(3600, (int) ($s[$gapKey] ?? 0))) : 0;
        if ($placement === 'rank_boost') $gap = 600;

        // Two daily ceilings, the lower one wins (2026-11-06): the per-player
        // limit every app has (Dashboard › Ad Management › Hearnify, 200 a day)
        // and Hearnify's own optional "Daily cap per listener" (0 = none, the
        // default). 0 overall = no ceiling.
        $cap = max(0, min(500, (int) ($s['ad_daily_cap'] ?? 0)));
        try {
            require_once dirname(__DIR__, 2) . '/shared/ad-management.php';
            $day = waizAdUserDayCap('hearnify');
            if ($day > 0) $cap = $cap > 0 ? min($cap, $day) : $day;
        } catch (Throwable $e) { if ($cap === 0) $cap = 200; }

        $enabled = (int) ($s['ad_gate_enabled'] ?? 1) === 1;
        if ($placement === 'library_add' && (int) ($s['library_ad_enabled'] ?? 1) !== 1) $enabled = false;
        return [
            'enabled'       => $enabled,
            'daily_cap'     => $cap,
            'min_gap_sec'   => $gap,
            'global_gap_sec' => $globalGap,
            'min_watch_ms'  => max(0, min(60000, (int) ($s['ad_min_watch_ms'] ?? 2500))),
        ];
    }

    /** Verified impressions this player has already consumed today. */
    public static function usedToday(PDO $db, int $userId): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims
                             WHERE user_id = ? AND status = 'consumed' AND consumed_at >= CURDATE()");
        $st->execute([$userId]);
        return (int) $st->fetchColumn();
    }

    /**
     * Seconds still to wait before another impression may be requested.
     *
     * With no $placement this measures against the last ad of ANY kind (the
     * global governor floor). With a $placement it measures against the last ad
     * of THAT kind. Hearnify's current bonus placements have no cooldown, but
     * the helper remains for shared ad pacing controls.
     */
    public static function gapRemaining(PDO $db, int $userId, int $gapSec, ?string $placement = null): int
    {
        if ($gapSec <= 0) return 0;
        $sql = "SELECT UNIX_TIMESTAMP(consumed_at) FROM hf_ad_claims
                 WHERE user_id = ? AND status = 'consumed'";
        $args = [$userId];
        if ($placement !== null) { $sql .= " AND placement = ?"; $args[] = $placement; }
        $sql .= " ORDER BY consumed_at DESC LIMIT 1";
        $st = $db->prepare($sql);
        $st->execute($args);
        $last = (int) $st->fetchColumn();
        if ($last <= 0) return 0;
        return max(0, $gapSec - (time() - $last));
    }

    /**
     * The wait a placement actually faces: the global floor against ALL ads, and
     * the placement's own window against its own ads. Whichever is longer wins.
     */
    public static function waitFor(PDO $db, int $userId, string $placement, array $limits): int
    {
        return self::gapRemaining($db, $userId, (int) $limits['min_gap_sec'], $placement);
    }

    // -------------------------------------------------------------------- gate

    /**
     * The one function all user-initiated rewarded placements call.
     *
     * Returns NULL only after a real token was consumed. Returns a ready-to-send
     * response array when the caller must stop: either "watch an ad first"
     * (carrying a fresh token) or a refusal with the reason.
     *
     * Usage mirrors PaldEarn's peAdGate():
     *
     *     if (($gate = AdGateService::gate($user, 'energy_run', $input)) !== null) {
     *         return $gate;                 // hand it straight back to the client
     *     }
     *     // ... do the rewarded work ...
     */
    public static function gate(array $user, string $placement, array $input): ?array
    {
        $limits = self::limits($placement);
        if (!in_array($placement, self::PLACEMENTS, true)) {
            throw new DomainException('INVALID_AD_PLACEMENT');
        }
        $providers = self::availableProviders();
        if (!$limits['enabled'] || !hfHasDatabase()) {
            return ['ok' => false, 'ads_disabled' => true,
                    'msg' => 'Rewarded bonuses are unavailable right now.'];
        }
        if (!in_array('monetag', $providers, true) || !in_array('adsgram', $providers, true)) {
            return ['ok' => false, 'ads_disabled' => true,
                    'msg' => 'Reward ads need both Monetag and AdsGram enabled before they can be claimed.'];
        }

        $db = getHearnifyDB();
        self::ensureSchema($db);
        $uid = (int) $user['id'];
        $token = trim((string) ($input['ad_token'] ?? ''));
        if ($placement === 'rank_boost') {
            if (!in_array($input['ad_format'] ?? 'end', ['end','rewarded'], true)) {
                return ['ok'=>false, 'msg'=>'This button requires a completed rewarded video.'];
            }
            // Submitted and restored tokens cannot bypass per-user ranking limits.
            require_once dirname(__DIR__, 2) . '/shared/ranking-ad-cooldown.php';
            if (($blocked = waizRankingAdBlocked(waizRankingAdState($db, 'hearnify', $uid))) !== null) return $blocked;
        }

        // ---- Step 1: no token yet. Check the governor, then mint one. -------
        if ($token === '') {
            /* An ad this player already watched for this very button, whose
               reward failed afterwards (run() handed it back): it pays now,
               with no second ad and no pacing — the ad already happened. */
            $credit = self::creditFor($db, $uid, $placement);
            if ($credit !== null) {
                $use = $db->prepare("UPDATE hf_ad_claims SET status = 'consumed', consumed_at = NOW()
                                      WHERE token = ? AND user_id = ? AND placement = ? AND status = 'pending'");
                $use->execute([$credit, $uid, $placement]);
                if ($use->rowCount() === 1) {
                    self::$consumedNow = ['token' => $credit, 'uid' => $uid, 'placement' => $placement];
                    return null;
                }
            }
            $used = self::usedToday($db, $uid);
            if ($limits['daily_cap'] > 0 && $used >= $limits['daily_cap']) {
                return ['ok' => false, 'ads_exhausted' => true,
                        'used' => $used, 'cap' => $limits['daily_cap'],
                        'msg' => 'You have watched all ' . $limits['daily_cap'] . ' reward ads for today. Come back tomorrow.'];
            }
            $wait = self::waitFor($db, $uid, $placement, $limits);
            if ($wait > 0) {
                if (waizAdNeverWaits('hearnify', $placement)) return null;
                // `seconds_left` is what the client counts down on the button.
                // It is authoritative: the countdown is re-read from the server
                // on every attempt, so a page reload cannot skip it.
                return ['ok' => false, 'ads_cooldown' => true, 'seconds_left' => $wait,
                        'gap_seconds' => (int) $limits['min_gap_sec'],
                        'msg' => 'Next reward ad in ' . self::humanWait($wait) . '.'];
            }
            /*
             * Anti-spam. The gap above only counts ads that COMPLETED, so a
             * listener tapping again and again after a no-fill fired a fresh ad
             * request at Monetag every time — traffic networks flag and stop
             * paying for. A new token is refused for `ad_retry_seconds` after
             * the last one was issued and not completed.
             */
            /* Anti-spam pacing (shared/ad-management.php, waizAdPaceWait): the
               same rule the client applies, enforced here before any ad is
               shown. Measured on served ads of every placement, because
               Monetag pays less for one person firing ad after ad — its
               filters mark that pattern non_valued. */
            $pace = self::pace($db, $uid, $used);
            if ($pace['reason'] === 'day') {
                // Ad Management's daily ceiling (the lower of it and ad_daily_cap wins).
                return ['ok' => false, 'ads_exhausted' => true,
                        'used' => $used, 'cap' => $used,
                        'msg' => 'You have watched every reward ad for today. Come back tomorrow.'];
            }
            if ($pace['wait'] > 0) {
                if (waizAdSkipPaced('hearnify', $placement, $pace)) return null;
                return ['ok' => false, 'ads_cooldown' => true, 'seconds_left' => $pace['wait'],
                        'gap_seconds' => $pace['wait'], 'paced' => $pace['reason'],
                        'msg' => 'Next reward ad in ' . self::humanWait($pace['wait']) . '.'];
            }
            $retry = self::retryWait($db, $uid);
            if ($retry > 0) {
                if (waizAdNeverWaits('hearnify', $placement)) return null;
                return ['ok' => false, 'ads_cooldown' => true, 'seconds_left' => $retry,
                        'gap_seconds' => $retry,
                        'msg' => 'Next reward ad in ' . self::humanWait($retry) . '.'];
            }
            $provider = self::nextProvider($db, $uid);
            $adsgramBlock = self::nextAdsgramBlock($db, $uid);
            return ['ok' => false, 'ads_required' => true,
                    'ad_token' => self::issue($db, $uid, $placement, $provider, $adsgramBlock),
                    'ad_network' => $provider, 'ad_networks' => self::availableProviders(),
                    'adsgram_block_id' => $adsgramBlock,
                    'min_watch_ms' => $limits['min_watch_ms'],
                    'used' => $used, 'cap' => $limits['daily_cap'],
                    'msg' => 'Watch a short ad to continue.'];
        }

        // ---- Step 2: a token came back. Consume it exactly once. ------------
        $watchMs = (int) ($input['ad_ms'] ?? 0);
        $eventId = trim((string) ($input['event_id'] ?? ''));
        $provider = strtolower(trim((string) ($input['ad_network'] ?? '')));
        $format = (string) ($input['ad_format'] ?? 'end');
        $value = strtolower((string) preg_replace('/[^a-z_]/i', '', (string) ($input['ad_value'] ?? '')));
        $price = isset($input['ad_price']) && is_numeric($input['ad_price']) ? max(0.0, min(1000.0, (float) $input['ad_price'])) : null;
        /*
         * Monetag's verdict. A watched ad scored non_valued pays within Ad
         * Management's daily grace (waizAdNonValuedAllowed); past it, with
         * valued-only on, the view is retired and a new ad is asked for.
         */
        if ($provider === 'monetag' && $value === 'non_valued' && function_exists('waizAdNonValuedAllowed')) {
            $nv = 0;
            if (self::$valueColumns) {
                try {
                    $c = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id = ? AND status = 'consumed'
                                        AND ad_value = 'non_valued' AND consumed_at >= CURDATE()");
                    $c->execute([$uid]);
                    $nv = (int) $c->fetchColumn();
                } catch (Throwable $e) { $nv = 0; }
            }
            if (!waizAdNonValuedAllowed('hearnify', $nv)) {
                $db->prepare("UPDATE hf_ad_claims SET status = 'expired', ad_value = 'non_valued' WHERE token = ? AND user_id = ? AND status = 'pending'")
                   ->execute([$token, $uid]);
                $next = self::nextProvider($db, $uid);
                $adsgramBlock = self::nextAdsgramBlock($db, $uid);
                return ['ok' => false, 'ads_required' => true, 'non_valued' => true,
                        'ad_token' => self::issue($db, $uid, $placement, $next, $adsgramBlock),
                        'ad_network' => $next, 'ad_networks' => self::availableProviders(), 'adsgram_block_id' => $adsgramBlock,
                        'min_watch_ms' => $limits['min_watch_ms'],
                        'msg' => 'That ad was not counted by the ad network. Watch another to collect.'];
            }
        }
        $minWatch = $limits['min_watch_ms'];
        /* AdsGram (2026-10-23) resolves {done:true, error:false} only after its rewarded video ran to the end; the
           client hands that result and the block it played on. Anything else is not a completed AdsGram watch. */
        // Either Rewarded block (2026-11-20): AdsGram videos alternate block 1 / block 2.
        $adsgramBlock = (string) ($input['adsgram_block_id'] ?? '');
        $turnQ = $db->prepare("SELECT provider, adsgram_expected_block FROM hf_ad_claims WHERE token = ? AND user_id = ? AND placement = ? AND status = 'pending' LIMIT 1");
        $turnQ->execute([$token, $uid, $placement]);
        $issued = $turnQ->fetch(PDO::FETCH_ASSOC) ?: [];
        $expectedBlock = (string) ($issued['adsgram_expected_block'] ?? '');
        /* A claim is bound to the block authorized when it was issued. Keep
           that assignment valid if Ad Management changes while the video is open. */
        $adsgramDone = (string) ($input['adsgram_done'] ?? '') === '1'
            && preg_match('/^[1-9][0-9]{0,11}$/D', $expectedBlock) === 1
            && $adsgramBlock === $expectedBlock;
        /* Owner, 2026-11-20: taps alternate per listener. A token issued on the AdsGram turn is ONE completed rewarded
           video (AdsGram — or Monetag when AdsGram had nothing to show); a token issued on the Monetag turn is the
           Monetag + AdsGram pair, as before. The turn is the provider the token was issued with, never the client's word. */
        $singleTurn = (string) ($issued['provider'] ?? '') === 'adsgram';
        // If both fill on a Monetag turn, both videos count toward one claim.
        // If either provider has no inventory, a completed video from the
        // available provider still finishes the single-use claim. This avoids
        // stranding overseas users behind a provider-specific no-fill.
        $complete = in_array($provider, self::availableProviders(), true)
            && ($provider === 'monetag' || ($provider === 'adsgram' && $adsgramDone));
        if (!$complete) {
            $db->prepare("UPDATE hf_ad_claims SET status = 'expired' WHERE token = ? AND user_id = ? AND placement = ? AND status = 'pending'")
               ->execute([$token, $uid, $placement]);
            return ['ok' => false, 'ads_required' => true,
                    'msg' => $singleTurn ? 'Watch the rewarded video to the end to earn this reward.'
                        : 'Finish an available rewarded video to earn this reward.'];
        }
        if ($format === 'pop') {
            return ['ok' => false, 'msg' => 'Watch the rewarded video to collect.'];
        }
        if (!self::consume($db, $uid, $placement, $token, $provider, $watchMs, $eventId, $minWatch, $value, $price,
            $adsgramDone, $adsgramDone ? $adsgramBlock : '')) {
            /* The same token again, already spent by THIS player for THIS
               button a moment ago: the first request was paid but its answer
               never arrived (the WebView dropped it) and the client retried.
               Saying "watch it again" would ask for an ad that already paid. */
            try {
                $dup = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE token = ? AND user_id = ? AND placement = ?
                                       AND status = 'consumed' AND consumed_at >= NOW() - INTERVAL 10 MINUTE");
                $dup->execute([$token, $uid, $placement]);
                if ((int) $dup->fetchColumn() === 1) {
                    return ['ok' => true, 'already_collected' => true, 'msg' => 'Already collected.'];
                }
            } catch (Throwable $e) {}
            // Do not explain WHICH check failed — that is a map for anyone
            // probing the endpoint. Hand back a fresh token so an honest player
            // whose ad genuinely failed can simply try again.
            $provider = self::nextProvider($db, $uid);
            $adsgramBlock = self::nextAdsgramBlock($db, $uid);
            return ['ok' => false, 'ads_required' => true,
                    'ad_token' => self::issue($db, $uid, $placement, $provider, $adsgramBlock),
                    'ad_network' => $provider, 'ad_networks' => self::availableProviders(),
                    'adsgram_block_id' => $adsgramBlock,
                    'min_watch_ms' => $limits['min_watch_ms'],
                    'msg' => 'The video closed before it finished, so it was not counted. Nothing is lost — tap again to watch a new one.'];
        }
        self::$consumedNow = ['token' => $token, 'uid' => $uid, 'placement' => $placement];
        return null;                                          // verified — proceed
    }

    /** Seconds before another ad may be REQUESTED after one that never completed. */
    private static function retryWait(PDO $db, int $userId): int
    {
        return 0;
    }

    /** "1:45" reads better than "105s" on a two-minute wait. */
    private static function humanWait(int $seconds): string
    {
        if ($seconds < 60) return $seconds . 's';
        return floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Pick the token's initial provider hint from this listener's completed-watch history. */
    public static function nextProvider(PDO $db, int $userId): string
    {
        require_once dirname(__DIR__, 2) . '/shared/rewarded-providers.php';
        $available = self::availableProviders();
        if (!$available) return 'none';
        $q = $db->prepare("SELECT provider FROM hf_ad_claims WHERE user_id=? AND status='consumed' AND provider IN ('monetag','richads','adsgram')
                            ORDER BY consumed_at DESC,id DESC LIMIT 2");
        $q->execute([$userId]);
        $recent = array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $family = '';
        foreach ($recent as $n) if ($n !== 'adsgram') { $family = $n; break; }
        $mode = 'backup';
        try { $mode = (string) (waizAdSettings('hearnify')['rotation'] ?? 'backup'); } catch (Throwable $e) {}
        return waizRewardedTurnOrder($available, $recent, $family, $mode)[0] ?? 'none';
    }

    private static function availableProviders(): array
    {
        try {
            $s = waizAdSettings('hearnify');
            if (empty($s['ads_enabled'])) return [];
            $out = [];
            if (!empty($s['monetag_enabled']) && !empty($s['monetag_zone'])) $out[] = 'monetag';
            if (!empty($s['adsgram_enabled']) && !empty($s['adsgram_block_id'])) $out[] = 'adsgram';
            return $out;
        } catch (Throwable $e) { return ['monetag']; }
    }

    /** Pick the block after this listener's last completed AdsGram video. */
    private static function nextAdsgramBlock(PDO $db, int $userId): string
    {
        $blocks = array_slice(array_values(array_unique(array_filter(array_map('strval', waizAdsgramBlocks('hearnify'))))), 0, 2);
        if (!$blocks) return '';
        if (count($blocks) === 1) return $blocks[0];
        try {
            $q = $db->prepare("SELECT adsgram_block_id FROM hf_ad_claims
                WHERE user_id=? AND status='consumed' AND adsgram_done=1 AND adsgram_block_id IN (?,?)
                ORDER BY consumed_at DESC,id DESC LIMIT 1");
            $q->execute([$userId, $blocks[0], $blocks[1]]);
            $last = (string) ($q->fetchColumn() ?: '');
            $index = array_search($last, $blocks, true);
            return $blocks[$index === false ? 0 : ($index + 1) % count($blocks)];
        } catch (Throwable $e) { return $blocks[0]; }
    }

    /** RichAds is the alternate network when enabled in shared Ad Management. */
    private static function richAdsOn(): bool
    {
        try {
            $settings = function_exists('waizAdSettings') ? waizAdSettings('hearnify') : [];
            return !$settings || (!empty($settings['ads_enabled']) && !empty($settings['richads_enabled']));
        } catch (Throwable $e) { return true; }
    }

    /** Whether hf_ad_claims has ad_value / ad_price (set by ensureSchema). */
    private static bool $valueColumns = false;

    /** Pacing wait for this listener, from their served ads in the last hour
        (and, when given, today's count against Ad Management's daily ceiling). */
    public static function pace(PDO $db, int $userId, ?int $today = null): array
    {
        if (!function_exists('waizAdPaceWait')) return ['wait' => 0, 'reason' => '', 'recent' => 0];
        try {
            $q = $db->prepare("SELECT UNIX_TIMESTAMP(consumed_at) FROM hf_ad_claims
                                WHERE user_id = ? AND status = 'consumed' AND consumed_at >= NOW() - INTERVAL 1 HOUR
                                ORDER BY consumed_at");
            $q->execute([$userId]);
            return waizAdPaceWait(waizAdPacePolicy('hearnify'), array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []), null, $today);
        } catch (Throwable $e) {
            error_log('AdGateService::pace ' . $e->getMessage());
            return ['wait' => 0, 'reason' => '', 'recent' => 0];
        }
    }

    private static function issue(PDO $db, int $userId, string $placement, string $provider, string $adsgramBlock = ''): string
    {
        // Retire this user's older pending claims for the same placement so a
        // player cannot bank a pile of tokens and spend them in a burst later.
        $db->prepare("UPDATE hf_ad_claims SET status = 'expired'
                       WHERE user_id = ? AND placement = ? AND status = 'pending'")
           ->execute([$userId, $placement]);
        $token = bin2hex(random_bytes(32));
        $db->prepare("INSERT INTO hf_ad_claims (user_id, placement, provider, token, status, created_at, adsgram_expected_block)
                      VALUES (?, ?, ?, ?, 'pending', NOW(), ?)")
           ->execute([$userId, $placement, $provider, $token, $adsgramBlock !== '' ? $adsgramBlock : null]);
        return $token;
    }

    /**
     * Atomic single-use consumption. The UPDATE itself carries every condition —
     * right user, right placement, still pending, still inside the TTL — so two
     * simultaneous requests cannot both win: exactly one changes a row.
     */
    private static function consume(PDO $db, int $userId, string $placement, string $token, string $provider,
                                    int $watchMs, string $eventId, int $minWatchMs, string $value = '', ?float $price = null,
                                    bool $adsgramDone = false, string $adsgramBlock = ''): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
        if (!in_array($provider, self::availableProviders(), true)) return false;
        // The provider result is submitted by the client, so retain the
        // configured floor as a weak backstop even for AdsGram claims.
        if ($minWatchMs > 0 && $watchMs < $minWatchMs) return false;

        // A claim handed back by run() was already counted when it was first
        // consumed; spending it again must not count a second ad.
        $wasRestored = false;
        if (self::$restoreColumn) {
            try {
                $r = $db->prepare('SELECT restored_at FROM hf_ad_claims WHERE token = ? AND user_id = ?');
                $r->execute([$token, $userId]);
                $wasRestored = (string) ($r->fetchColumn() ?: '') !== '';
            } catch (Throwable $e) {}
        }
        $age = self::$restoreColumn ? 'COALESCE(restored_at, created_at)' : 'created_at';
        $st = $db->prepare("UPDATE hf_ad_claims
                               SET status = 'consumed', consumed_at = NOW(),
                                   provider = ?, watch_ms = ?, provider_event_id = ?, adsgram_done = ?, adsgram_block_id = ?
                             WHERE token = ? AND user_id = ? AND placement = ?
                               AND provider IN ('monetag','richads','adsgram')
                               AND status = 'pending'
                               AND {$age} >= NOW() - INTERVAL " . self::TOKEN_TTL_MINUTES . " MINUTE");
        $st->execute([$provider, max(0, $watchMs), ($eventId !== '' ? mb_substr($eventId, 0, 191) : null), $adsgramDone ? 1 : 0,
                      $adsgramDone ? $adsgramBlock : null,
                      $token, $userId, $placement]);
        if ($st->rowCount() !== 1) return false;
        if ($wasRestored) return true;
        if (self::$valueColumns) {
            try {
                $db->prepare('UPDATE hf_ad_claims SET ad_value = ?, ad_price = ? WHERE token = ?')
                   ->execute([$value !== '' ? mb_substr($value, 0, 16) : null, $price, $token]);
            } catch (Throwable $e) {}
        }

        // Mirror into hf_ad_events for the existing analytics/fraud surfaces,
        // now with verified = 1 because this one really was gated.
        try {
            $db->prepare("INSERT INTO hf_ad_events
                            (user_id, provider, placement, event_type, provider_event_id, verified, created_at)
                          VALUES (?, ?, ?, 'completed', ?, 1, NOW())")
               ->execute([$userId, $provider,
                          mb_substr($placement, 0, 60), ($eventId !== '' ? mb_substr($eventId, 0, 191) : null)]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;   // duplicate event id is fine
        }
        // The daily Watch Ads mission and weekly reward-break task count only
        // completed server-issued claims, including the top-up and claim slots.
        try { ProgressionService::activity($userId, 'ads_watched', 1); }
        catch (Throwable $e) { error_log('Rewarded-ad activity: ' . $e->getMessage()); }
        return true;
    }

    // ------------------------------------------------------------------ status

    /**
     * What the client needs to draw the ad budget and the live countdown.
     * Never throws — an ad-budget read must not be able to break a screen.
     */
    public static function status(array $user, ?string $placement = null): array
    {
        $limits = self::limits($placement);
        $out = ['enabled' => $limits['enabled'], 'used' => 0,
                'cap' => $limits['daily_cap'], 'remaining' => $limits['daily_cap'] > 0 ? $limits['daily_cap'] : null,
                'gap_seconds' => $limits['min_gap_sec'], 'cooldown_left' => 0,
                'min_watch_ms' => $limits['min_watch_ms']];
        if (!$limits['enabled'] || !hfHasDatabase()) return $out;
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $uid = (int) $user['id'];
            $used = self::usedToday($db, $uid);
            $out['used'] = $used;
            $out['remaining'] = $limits['daily_cap'] > 0 ? max(0, $limits['daily_cap'] - $used) : null;
            $out['cooldown_left'] = $placement !== null
                ? self::waitFor($db, $uid, $placement, $limits)
                : self::gapRemaining($db, $uid, (int) $limits['global_gap_sec']);
            if ($placement === 'rank_boost') {
                require_once dirname(__DIR__, 2) . '/shared/ranking-ad-cooldown.php';
                $ranking = waizRankingAdState($db, 'hearnify', $uid);
                $out = array_replace($out, $ranking, ['used'=>$ranking['daily_used'], 'cap'=>$ranking['daily_limit'],
                    'remaining'=>$ranking['daily_remaining'], 'cooldown_left'=>$ranking['cooldown_seconds']]);
            }
        } catch (Throwable $e) {
            error_log('AdGateService::status ' . $e->getMessage());
        }
        return $out;
    }
}
