<?php
declare(strict_types=1);

final class ListeningService
{
    public function start(array $user, array $track): array
    {
        // 32 hex characters: hf_listen_sessions.session_uuid is CHAR(32). The old
        // 48-character token was silently cut to 32 by a non-strict MariaDB and
        // REJECTED by a strict one (Hostinger's MariaDB 11.8 default), so on the
        // live host no song could ever open a listening session.
        $token = bin2hex(random_bytes(16));
        $settings = hfSettings();
        /*
         * The song's boost is FROZEN here, at the moment play begins.
         * Reading it again at claim time would pay a different number from
         * the one the listener was shown when they pressed play — lower if the
         * operator switched it off mid-song, higher if they switched one on.
         */
        $boost = TrackBoostService::forTrack(
            (string) ($track['provider'] ?? 'audius'),
            (string) ($track['track_id'] ?? '')
        );
        $session = ['boost_multiplier' => $boost['multiplier'] ?? 1.0,
                    'boost_bonus' => $boost['bonus'] ?? 0,
                    'rush_multiplier' => 1.0,
                    'token' => $token, 'track_id' => (string) ($track['track_id'] ?? ''), 'provider' => (string) ($track['provider'] ?? 'audius'), 'reward_eligible' => !empty($track['reward_eligible']), 'credited' => 0.0, 'last_server' => microtime(true), 'last_audio' => (float) ($track['audio_time'] ?? 0), 'ready' => false, 'cycle_id' => bin2hex(random_bytes(16)), 'golden' => random_int(1, 10000) <= (int) ((float) $settings['golden_minute_rate'] * 10000)];
        if (hfHasDatabase()) {
            $db=getHearnifyDB();
            // Outside the transaction: the marker column is added by DDL, which
            // implicit-commits and would cut the INSERTs below in half.
            EnergyService::ensureCycleSchema($db);
            $db->beginTransaction();
            try {
                $db->prepare("UPDATE hf_listen_sessions SET status='expired',closed_at=NOW(3) WHERE user_id=? AND status IN ('active','ready')")->execute([(int)$user['id']]);
                $db->prepare('INSERT INTO hf_listen_sessions(session_uuid,user_id,provider,track_id,last_audio_position,valid_seconds,status,heartbeat_hash,started_at,last_heartbeat_at) VALUES(?,?,?,?,?,0,\'active\',?,NOW(3),NOW(3))')->execute([$session['token'],(int)$user['id'],$session['provider'],$session['track_id'],$session['last_audio'],hash('sha256',$token)]);
                $session['db_session_id']=(int)$db->lastInsertId();
                $db->prepare('INSERT INTO hf_listen_cycles(cycle_uuid,user_id,session_id,cycle_seconds,reward_points,reward_eligible,golden,boost_multiplier,boost_bonus,status) VALUES(?,?,?,?,?,?,?,?,?,\'listening\')')->execute([$session['cycle_id'],(int)$user['id'],$session['db_session_id'],(int)$settings['listen_cycle_seconds'],(int)$settings['points_per_listen_cycle'],$session['reward_eligible']?1:0,$session['golden']?1:0,$session['boost_multiplier'],$session['boost_bonus']]);
                $db->commit();
            } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        }
        $_SESSION['hf_listen'] = $session;
        return $session;
    }

