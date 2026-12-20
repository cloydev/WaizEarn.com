<?php
declare(strict_types=1);
/**
 * Bonus card authoring.
 *
 * A card points OUTWARD, at another app: "answer 1,000 questions correctly in
 * Learnify". Hearnify pays for it, which is what makes it worth opening the
 * other app for. The metric list is deliberately CLOSED — a card can only watch
 * a counter this codebase actually knows how to read, so a typo produces a
 * refusal here rather than a card that silently never progresses.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/**
 * Every metric a card may watch, and where it is read from. Anything not on
 * this list cannot be saved — see the class comment.
 */
const HFB_METRICS = ['learnify_correct' => 'Learnify — new correct answers'];

/**
 * Validate and write one card (throws DomainException). Shared by the
 * single-card save and the board, so both refuse exactly the same things.
 */
function hfbSaveCard(PDO $db, array $in): void
{
    $key = strtolower(trim((string) ($in['card_key'] ?? '')));
    $key = (string) preg_replace('~[^a-z0-9_]~', '', $key);
    if ($key === '') throw new DomainException('Give the card a key (letters, numbers and _).');

    $metric = (string) ($in['metric'] ?? '');
    if (!isset(HFB_METRICS[$metric])) throw new DomainException('Choose a metric the app knows how to read.');
    $url=trim((string)($in['cta_url']??''));
    if($url!=='' && !preg_match('~^https://[^\s]+$|^/(?!/)[^\s]*$~i',$url))throw new DomainException('Use an HTTPS or site-relative app link.');
    $existing=$db->prepare('SELECT metric,threshold,reward_type,reward_amount,from_start FROM hf_bonus_cards WHERE card_key=?');
    $existing->execute([$key]);$previous=$existing->fetch(PDO::FETCH_ASSOC);
    if($previous){
        $started=$db->prepare('SELECT COUNT(*) FROM hf_bonus_starts WHERE card_key=?');$started->execute([$key]);
        if((int)$started->fetchColumn()>0 && ($previous['metric']!==$metric || (int)$previous['threshold']!==(int)($in['threshold']??1) || $previous['reward_type']!==($in['reward_type']??'points') || (int)$previous['reward_amount']!==(int)($in['reward_amount']??0) || !(int)$previous['from_start'])){
            throw new DomainException('Listeners have started this card. Create a new card to change its target, metric, or reward.');
        }
    }

    $title = trim((string) ($in['title'] ?? ''));
    if ($title === '') throw new DomainException('Give the card a title.');

    $type = (string) ($in['reward_type'] ?? 'points');
    if (!in_array($type, ['points', 'tickets', 'cash'], true)) $type = 'points';

    $threshold = max(1, (int) ($in['threshold'] ?? 1));
    $amount    = max(0, (int) ($in['reward_amount'] ?? 0));
    if ($amount < 1) throw new DomainException('A card that pays nothing is not a bonus.');

    $db->prepare(
        'INSERT INTO hf_bonus_cards
           (card_key,title,subtitle,description,steps_json,cta_label,cta_url,app,metric,threshold,
            reward_type,reward_amount,accent,icon,repeatable,from_start,sort_order,is_active,
            starts_at,expires_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
           title=VALUES(title), subtitle=VALUES(subtitle), description=VALUES(description),
           steps_json=VALUES(steps_json), cta_label=VALUES(cta_label), cta_url=VALUES(cta_url),
           app=VALUES(app), metric=VALUES(metric), threshold=VALUES(threshold),
           reward_type=VALUES(reward_type), reward_amount=VALUES(reward_amount),
           accent=VALUES(accent), icon=VALUES(icon), from_start=VALUES(from_start),
           sort_order=VALUES(sort_order), is_active=VALUES(is_active),
           starts_at=VALUES(starts_at), expires_at=VALUES(expires_at)'
    )->execute([
        $key,
        mb_substr($title, 0, 120),
        mb_substr(trim((string) ($in['subtitle'] ?? '')), 0, 190),
        mb_substr(trim((string) ($in['description'] ?? '')), 0, 2000),
        mb_substr(trim((string) ($in['steps'] ?? '')), 0, 2000),
        mb_substr(trim((string) ($in['cta_label'] ?? '')), 0, 60),
        mb_substr(trim((string) ($in['cta_url'] ?? '')), 0, 500),
        'learnify',
        $metric, $threshold, $type, $amount,
        mb_substr(trim((string) ($in['accent'] ?? 'cyan')), 0, 16),
        mb_substr(trim((string) ($in['icon'] ?? 'gift')), 0, 24),
        1,
        (int) ($in['sort_order'] ?? 0),
        !empty($in['is_active']) ? 1 : 0,
        // Blank means "no limit that side". An expired card vanishes
        // from the board on the listener's next look.
        trim((string)($in['starts_at'] ?? '')) === '' ? null : date('Y-m-d H:i:s', strtotime((string)$in['starts_at']) ?: time()),
        trim((string)($in['expires_at'] ?? '')) === '' ? null : date('Y-m-d H:i:s', strtotime((string)$in['expires_at']) ?: time()),
    ]);
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    $db = getHearnifyDB();

    if ($op === 'list') {
        $rows = $db->query('SELECT * FROM hf_bonus_cards ORDER BY is_active DESC, sort_order, id')
                   ->fetchAll(PDO::FETCH_ASSOC) ?: [];
        // How many listeners have started / claimed each card — the only two
        // numbers that say whether a card is working.
        foreach ($rows as &$r) {
            $k = (string) $r['card_key'];
            $q = $db->prepare('SELECT COUNT(*) FROM hf_bonus_starts WHERE card_key = ?');
            $q->execute([$k]); $r['starts'] = (int) $q->fetchColumn();
            $q = $db->prepare('SELECT COUNT(*) FROM hf_bonus_claims WHERE card_key = ?');
            $q->execute([$k]); $r['claims'] = (int) $q->fetchColumn();
        }
        unset($r);
        dashJson(['success' => true, 'rows' => $rows, 'metrics' => HFB_METRICS]);
    }

    if ($op === 'save') {
        hfbSaveCard($db, $input);
        dashJson(['success' => true, 'message' => 'Card saved.']);
    }

    /*
     * ONE BOARD, ONE SAVE (2026-09-22). The board posts only the cards the
     * admin edited or added. A card whose only change is Live on/off is
     * switched directly, as the old Turn on / Turn off button did — a started
     * card is locked against target and reward changes, never against being
     * switched off. Everything else goes through hfbSaveCard(). One
     * transaction: one refused card saves nothing.
     */
    if ($op === 'save_board') {
        $rows = array_values(array_filter(is_array($input['rows'] ?? null) ? $input['rows'] : [], 'is_array'));
        if (!$rows) throw new DomainException('Nothing has changed yet.');
        if (count($rows) > 100) throw new DomainException('Too many cards in one save.');
        $cur = $db->prepare('SELECT * FROM hf_bonus_cards WHERE card_key = ?');
        $norm = static fn($v): string => trim(str_replace('T', ' ', (string) $v));
        $sameTime = static function ($a, $b) use ($norm): bool {
            $a = $norm($a); $b = $norm($b);
            if ($a === '' || $b === '') return $a === $b;
            return substr($a, 0, 16) === substr($b, 0, 16);
        };
        $db->beginTransaction();
        try {
            $saved = 0; $switched = 0;
            foreach ($rows as $r) {
                $key = (string) preg_replace('~[^a-z0-9_]~', '', strtolower(trim((string) ($r['card_key'] ?? ''))));
                $cur->execute([$key]);
                $was = $key !== '' ? $cur->fetch(PDO::FETCH_ASSOC) : false;
                // A NEW row never takes over an existing card by reusing its key.
                if (!empty($r['is_new']) && $was) throw new DomainException('A card with the key "' . $key . '" already exists. Choose another key.');
                if ($was) {
                    $onlySwitch = true;
                    foreach (['title', 'subtitle', 'description', 'cta_label', 'cta_url', 'metric', 'accent', 'icon'] as $k) {
                        if (trim((string) ($r[$k] ?? '')) !== trim((string) ($was[$k] ?? ''))) { $onlySwitch = false; break; }
                    }
                    if ($onlySwitch && trim((string) ($r['steps'] ?? '')) !== trim((string) ($was['steps_json'] ?? ''))) $onlySwitch = false;
                    foreach (['threshold', 'reward_amount', 'sort_order'] as $k) {
                        if ($onlySwitch && (int) ($r[$k] ?? 0) !== (int) ($was[$k] ?? 0)) $onlySwitch = false;
                    }
                    if ($onlySwitch && ((string) ($r['reward_type'] ?? '') !== (string) $was['reward_type']
                        || (int) !empty($r['from_start']) !== (int) $was['from_start']
                        || !$sameTime($r['starts_at'] ?? '', $was['starts_at'] ?? '')
                        || !$sameTime($r['expires_at'] ?? '', $was['expires_at'] ?? ''))) $onlySwitch = false;
                    if ($onlySwitch) {
                        $on = !empty($r['is_active']) ? 1 : 0;
                        if ($on !== (int) $was['is_active']) {
                            $db->prepare('UPDATE hf_bonus_cards SET is_active = ? WHERE card_key = ?')->execute([$on, $key]);
                            $switched++;
                        }
                        continue;
                    }
                }
                try { hfbSaveCard($db, $r); }
                catch (DomainException $e) {
                    $name = trim((string) ($r['title'] ?? '')) ?: ($key ?: 'New card');
                    throw new DomainException($name . ': ' . $e->getMessage());
                }
                $saved++;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $parts = [];
        if ($saved) $parts[] = $saved . ' card' . ($saved === 1 ? '' : 's') . ' saved';
        if ($switched) $parts[] = $switched . ' switched on or off';
        dashJson(['success' => true, 'message' => ($parts ? ucfirst(implode(' · ', $parts)) : 'Nothing needed saving') . '.']);
    }
    if ($op === 'toggle') {
        $q = $db->prepare('UPDATE hf_bonus_cards SET is_active = 1 - is_active WHERE card_key = ?');
        $q->execute([(string) ($input['card_key'] ?? '')]);
        dashJson(['success' => $q->rowCount() > 0, 'message' => 'Card updated.']);
    }

    if ($op === 'delete') {
        /*
         * The card row goes; the CLAIMS stay.
         * A claim is a payment that happened — deleting the evidence because
         * the card was retired would make the ledger unexplainable. The
         * baselines go, because they only mean anything alongside the card.
         */
        $key = (string) ($input['card_key'] ?? '');
        $db->prepare('DELETE FROM hf_bonus_starts WHERE card_key = ?')->execute([$key]);
        $q = $db->prepare('DELETE FROM hf_bonus_cards WHERE card_key = ?');
        $q->execute([$key]);
        dashJson(['success' => $q->rowCount() > 0, 'message' => 'Card deleted. Past claims are kept.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 422);

} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify bonus cards: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That card could not be saved.'], 500);
}
