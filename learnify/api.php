<?php
/**
 * Learnify (new) — the one JSON endpoint.
 *
 * The old app answered AJAX from inside a 5,250-line index.php, where every
 * request paid for the whole page's includes and the action list was spread
 * across hundreds of `case` branches. This is a flat map: one action, one
 * handler, one shape. Everything it returns is read through the SAME backend
 * functions the old app used, so the numbers can never disagree between the
 * two shells while both exist.
 *
 * Reads are open to the signed-in player. Writes require the session CSRF
 * token, because a write that only checks the session is reachable from any
 * other site the player happens to have open.
 */
declare(strict_types=1);

// Skips the page-only boot payload (translations, phrase tables, CSRF minting).
define('NL_API_REQUEST', true);
require __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/** @return never */
function nlJson(array $payload, int $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$isPost  = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input   = $isPost ? ($_POST ?: (json_decode((string) file_get_contents('php://input'), true) ?: [])) : $_GET;
$action  = (string) ($input['action'] ?? '');

if (!$NL_BOOT['signed_in']) nlJson(['ok' => false, 'msg' => 'Not signed in.'], 401);

/* A write has to prove it came from this app, not merely from this browser.
   waizCsrfValid() is the platform's own comparison — using it rather than a
   second hash_equals here means there is ONE definition of a valid token, and
   this app can never drift from the rest of the platform. */
if ($isPost && !waizCsrfValid((string) ($input['csrf'] ?? ''))) {
    // The session's current token rides along, so a client that signed back in
    // mid-use can repeat the write once instead of asking for a reload.
    nlJson(['ok' => false, 'msg' => 'Your session expired. Reload the app.', 'csrf_token' => waizCsrfToken()], 419);
}

/* Read-only actions release the session lock at once ($_SESSION stays readable).
   PHP otherwise holds it for the whole request, and every other call the app
   makes meanwhile — legacy.php shares this session — waits in line behind it.
   code_start / code_page and bp_* write the session, so they keep the lock. */
if (in_array($action, ['snapshot', 'ticker', 'brainpass', 'code_state', 'exam_tiers', 'prepare_invite_share'], true)) {
    session_write_close();
}

try {
    $db = getDB();
    if ((int) $NL_UID > 0) waizInviteGuardSeen((int) $NL_UID);   // invite guard (2026-11-13): this request's phone, once per session
    if ($action === 'bonus_popup') {
        if (!$isPost) nlJson(['ok'=>false,'msg'=>'POST required.'],405);
        session_write_close(); // Task polling never mutates the session or blocks other task requests.
        require_once dirname(__DIR__).'/shared/bonus-popup.php';
        nlJson(waizBonusPopup($db,'learnify',(int)$NL_UID,(string)($input['operation']??'state'),(string)($input['token']??'')));
    }
    if (in_array($action, ['adsgram_task_state', 'adsgram_task_prepare', 'adsgram_task_claim'], true)) {
        if ($action !== 'adsgram_task_state' && !$isPost) nlJson(['ok' => false, 'msg' => 'POST required.'], 405);
        session_write_close();
        require_once dirname(__DIR__) . '/shared/adsgram-tasks.php';
        if (waizDemoModeEnabled()) nlJson(['ok' => true, 'available' => false, 'credited' => false]);
        $block = (string) ($input['block'] ?? WAIZ_LEARNIFY_TASK_BLOCK);
        $scope = waizLearnifyTaskScope((string) ($input['scope'] ?? 'bonus'));
        if ($action === 'adsgram_task_claim') nlJson(waizAdsgramTaskClaim($db, (int) $NL_UID, $block, $scope));
        nlJson(['ok' => true] + waizAdsgramTaskState($db, (int) $NL_UID, $action === 'adsgram_task_prepare', $block, $scope));
    }
    require_once dirname(__DIR__).'/shared/social-membership.php';
    if($action==='social'){
        if(!$isPost)nlJson(['ok'=>false,'msg'=>'POST required.'],405);
        if(waizDemoModeEnabled())nlJson(WaizSocial::preview('learnify',$input));
        nlJson(WaizSocial::dispatch($db,'learnify',$NL_USER,$input));
    }
    if($isPost&&!waizDemoModeEnabled()&&WaizSocial::protects('learnify',$action,$input)
        &&!WaizSocial::allowed($db,(int)$NL_UID,(int)(($NL_USER['telegram_id']??0)?:($NL_USER['tg_user_id']??0)))){
        nlJson(['ok'=>false,'join_required'=>true,'msg'=>'Join the three channels to continue.'],403);
    }
    if ($action === 'activity_notices') {
        session_write_close();
        require_once dirname(__DIR__) . '/shared/activity-notices.php';
        nlJson(['ok' => true] + waizNoticeFeed('learnify', (int) $NL_UID, waizLearnifyNotices($db, (int) $NL_UID, $NL_CURRENCY)));
    }

    /* ── Invite: Telegram's "Share Message" window ───────────────────────────
       The member's invite card (Announcements › Share previews) with ONE button,
       "Open Learnify", whose link is the member's own referral link
       (t.me/<bot>?startapp=<user_code>). The client sends its signed launch
       data so the card is prepared by the bot that opened this Mini App —
       Telegram refuses to share a message another bot prepared. On any refusal
       the reply still carries the referral link, and the client shares that. */
    if ($action === 'prepare_invite_share') {
        require_once __DIR__ . '/bot_functions.php';
        require_once dirname(__DIR__) . '/shared/share-previews.php';
        require_once dirname(__DIR__) . '/shared/bot-share.php';
        $telegramId = (int) (($NL_USER['telegram_id'] ?? 0) ?: ($NL_USER['tg_user_id'] ?? 0));
        $ref = (string) ($NL_USER['user_code'] ?? '');
        $via = 'learnify';
        $launch = (string) ($input['init_data'] ?? '');
        if ($launch !== '') {
            foreach (['learnify', 'company'] as $slug) {
                $verified = waizVerifyTelegramInitData($launch, waizBotToken($slug));
                if ($verified) { $via = $slug; $telegramId = (int) $verified['user']['id']; break; }
            }
        }
        $link = waizShareBotUrl('learnify', $ref);
        try {
            nlJson(['ok' => true] + waizPrepareTelegramShare('learnify', $telegramId, $ref, '', $via));
        } catch (Throwable $e) {
            error_log('learnify invite share (' . $via . '): ' . $e->getMessage());
            $m = waizShareMessage('learnify', $link);
            nlJson(['ok' => false, 'msg' => 'Telegram could not prepare the invite card.', 'invite_url' => $link, 'share_text' => $m['share_text']]);
        }
    }

    /* ── snapshot: everything the shell repaints itself from ──────────────── */
    if ($action === 'snapshot') {
        wlrSettleDue();
        // Points back for a payout review written on the website (2026-11-04): credited here, before the balance is read.
        $reviewBack = function_exists('waizPayoutReviewSettleLearnify') ? waizPayoutReviewSettleLearnify((int) $NL_UID) : [];
        $pointsHold = waizLearnifyPointsHoldState($db, (int) $NL_UID);
        $st = $db->prepare('SELECT points, waiz_cash, xp, username, avatar FROM users WHERE id = ?');
        $st->execute([$NL_UID]);
        $u = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        $xp    = (int) ($u['xp'] ?? 0);
        $tiers = function_exists('getRankTiers') ? getRankTiers() : [];
        // getRankIndexForXp() is the one place that decides which rank an XP
        // total earns. Re-deriving it here would be a fourth copy of a ladder
        // that has already been duplicated three times in this codebase.
        $i = function_exists('getRankIndexForXp') ? getRankIndexForXp($xp) : 0;
        $cur  = $tiers[$i] ?? ['name' => 'Beginner', 'desc' => '', 'xp' => 0];
        $next = $tiers[$i + 1] ?? null;

        nlJson(['ok' => true,
            'rank_prizes' => wlrUnseenPrizes((int) $NL_UID),
            'points'     => (int) ($u['points'] ?? 0),
            'points_hold' => $pointsHold,
            'cash'       => (float) ($u['waiz_cash'] ?? 0),
            'xp'         => $xp,
            'points_money' => nlPointsMoney((int) ($u['points'] ?? 0)),
            'cash_money'   => nlMoney(nlCashPhp((float) ($u['waiz_cash'] ?? 0))),
            'username'   => (string) ($u['username'] ?? ''),
            'avatar'     => nlAvatar((string) ($u['avatar'] ?? '')),
            'rank'       => ['name' => $cur['name'], 'desc' => $cur['desc'], 'at' => (int) $cur['xp']],
            'next_rank'  => $next ? ['name' => $next['name'], 'xp' => (int) $next['xp'],
                                     'to_go' => max(0, (int) $next['xp'] - $xp)] : null,
            'brainpass'  => function_exists('getBrainPassState') ? getBrainPassState($NL_UID) : $NL_BP,
            'review_points_back' => $reviewBack,
        ]);
    }

    /* ── ticker: real approved payouts, masked ────────────────────────────────
       Same filter the old ticker used: settled rows only, admins and staff
       excluded, and either a real ₱100+ payout or one the dashboard approved
       by hand. Names are masked here rather than in the client, because a
       client-side mask is not a mask. */
    if ($action === 'ticker') {
        $q = $db->prepare(
            "SELECT COALESCE(u.username,'Member') AS username, u.avatar, COALESCE(u.is_dummy,0) AS demo,
                    rt.*
               FROM redeem_transactions rt
               LEFT JOIN users u ON u.id = rt.user_id
              WHERE rt.status IN ('success','approved')
                AND COALESCE(u.is_admin,0) = 0
                AND LOWER(COALESCE(u.dashboard_role,'user')) NOT IN ('admin','manager')
              ORDER BY COALESCE(rt.updated_at, rt.created_at) DESC
              LIMIT 60");
        $q->execute();
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $currency = strtoupper(trim((string) ($r['currency'] ?? ''))) ?: 'PHP';
            $display = waizMoneyDisplay((float) $r['pesos'], $currency, $NL_CURRENCY);
            $php = $display['base_php'];
            // Owner, 2026-12-08: the live withdrawals show every payout above ₱10 on the PH server, above $0.10 abroad
            // (it used to wait for ₱100, which the weekly withdrawal limit means few payouts ever reach).
            if ($currency === 'USD' ? (float) $r['pesos'] <= 0.10 : $php <= 10) continue;
            $out[] = [
                // maskUsername() is Learnify's own copy of the one public-name rule.
                'name'   => function_exists('maskUsername')
                            ? maskUsername((string) $r['username'])
                            : (function_exists('waizMaskMemberName') ? waizMaskMemberName((string) $r['username']) : 'Member'),
                'avatar' => in_array(trim((string) ($r['avatar'] ?? '')), ['', 'default'], true)
                            ? '' : nlAvatar((string) $r['avatar']),
                'amount' => $display['label'],
                'currency' => $display['currency'],
                'method' => (string) $r['method'],
                'demo' => (int) $r['demo'] > 0,
                'state' => (int) $r['demo'] > 0 ? 'demo' : (trim((string)($r['paid_reference']??'')) === '' ? 'approved' : 'paid'),
            ];
            if (count($out) >= 12) break;
        }
        nlJson(['ok' => true, 'rows' => $out]);
    }

    /* ── Get Code: the 2-page funnel ────────────────────────────────────────
       The operator's rule for this app: a player earns a code by passing TWO
       pages, each carrying a Monetag rewarded ad, then
       the code is revealed and claimed — with a 60-second cooldown between
       claimed codes. Pages and cooldown are dashboard settings (nlCodeCfg()).

       This reuses the old funnel's server objects instead of inventing new ones:
       startWaizCodeFlow() issues the claim and its random code, and the final
       page unlocks the SAME session step that learnify/get_code.php unlocks, so
       revealWaizCodeForCurrentSession() and redeemWaizCode() enforce exactly
       what they always have (owner, revealed_at, daily limit, single claim).

       What this endpoint gates is the ORDER of pages and the time spent on each.
       sign rewards below ~50,000 daily users, so neither network can be verified
       per page — the reward itself stays behind redeem_waiz_code. */
    if (in_array($action, ['code_state', 'code_start', 'code_page'], true)) {
        $cc = nlCodeCfg();
        $cooldownLeft = 0;
        if ($cc['cooldown'] > 0) {
            $lc = $db->prepare("SELECT MAX(claimed_at) FROM waiz_code_claims WHERE user_id = ? AND status = 'claimed'");
            $lc->execute([$NL_UID]);
            $last = (string) ($lc->fetchColumn() ?: '');
            if ($last !== '') $cooldownLeft = max(0, $cc['cooldown'] - (time() - (int) strtotime($last)));
        }
        $base = [
            'cooldown_left' => $cooldownLeft,
            'claimed_today' => function_exists('getUserWaizCodeClaimedToday') ? (int) getUserWaizCodeClaimedToday($NL_UID) : 0,
            'daily_limit'   => $cc['daily_limit'],
            // Rewards collected today (claims that paid) against rewards per day.
            'rewards_today' => (static function () use ($db, $NL_UID): int {
                $st = $db->prepare("SELECT COUNT(*) FROM waiz_code_claims WHERE user_id = ? AND status = 'claimed' AND points_awarded > 0 AND claimed_at >= CURDATE()");
                $st->execute([$NL_UID]);
                return (int) $st->fetchColumn();
            })(),
            'reward_limit'    => $cc['reward_limit'],
            'codes_per_token' => $cc['codes_per_token'],
            'pages'         => $cc['pages'],
            'countdown'     => $cc['countdown'],
            'reward'        => ['points' => $cc['reward_points'], 'xp' => $cc['reward_xp'], 'wc' => $cc['reward_wc']],
            // The reward is paid once per codes_per_token codes, not per code —
            // the screen says so rather than letting "+100" read as per-code.
            'summary'       => function_exists('getUserWaizCodeSummary') ? getUserWaizCodeSummary($NL_UID) : null,
        ];
        // The page ad due next in the 1 Monetag → 2 AdsGram cycle (2026-10-23).
        $base += waizLearnifyFunnelAdTurn($NL_UID, 'get_code_page');
        $flowKeyFor = static fn (string $nonce): string => 'nl_code_flow_' . preg_replace('/[^a-z0-9]/i', '', $nonce);
        $nonce = (string) ($_SESSION['waiz_code_access_nonce'] ?? '');
        $flow  = $nonce !== '' ? ($_SESSION[$flowKeyFor($nonce)] ?? null) : null;
        $waitOf = static fn (array $f): int => max(0, $cc['countdown'] - (time() - (int) ($f['opened_at'] ?? 0)));

        if ($action === 'code_state') {
            nlJson(['ok' => true, 'active' => $cc['active'],
                    'flow' => is_array($flow) ? ['page' => (int) $flow['page'], 'wait' => $waitOf($flow)] : null] + $base);
        }
        if (!$cc['active']) nlJson(['ok' => false, 'msg' => 'Get Code is unavailable right now.'] + $base);

        if ($action === 'code_start') {
            if ($cooldownLeft > 0) {
                nlJson(['ok' => false, 'cooldown' => true, 'msg' => 'Your next code is ready in ' . $cooldownLeft . 's.'] + $base);
            }
            $started = startWaizCodeFlow($NL_UID);
            if (empty($started['ok'])) {
                nlJson(['ok' => false, 'msg' => (string) ($started['msg'] ?? 'Get Code is unavailable right now.')] + $base);
            }
            $nonce = (string) ($_SESSION['waiz_code_access_nonce'] ?? '');
            if ($nonce === '') nlJson(['ok' => false, 'msg' => 'Could not start Get Code. Try again.'] + $base);
            $key = $flowKeyFor($nonce);
            // Resuming an unfinished claim keeps its page; a fresh claim starts at 1.
            if (!is_array($_SESSION[$key] ?? null)) $_SESSION[$key] = ['page' => 1, 'opened_at' => time()];
            nlJson(['ok' => true, 'page' => (int) $_SESSION[$key]['page'], 'wait' => $waitOf($_SESSION[$key])] + $base);
        }

        if ($action === 'code_page') {
            if (!is_array($flow) || !function_exists('getWaizCodeClaimForPage') || !getWaizCodeClaimForPage($NL_UID)) {
                nlJson(['ok' => false, 'expired' => true, 'msg' => 'This Get Code session expired. Start a new one.'] + $base);
            }
            $page = (int) ($input['page'] ?? 0);
            if ($page !== (int) $flow['page']) {
                nlJson(['ok' => false, 'page' => (int) $flow['page'], 'msg' => 'Finish the current page first.'] + $base);
            }
            $wait = $waitOf($flow);
            if ($wait > 0) nlJson(['ok' => false, 'wait' => $wait, 'msg' => 'Please wait ' . $wait . 's.'] + $base);

            // The page ad served (client-played): count it for pacing, rotation and
            // Ad Management's per-button report. Recorded once per page step.
            waizLearnifyRecordFunnelAd($NL_UID, 'get_code_page', $input);
            if ($page < $cc['pages']) {
                $_SESSION[$flowKeyFor($nonce)] = ['page' => $page + 1, 'opened_at' => time()];
                nlJson(['ok' => true, 'page' => $page + 1, 'wait' => $cc['countdown']] + waizLearnifyFunnelAdTurn($NL_UID, 'get_code_page') + $base);
            }

            // Last page passed. Unlock the old flow's final step so the SAME
            // server reveal runs, then hand the code over.
            $state = waizCodeFlowGetState($nonce);
            $state['unlocked'] = 7;
            $state['quiz_passed'] = true;
            waizCodeFlowSaveState($nonce, $state);
            $claim = revealWaizCodeForCurrentSession($NL_UID);
            unset($_SESSION[$flowKeyFor($nonce)]);
            if (!$claim || (string) ($claim['code_value'] ?? '') === '') {
                nlJson(['ok' => false, 'expired' => true, 'msg' => 'Could not reveal your code. Start a new one.'] + $base);
            }
            nlJson(['ok' => true, 'done' => true, 'code' => (string) $claim['code_value']] + $base);
        }
    }

    /* ── brainpass: the live meter ────────────────────────────────────────── */
    if ($action === 'brainpass') {
        nlJson(['ok' => true] + (function_exists('getBrainPassState') ? getBrainPassState($NL_UID) : $NL_BP));
    }

    /* ── Get BrainPass: the native funnel (sheetGetBP) ──────────────────────
       The SAME server funnel get_brainpass.php runs: bpFlow* in the PHP session
       gates every step and bpFlowClaim() owns the daily limit and the grant.
       Pages, the amount and the limit are Rewards Manager › BrainPass & Pages.
       A question goes out without its answer — waizQuizClientPayload(). */
    if (strncmp($action, 'bp_', 3) === 0) {
        if (!function_exists('bpFlowGetState') || !function_exists('bpFlowClaim')) {
            nlJson(['ok' => false, 'msg' => 'Get BrainPass is unavailable right now.']);
        }
        $bpPayload = static function (array $q): array {
            if (function_exists('waizQuizClientPayload')) return waizQuizClientPayload($q);
            return ['question' => (string) ($q['question'] ?? ''), 'category' => (string) ($q['category'] ?? ''),
                    'type' => (string) ($q['type'] ?? ''), 'choices' => is_array($q['choices'] ?? null) ? $q['choices'] : []];
        };
        $bpBase = static function () use ($db, $NL_UID): array {
            $meter = getBrainPassState($NL_UID);           // also ensures the bp_claim_* columns
            $st = $db->prepare('SELECT bp_claim_date, bp_claim_count FROM users WHERE id = ?');
            $st->execute([$NL_UID]);
            $row   = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $flow  = bpFlowGetState();
            $steps = brainpassFunnelSteps();
            $step  = bpFlowUnlockedStep();
            $wait  = 0;
            if ($step === 4 && $steps > 4) {
                $cool = defined('BRAINPASS_FUNNEL_COOLDOWN') ? (int) BRAINPASS_FUNNEL_COOLDOWN : 8;
                $wait = max(0, $cool - (time() - (int) ($flow['unlocked_at'][4] ?? time())));
            }
            return [
                'steps' => $steps, 'step' => $step, 'wait' => $wait,
                'quiz_passed'  => !empty($flow['quiz_passed']),
                'claim_amount' => brainpassClaimAmount(),
                'daily_limit'  => brainpassDailyLimit(),
                'today' => ((string) ($row['bp_claim_date'] ?? '') === date('Y-m-d')) ? (int) ($row['bp_claim_count'] ?? 0) : 0,
                'meter' => $meter,
            ] + waizLearnifyFunnelAdTurn($NL_UID, 'get_brainpass_page');
        };

        if ($action === 'bp_state') {
            $b = $bpBase();
            nlJson(['ok' => true, 'question' => $b['step'] === 1 ? $bpPayload(bpFlowCurrentQuestion()) : null,
                    'tip' => brainWarmupTip()] + $b);
        }
        if ($action === 'bp_answer') {
            $correct = bpFlowSubmitAnswer((string) ($input['answer'] ?? ''));
            nlJson(['ok' => true, 'correct' => $correct,
                'msg' => $correct ? 'Correct! Continue to the next page.' : 'Not quite — here is a fresh question.',
                'question' => $correct ? null : $bpPayload(bpFlowNewQuestion()), 'tip' => brainWarmupTip()] + $bpBase());
        }
        if ($action === 'bp_new') {
            nlJson(['ok' => true, 'question' => $bpPayload(bpFlowNewQuestion()), 'tip' => brainWarmupTip()] + $bpBase());
        }
        if ($action === 'bp_advance') {
            $r = bpFlowAdvance((int) ($input['from'] ?? 0));
            if (empty($r['ok'])) {
                nlJson(['ok' => false, 'msg' => (string) ($r['msg'] ?? 'Finish this page first.'),
                        'wait' => (int) ($r['wait'] ?? 0), 'tip' => brainWarmupTip()] + $bpBase());
            }
            waizLearnifyRecordFunnelAd($NL_UID, 'get_brainpass_page', $input);
            nlJson(['ok' => true, 'tip' => brainWarmupTip()] + $bpBase());
        }
        if ($action === 'bp_claim') {
            $r = bpFlowClaim($NL_UID);
            $b = $bpBase();
            if (empty($r['ok'])) {
                nlJson(['ok' => false, 'msg' => (string) ($r['msg'] ?? 'Could not claim.'), 'limit' => !empty($r['limit']),
                        'question' => $b['step'] === 1 ? $bpPayload(bpFlowCurrentQuestion()) : null, 'tip' => brainWarmupTip()] + $b);
            }
            nlJson(['ok' => true, 'granted' => (int) ($r['granted'] ?? 0),
                'msg' => '+' . (int) ($r['granted'] ?? 0) . ' BrainPass added.',
                'question' => $bpPayload(bpFlowCurrentQuestion()), 'tip' => brainWarmupTip()] + $b);
        }
        nlJson(['ok' => false, 'msg' => 'Unknown action.'], 400);
    }

    /* ── exam score-reward tiers (dashboard › Exam › Reward tiers) ─────────────
       Read-only. The claim itself stays exam_claim_rewards in the old handler,
       which flips rewards_claimed atomically before paying. Points and Waiz Cash
       go through the same regional multipliers that claim applies. */
    if ($action === 'exam_tiers') {
        if (function_exists('ensureExamTables')) ensureExamTables($db);
        $rows = $db->query("SELECT min_correct, max_correct, reward_points, reward_xp, reward_waizcash, label
                              FROM waiz_exam_reward_tiers WHERE active = 1 ORDER BY min_correct ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $exDate = (string) ($input['exam_date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $exDate)) {
            $exDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        }
        $exBatch = (int) ($input['batch_no'] ?? 0);
        $st = $db->prepare("SELECT correct_count, rewards_claimed FROM waiz_exam_attempts
                             WHERE user_id = ? AND exam_date = ? AND status = 'completed'" . ($exBatch > 0 ? ' AND batch_no = ?' : '') . "
                             ORDER BY batch_no DESC LIMIT 1");
        $st->execute($exBatch > 0 ? [$NL_UID, $exDate, $exBatch] : [$NL_UID, $exDate]);
        $att = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        nlJson([
            'ok'        => true,
            'completed' => (bool) $att,
            'claimed'   => $att ? (int) $att['rewards_claimed'] === 1 : false,
            'correct'   => $att ? (int) $att['correct_count'] : 0,
            'tiers'     => array_map(static function (array $t) use ($NL_UID): array {
                $pts = (int) $t['reward_points'];
                $wc  = round((float) $t['reward_waizcash'], 2);
                return [
                    'min'    => (int) $t['min_correct'],
                    'max'    => (int) $t['max_correct'],
                    'points' => function_exists('waizRegionPoints') ? waizRegionPoints($NL_UID, $pts) : $pts,
                    'xp'     => (int) $t['reward_xp'],
                    'wc'     => function_exists('waizRegionWc') ? waizRegionWc($NL_UID, $wc) : $wc,
                    'label'  => (string) ($t['label'] ?? ''),
                ];
            }, $rows),
        ]);
    }

    nlJson(['ok' => false, 'msg' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('learnify api (' . $action . '): ' . $e->getMessage());
    nlJson(['ok' => false, 'msg' => 'Something went wrong. Try again.'], 500);
}