    public function heartbeat(array $user, array $input): array
    {
        $session = $this->load($user, (string) ($input['token'] ?? ''));
        if (!$session) throw new DomainException('INVALID_LISTEN_SESSION');
        // Time since the last heartbeat on the DATABASE clock when the session
        // came from the database; the PHP clock only for demo mode.
        $now = microtime(true);
        $serverDelta = max(0, min(20, isset($session['since_last']) ? (float) $session['since_last'] : $now - (float) $session['last_server']));
        $audio = (float) ($input['audio_time'] ?? 0); $audioDelta = max(0, $audio - (float) $session['last_audio']);
        $active = !empty($input['playing']) && !empty($input['visible']) && empty($input['buffering']) && (float) ($input['playback_rate'] ?? 1) <= 1.25;
        // A live rewarded Rush doubles the ring's verified progress. The
        // reported audio position and server elapsed time still cap every tick.
        $rush = EngagementService::activeRush($user);
        $rate = $rush ? max(1.0, min(3.0, (float) ($rush['multiplier'] ?? 2))) : 1.0;
        $credit = $active ? min($serverDelta, $audioDelta, 15) * $rate : 0;
        $session['credited'] = min((float) hfSettings()['listen_cycle_seconds'], (float) $session['credited'] + $credit);
        $session['last_server'] = $now; $session['last_audio'] = $audio;
        $wasReady = !empty($session['ready']);
        $session['ready'] = $session['credited'] >= (float) hfSettings()['listen_cycle_seconds'];
        $charged = false;
        $readyTransition = !$wasReady && !empty($session['ready']);
        $recordReadyTransition = !hfHasDatabase();
        if (hfHasDatabase() && !empty($session['db_session_id'])) {
            $status=$session['ready']?'ready':'active';
            getHearnifyDB()->prepare('UPDATE hf_listen_sessions SET last_audio_position=?,valid_seconds=?,status=?,last_heartbeat_at=NOW(3) WHERE id=? AND user_id=?')->execute([$audio,$session['credited'],$status,(int)$session['db_session_id'],(int)$user['id']]);
            if($readyTransition) {
                // Concurrent heartbeat requests may both observe the final
                // second. Only the request that changes the cycle row from
                // listening to ready records its aggregate activity.
                $rushMultiplier = $rush ? max(1.0, min(3.0, (float) ($rush['multiplier'] ?? 2))) : 1.0;
                $ready = getHearnifyDB()->prepare("UPDATE hf_listen_cycles
                    SET status='ready', ready_at=COALESCE(ready_at,NOW(3)), rush_multiplier=?
                    WHERE cycle_uuid=? AND user_id=? AND status='listening'");
                $ready->execute([$rushMultiplier,$session['cycle_id'],(int)$user['id']]);
                $recordReadyTransition = $ready->rowCount() === 1;
                if ($recordReadyTransition) $session['rush_multiplier'] = $rushMultiplier;
            }
        }
        /*
         * THE SIXTIETH VERIFIED SECOND IS A CHARGE.
         *
         * Energy used to move only when the points were collected, so a
         * listener who played a whole song and walked away paid nothing — the
         * meter said 15/15 after a minute of verified listening. One play is
         * one listening minute whether or not anybody presses claim, and the
         * marker on the cycle row means the claim a moment later does not
         * charge a second time.
         *
         * An empty pool cannot end a song that is already playing, so NO_ENERGY
         * is swallowed here; claim() raises it where the listener is actually
         * asking for something.
         */
        if ($readyTransition && $recordReadyTransition) {
            $charged = $this->chargeEnergy($user, (string) $session['cycle_id']);
            /*
             * The minute is LISTENED now, whether or not it is ever claimed:
             * this is what the weekly listening task, the Weekly Listening Chart
             * and an inviter's Monthly League read. It used to be recorded only
             * at claim, so a listener who left before claiming had listened
             * to nothing as far as any ranking could tell.
             */
            if (hfHasDatabase()) {
                try {
                    ProgressionService::activity((int) $user['id'], 'listen_seconds', (int) $session['credited']);
                    ProgressionService::qualifyReferral((int) $user['id']);
                    if (class_exists('GetCodeService')) $session['getcode_pending'] = GetCodeService::pendingFragments((int) $user['id']);
                } catch (Throwable $e) { error_log('Listen minute bookkeeping: ' . $e->getMessage()); }
            }
        }
        $_SESSION['hf_listen'] = $session;
        // The HUD repaints from this payload, so the number has to travel with
        // the heartbeat that spent it — otherwise 15/15 stays on screen until
        // something else happens to refresh it.
        return $session + ['energy_charged' => $charged, 'energy' => hfSongEnergy($user),
                           'rate' => $rate, 'rush_left' => (int) ($rush['seconds_left'] ?? 0)];
    }

    /**
     * The listening session, from the DATABASE.
     *
     * It used to live in $_SESSION['hf_listen'] only. Telegram's embedded
     * browsers drop the PHP session cookie (which is why the app signs in with a
     * token header), so every heartbeat arrived in a fresh, empty session and
     * answered INVALID_LISTEN_SESSION: the minute never became ready, the claim
     * never paid, energy never moved and no ranking saw a second of listening.
     * The rows were always written; now they are read back. The token is
     * checked against its SHA-256 (heartbeat_hash), and the row must belong to
     * this listener and still be open.
     */
    private function load(array $user, string $token, bool $forClaim = false): ?array
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^[a-f0-9]{32,64}$/', $token)) return null;
        if (!hfHasDatabase()) {
            $s = $_SESSION['hf_listen'] ?? null;
            return ($s && hash_equals((string) $s['token'], $token)) ? $s : null;
        }
        /*
         * A CLAIM may also name a session that start() has since expired, as
         * long as its minute is 'ready' and still unclaimed. The next song
         * auto-starts while the claim's rewarded ad is on screen, start()
         * expires every open session of the listener, and the claim that
         * followed the ad used to fail with "Listening session expired" — the
         * listener had earned the minute AND watched the ad, and got nothing.
         * The minute itself (hf_listen_cycles) is the thing being paid, and
         * its row lock in claim() still allows exactly one payment.
         */
        $statuses = $forClaim
            ? "(s.status IN ('active','ready') OR (s.status = 'expired' AND c.status = 'ready' AND s.started_at >= NOW() - INTERVAL 3 HOUR))"
            : "s.status IN ('active','ready')";
        $st = getHearnifyDB()->prepare("SELECT s.id, s.provider, s.track_id, s.last_audio_position, s.valid_seconds, s.status,
                    TIMESTAMPDIFF(MICROSECOND, COALESCE(s.last_heartbeat_at, s.started_at), NOW(3)) / 1000000 AS since_last,
                    c.cycle_uuid, c.reward_eligible, c.golden, c.boost_multiplier, c.boost_bonus, c.rush_multiplier, c.status AS cycle_status
               FROM hf_listen_sessions s
               JOIN hf_listen_cycles c ON c.session_id = s.id
              WHERE s.session_uuid = ? AND s.heartbeat_hash = ? AND s.user_id = ? AND {$statuses}
              ORDER BY c.id DESC LIMIT 1");
        $st->execute([substr($token, 0, 32), hash('sha256', $token), (int) ($user['id'] ?? 0)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $since = max(0.0, (float) $r['since_last']);
        return [
            'token' => $token, 'db_session_id' => (int) $r['id'], 'cycle_id' => (string) $r['cycle_uuid'],
            'provider' => (string) $r['provider'], 'track_id' => (string) $r['track_id'],
            'reward_eligible' => (bool) $r['reward_eligible'], 'golden' => (bool) $r['golden'],
            'boost_multiplier' => (float) $r['boost_multiplier'], 'boost_bonus' => (int) $r['boost_bonus'],
            'rush_multiplier' => max(1.0, (float) ($r['rush_multiplier'] ?? 1.0)),
            'credited' => (float) $r['valid_seconds'], 'last_audio' => (float) $r['last_audio_position'],
            'since_last' => $since, 'last_server' => microtime(true) - $since,
            'ready' => (string) $r['cycle_status'] === 'ready' || (string) $r['status'] === 'ready',
        ];
    }

    /** Reject an invalid or unfinished claim before asking anyone to watch an ad. */
    public function assertClaimable(array $user, string $token): void
    {
        $session = $this->load($user, $token, true);
        if (!$session || empty($session['ready'])) throw new DomainException('REWARD_NOT_READY');
        if (empty($session['reward_eligible'])) throw new DomainException('TRACK_NOT_REWARD_ELIGIBLE');
        /*
         * The minute is charged at its sixtieth second, or here at the claim
         * when the pool was empty then. An EMPTY pool and an uncharged minute
         * would make claim() refuse with NO_ENERGY — after the ad. Say so
         * before the ad instead.
         */
        if (hfHasDatabase()) {
            try {
                $db = getHearnifyDB();
                $q = $db->prepare('SELECT energy_charged FROM hf_listen_cycles WHERE cycle_uuid = ? AND user_id = ?');
                $q->execute([(string) $session['cycle_id'], (int) $user['id']]);
                $charged = (int) ($q->fetchColumn() ?: 0) === 1;
                if (!$charged && (int) (EnergyService::state($user)['energy'] ?? 1) < 1) throw new DomainException('NO_ENERGY');
            } catch (DomainException $e) {
                throw $e;
            } catch (Throwable $e) {
                // A meter that cannot be read must not block a claim; claim()
                // re-checks under its own row lock.
            }
        }
    }

    /**
     * Spend one listening minute for this play, once, wherever the first
     * trigger happens to be. Returns true when this call is the one that paid.
     */
    private function chargeEnergy(array $user, string $cycleUuid, bool $surface = false): bool
    {
        if (!hfHasDatabase()) {
            // Demo has no cycle row to mark, so the session carries the marker.
            if (!empty($_SESSION['hf_listen']['energy_charged'])) return false;
            $left = (int) ($_SESSION['hf_demo']['energy'] ?? EnergyService::max());
            if ($left < 1) {
                if ($surface) throw new DomainException('NO_ENERGY');
                return false;
            }
            $_SESSION['hf_demo']['energy'] = $left - 1;
            $_SESSION['hf_listen']['energy_charged'] = true;
            return true;
        }
        $db = getHearnifyDB();
        EnergyService::ensureCycleSchema($db);
        try {
            return EnergyService::chargeForCycle($db, (int) $user['id'], $cycleUuid);
        } catch (DomainException $e) {
            if ($surface || $e->getMessage() !== 'NO_ENERGY') throw $e;
            return false;
        }
    }

    public function claim(array $user, string $token): array
    {
        $session = $this->load($user, $token, true);
        if (!$session || empty($session['ready'])) throw new DomainException('REWARD_NOT_READY');
        if (empty($session['reward_eligible'])) throw new DomainException('TRACK_NOT_REWARD_ELIGIBLE');
        /*
         * Base, then the SONG boost frozen at start, then Golden Minute.
         * The song boost is applied before the golden doubling so a boosted
         * song and a golden minute compound the way a listener would expect,
         * and TrackBoostService::reward() re-applies the operator ceilings so
         * a row edited straight in the database still cannot overpay.
         */
        $basePoints = (int) hfSettings()['points_per_listen_cycle'];
        $points = TrackBoostService::reward($basePoints,
            (float) ($session['boost_multiplier'] ?? 1.0),
            (int) ($session['boost_bonus'] ?? 0));
        $points = $points * (!empty($session['golden']) ? 2 : 1);
        $rushMultiplier = max(1.0, min(3.0, (float) ($session['rush_multiplier'] ?? 1.0)));
        $points = (int) floor($points * $rushMultiplier);
        $encoreMultiplier=1.0;
        if (hfHasDatabase()) {
            $db=getHearnifyDB();$db->beginTransaction();
            try {
                $cycle=$db->prepare("SELECT id,status FROM hf_listen_cycles WHERE cycle_uuid=? AND user_id=? FOR UPDATE");$cycle->execute([$session['cycle_id'],(int)$user['id']]);$row=$cycle->fetch();
                if(!$row||$row['status']!=='ready')throw new DomainException('REWARD_NOT_READY');
                                /*
                 * Listening-minute energy, not a song counter or daily cap.
                 * One PLAY costs one minute, charged at the sixtieth verified
                 * second or here — whichever came first. chargeForCycle()
                 * claims the marker on the cycle row and does nothing when the
                 * heartbeat already paid, so the same play is never charged
                 * twice; and because it runs inside THIS transaction, the check
                 * and the decrement cannot come apart when two tabs claim at
                 * once.
                 */
                EnergyService::chargeForCycle($db,(int)$user['id'],(string)$session['cycle_id']);
                $boost=$db->prepare("SELECT multiplier FROM hf_user_boosts WHERE user_id=? AND boost_type='encore' AND remaining_uses>0 AND expires_at>NOW() FOR UPDATE");$boost->execute([(int)$user['id']]);$encoreMultiplier=(float)($boost->fetchColumn()?:1);if($encoreMultiplier>1){$points=(int)floor($points*$encoreMultiplier);$db->prepare("UPDATE hf_user_boosts SET remaining_uses=remaining_uses-1 WHERE user_id=? AND boost_type='encore'")->execute([(int)$user['id']]);}
                // Player's own slowdown (owner, 2026-11-20): after 10 ads of their day each minute pays less — background only.
                if(class_exists('HearnRunService')&&$points>0){$points=max(1,(int)floor($points*HearnRunService::decay($db,(int)$user['id'])));}
                $db->prepare('UPDATE hf_users SET points_balance=points_balance+? WHERE id=?')->execute([$points,(int)$user['id']]);
                $balance=(int)$db->query('SELECT points_balance FROM hf_users WHERE id='.(int)$user['id'])->fetchColumn();
                $db->prepare('INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,\'credit\',?,?,\'listen_cycle\',?,NOW())')->execute([(int)$user['id'],$points,$balance,$session['cycle_id']]);
                $db->prepare("UPDATE hf_listen_cycles SET status='claimed',reward_points=?,claimed_at=NOW(3) WHERE id=?")->execute([$points,(int)$row['id']]);
                ProgressionService::qualifyReferral((int)$user['id']);
                $db->prepare("UPDATE hf_listen_sessions SET status='closed',closed_at=NOW(3) WHERE id=?")->execute([(int)$session['db_session_id']]);
                $db->prepare('INSERT INTO hf_daily_progress(user_id,progress_date,valid_cycles) VALUES(?,CURDATE(),1) ON DUPLICATE KEY UPDATE valid_cycles=valid_cycles+1')->execute([(int)$user['id']]);
                // listen_seconds is recorded when the minute becomes ready (heartbeat).
                $daily=$db->prepare('SELECT valid_cycles,reward_claimed_at FROM hf_daily_progress WHERE user_id=? AND progress_date=CURDATE() FOR UPDATE');$daily->execute([(int)$user['id']]);$dailyRow=$daily->fetch();
                if((int)($dailyRow['valid_cycles']??0)>=(int)hfSettings()['daily_target_cycles']&&empty($dailyRow['reward_claimed_at'])){
                    $db->prepare('UPDATE hf_daily_progress SET completed_at=COALESCE(completed_at,NOW()),reward_claimed_at=NOW() WHERE user_id=? AND progress_date=CURDATE()')->execute([(int)$user['id']]);
                    $db->prepare('UPDATE hf_users SET tickets_balance=tickets_balance+1 WHERE id=?')->execute([(int)$user['id']]);
                    $tickets=(int)$db->query('SELECT tickets_balance FROM hf_users WHERE id='.(int)$user['id'])->fetchColumn();
                    $db->prepare('INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at) VALUES(?,\'credit\',1,?,\'daily_mix\',?,NOW())')->execute([(int)$user['id'],$tickets,'daily-mix-'.(int)$user['id'].'-'.date('Y-m-d')]);
                    $_SESSION['hf_user']['tickets']=$tickets;
                    /*
                     * The streak is NOT stamped here any more.
                     * It used to advance silently the moment somebody happened
                     * to finish their fifth song, which made it something that
                     * occurred TO a listener rather than something they did.
                     * EngagementService::claimCheckin() owns it now — the Daily
                     * Check-in in the streak sheet. The free Ticket still lands
                     * here, because that one is a reward for the listening
                     * itself and nobody has to ask for it.
                     */
                }
                $db->commit(); $_SESSION['hf_user']['points']=$balance; $_SESSION['hf_user']['cycles_today']=(int)($_SESSION['hf_user']['cycles_today']??0)+1;
            } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
            // A claimed song can finish a stage of the listener's Hearn Cash request.
            if (class_exists('PayoutTaskService', false)) PayoutTaskService::touch((int) $user['id']);
        } else {
            // Same rule without a database: the heartbeat may already have paid
            // for this play, and `surface` makes an empty pool an answer the
            // listener sees rather than a silent free song.
            $this->chargeEnergy($user, (string) $session['cycle_id'], true);
            $balance = (new PointService())->credit((int) $user['id'], $points, 'listen_cycle', (string) $session['cycle_id']);
            $_SESSION['hf_demo']['cycles_today'] = (int) ($_SESSION['hf_demo']['cycles_today'] ?? 0) + 1;
        }
        unset($_SESSION['hf_listen']);
        return ['points_awarded' => $points, 'balance' => $balance, 'golden' => !empty($session['golden']), 'encore' => $encoreMultiplier>1, 'encore_multiplier'=>$encoreMultiplier,
                'boosted' => ($rushMultiplier > 1 || (float)($session['boost_multiplier'] ?? 1) > 1 || (int)($session['boost_bonus'] ?? 0) > 0),
                'rush_multiplier' => $rushMultiplier,
                // The meter travels with the claim too: the charge lands here
                // whenever the heartbeat's attempt did not (an empty pool that
                // has since refilled, a heartbeat the WebView dropped).
                'energy' => hfSongEnergy($user),
                'base_points' => (int) hfSettings()['points_per_listen_cycle']];
    }
}
