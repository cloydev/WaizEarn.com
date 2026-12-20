<?php
/**
 * Polls and quizzes — a Telegram feature the apps never used (2026-09-23).
 *
 * A poll is not a post with buttons: Telegram renders it natively, counts the
 * votes itself and shows every member the running result. A quiz poll marks
 * one option correct and can explain why.
 *
 * Sent to any verified destination (Announcements › Groups & channels) and,
 * optionally, privately to the bot's own subscribers. Results come back on the
 * webhook as `poll` updates, so the dashboard shows live counts without asking
 * Telegram for anything, and Close writes the final numbers.
 */
if (!function_exists('waizPollEnsureSchema')) {

    function waizPollEnsureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        $db = $db ?: getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_polls (
            id INT(11) NOT NULL AUTO_INCREMENT,
            bot VARCHAR(32) NOT NULL,
            question VARCHAR(300) NOT NULL,
            options_json TEXT NOT NULL,
            kind VARCHAR(8) NOT NULL DEFAULT 'regular',
            correct_option TINYINT NOT NULL DEFAULT 0,
            explanation VARCHAR(200) NOT NULL DEFAULT '',
            is_anonymous TINYINT(1) NOT NULL DEFAULT 1,
            allows_multiple TINYINT(1) NOT NULL DEFAULT 0,
            open_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            target_ids_json TEXT NULL,
            to_subscribers TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'draft',
            total_voters INT NOT NULL DEFAULT 0,
            results_json TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at DATETIME NULL,
            closed_at DATETIME NULL,
            PRIMARY KEY (id), KEY idx_bot_status (bot, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_poll_sends (
            poll_id INT(11) NOT NULL,
            chat_id BIGINT NOT NULL,
            message_id BIGINT NOT NULL DEFAULT 0,
            tg_poll_id VARCHAR(64) NOT NULL DEFAULT '',
            total_voters INT NOT NULL DEFAULT 0,
            results_json TEXT NULL,
            is_closed TINYINT(1) NOT NULL DEFAULT 0,
            error_text VARCHAR(300) NOT NULL DEFAULT '',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (poll_id, chat_id), KEY idx_tg_poll (tg_poll_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** Telegram's own limits, enforced before anything is sent. */
    function waizPollValidate(array $in): array
    {
        $question = trim((string) ($in['question'] ?? ''));
        if ($question === '') throw new DomainException('A poll needs a question.');
        if (mb_strlen($question) > 300) throw new DomainException('A question is at most 300 characters.');
        $options = [];
        foreach ((array) ($in['options'] ?? []) as $o) {
            $o = trim((string) $o);
            if ($o === '') continue;
            if (mb_strlen($o) > 100) throw new DomainException('Each answer is at most 100 characters.');
            $options[] = $o;
        }
        if (count($options) < 2) throw new DomainException('Give at least two answers.');
        if (count($options) > 10) throw new DomainException('Telegram allows at most 10 answers.');
        $kind = (string) ($in['kind'] ?? 'regular') === 'quiz' ? 'quiz' : 'regular';
        $correct = max(0, min(count($options) - 1, (int) ($in['correct_option'] ?? 0)));
        $explanation = mb_substr(trim((string) ($in['explanation'] ?? '')), 0, 200);
        $multiple = $kind === 'quiz' ? false : !empty($in['allows_multiple']);
        // A quiz must not be anonymous-only: Telegram requires a quiz to have
        // exactly one correct answer and forbids multiple answers.
        return [
            'question' => $question, 'options' => $options, 'kind' => $kind,
            'correct_option' => $kind === 'quiz' ? $correct : 0,
            'explanation' => $kind === 'quiz' ? $explanation : '',
            'is_anonymous' => !empty($in['is_anonymous']),
            'allows_multiple' => $multiple,
            'open_minutes' => max(0, min(1440, (int) ($in['open_minutes'] ?? 0))),
        ];
    }

    function waizPollSave(string $bot, array $in): array
    {
        waizPollEnsureSchema();
        if (!isset(waizBotRegistry()[$bot])) throw new DomainException('Choose a configured bot.');
        $p = waizPollValidate($in);
        $targets = array_values(array_unique(array_filter(array_map('intval', (array) ($in['target_ids'] ?? [])))));
        $toSubs = !empty($in['to_subscribers']);
        if (!$targets && !$toSubs) throw new DomainException('Choose where the poll goes.');
        $db = getDB();
        $id = (int) ($in['id'] ?? 0);
        if ($id > 0) {
            $row = waizPollRow($id);
            if ($row['status'] !== 'draft') throw new DomainException('A poll that is already out cannot be rewritten — close it and make a new one.');
            $db->prepare('UPDATE waiz_bot_polls SET bot=?, question=?, options_json=?, kind=?, correct_option=?, explanation=?, is_anonymous=?, allows_multiple=?, open_minutes=?, target_ids_json=?, to_subscribers=? WHERE id=?')
               ->execute([$bot, $p['question'], json_encode($p['options'], JSON_UNESCAPED_UNICODE), $p['kind'], $p['correct_option'], $p['explanation'],
                          $p['is_anonymous'] ? 1 : 0, $p['allows_multiple'] ? 1 : 0, $p['open_minutes'], json_encode($targets), $toSubs ? 1 : 0, $id]);
        } else {
            $db->prepare("INSERT INTO waiz_bot_polls (bot, question, options_json, kind, correct_option, explanation, is_anonymous, allows_multiple, open_minutes, target_ids_json, to_subscribers, status) VALUES (?,?,?,?,?,?,?,?,?,?,?, 'draft')")
               ->execute([$bot, $p['question'], json_encode($p['options'], JSON_UNESCAPED_UNICODE), $p['kind'], $p['correct_option'], $p['explanation'],
                          $p['is_anonymous'] ? 1 : 0, $p['allows_multiple'] ? 1 : 0, $p['open_minutes'], json_encode($targets), $toSubs ? 1 : 0]);
            $id = (int) $db->lastInsertId();
        }
        return ['success' => true, 'id' => $id, 'message' => 'Poll saved as a draft.', 'poll' => waizPollGet($id)];
    }

    function waizPollRow(int $id): array
    {
        waizPollEnsureSchema();
        $q = getDB()->prepare('SELECT * FROM waiz_bot_polls WHERE id = ? LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('That poll no longer exists.');
        return $row;
    }

    /** One poll with its per-chat results, ready for the dashboard. */
    function waizPollGet(int $id): array
    {
        $row = waizPollRow($id);
        $q = getDB()->prepare('SELECT s.*, c.title, c.username FROM waiz_bot_poll_sends s LEFT JOIN waiz_bot_broadcast_chats c ON c.chat_id = s.chat_id WHERE s.poll_id = ? ORDER BY s.chat_id');
        $q->execute([$id]);
        $options = json_decode((string) $row['options_json'], true) ?: [];
        $totals = array_fill(0, count($options), 0);
        $sends = [];
        $voters = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $s) {
            $counts = json_decode((string) ($s['results_json'] ?? '[]'), true) ?: [];
            foreach ($counts as $i => $n) if (isset($totals[$i])) $totals[$i] += (int) $n;
            $voters += (int) $s['total_voters'];
            $sends[] = [
                'chat_id' => (int) $s['chat_id'], 'title' => (string) ($s['title'] ?: ('Chat ' . $s['chat_id'])),
                'username' => (string) ($s['username'] ?? ''), 'message_id' => (int) $s['message_id'],
                'voters' => (int) $s['total_voters'], 'counts' => array_map('intval', $counts),
                'closed' => (int) $s['is_closed'] === 1, 'error_text' => (string) $s['error_text'],
                'link' => (int) $s['message_id'] > 0 && trim((string) ($s['username'] ?? '')) !== '' ? 'https://t.me/' . ltrim((string) $s['username'], '@') . '/' . (int) $s['message_id'] : '',
            ];
        }
        return [
            'id' => (int) $row['id'], 'bot' => (string) $row['bot'], 'question' => (string) $row['question'],
            'options' => $options, 'kind' => (string) $row['kind'], 'correct_option' => (int) $row['correct_option'],
            'explanation' => (string) $row['explanation'], 'is_anonymous' => (int) $row['is_anonymous'] === 1,
            'allows_multiple' => (int) $row['allows_multiple'] === 1, 'open_minutes' => (int) $row['open_minutes'],
            'target_ids' => array_map('intval', json_decode((string) ($row['target_ids_json'] ?? '[]'), true) ?: []),
            'to_subscribers' => (int) $row['to_subscribers'] === 1, 'status' => (string) $row['status'],
            'created_at' => (string) $row['created_at'], 'sent_at' => (string) ($row['sent_at'] ?? ''), 'closed_at' => (string) ($row['closed_at'] ?? ''),
            'sends' => $sends, 'totals' => $totals, 'voters' => $voters,
        ];
    }

    function waizPollList(string $bot = '', int $limit = 25): array
    {
        waizPollEnsureSchema();
        $sql = 'SELECT id FROM waiz_bot_polls' . ($bot !== '' ? ' WHERE bot = ?' : '') . ' ORDER BY id DESC LIMIT ' . max(1, min(50, $limit));
        $q = getDB()->prepare($sql);
        $q->execute($bot !== '' ? [$bot] : []);
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) $out[] = waizPollGet((int) $id);
        return $out;
    }

    /** Publish it. Each destination gets its own poll, with its own counts. */
    function waizPollSend(int $id): array
    {
        $row = waizPollRow($id);
        if (in_array((string) $row['status'], ['sent', 'closed'], true)) throw new DomainException('That poll is already out.');
        $bot = (string) $row['bot'];
        if (waizBotToken($bot) === '') throw new DomainException('That bot has no API token.');
        $db = getDB();
        $options = json_decode((string) $row['options_json'], true) ?: [];
        $params = [
            'question' => (string) $row['question'],
            'options' => json_encode(array_values($options), JSON_UNESCAPED_UNICODE),
            'is_anonymous' => (int) $row['is_anonymous'] === 1,
            'type' => (string) $row['kind'] === 'quiz' ? 'quiz' : 'regular',
            'allows_multiple_answers' => (int) $row['allows_multiple'] === 1,
        ];
        if ((string) $row['kind'] === 'quiz') {
            $params['correct_option_id'] = (int) $row['correct_option'];
            if ((string) $row['explanation'] !== '') $params['explanation'] = (string) $row['explanation'];
        }
        if ((int) $row['open_minutes'] > 0) $params['open_period'] = max(5, min(600, (int) $row['open_minutes'] * 60));

        $allowed = [];
        foreach (getBotBroadcastChats($bot) as $c) if (!empty($c['active']) && !empty($c['can_post'])) $allowed[(int) $c['chat_id']] = $c;
        $targets = array_map('intval', json_decode((string) ($row['target_ids_json'] ?? '[]'), true) ?: []);
        $seed = $db->prepare('INSERT INTO waiz_bot_poll_sends (poll_id, chat_id, message_id, tg_poll_id, error_text) VALUES (?,?,?,?,?)
                              ON DUPLICATE KEY UPDATE message_id=VALUES(message_id), tg_poll_id=VALUES(tg_poll_id), error_text=VALUES(error_text)');
        $sent = 0;
        $problems = [];
        foreach ($targets as $chatId) {
            if (!isset($allowed[$chatId])) { $problems[] = 'A destination is no longer one this bot can post to.'; continue; }
            $res = waizBotApiFor($bot, 'sendPoll', ['chat_id' => $chatId] + $params);
            if ($res === null) {
                $problems[] = (string) $allowed[$chatId]['title'] . ': ' . (string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused the poll.');
                $seed->execute([$id, $chatId, 0, '', mb_substr((string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused.'), 0, 300)]);
                continue;
            }
            $seed->execute([$id, $chatId, (int) ($res['message_id'] ?? 0), (string) ($res['poll']['id'] ?? ''), '']);
            $sent++;
        }

        // Privately, to everyone who started this bot. Their votes count in the
        // same totals, chat by chat, because Telegram keeps one poll per chat.
        $subs = 0;
        if ((int) $row['to_subscribers'] === 1) {
            foreach (waizTelegramBroadcastRecipients($db, $bot) as $u) {
                $res = waizBotApiFor($bot, 'sendPoll', ['chat_id' => (int) $u['telegram_id']] + $params);
                if ($res === null) continue;
                $seed->execute([$id, (int) $u['telegram_id'], (int) ($res['message_id'] ?? 0), (string) ($res['poll']['id'] ?? ''), '']);
                $subs++;
            }
        }

        $status = ($sent + $subs) > 0 ? 'sent' : 'failed';
        $db->prepare('UPDATE waiz_bot_polls SET status = ?, sent_at = NOW() WHERE id = ?')->execute([$status, $id]);
        return [
            'success' => ($sent + $subs) > 0,
            'message' => $sent + $subs > 0
                ? 'Poll sent to ' . $sent . ' ' . ($sent === 1 ? 'destination' : 'destinations') . ($subs ? ' and ' . $subs . ' subscribers' : '') . '.' . ($problems ? ' ' . count($problems) . ' refused.' : '')
                : 'Telegram refused every send. ' . implode(' · ', array_slice($problems, 0, 2)),
            'problems' => $problems, 'poll' => waizPollGet($id),
        ];
    }

    /**
     * A `poll` update from the webhook: Telegram sends the whole poll back
     * whenever the counts change, so the dashboard never has to ask.
     */
    function waizPollUpdate(array $poll): bool
    {
        $tgId = (string) ($poll['id'] ?? '');
        if ($tgId === '') return false;
        waizPollEnsureSchema();
        $counts = [];
        foreach ((array) ($poll['options'] ?? []) as $o) $counts[] = (int) ($o['voter_count'] ?? 0);
        $db = getDB();
        $q = $db->prepare('UPDATE waiz_bot_poll_sends SET results_json = ?, total_voters = ?, is_closed = ?, updated_at = NOW() WHERE tg_poll_id = ?');
        $q->execute([json_encode($counts), (int) ($poll['total_voter_count'] ?? 0), !empty($poll['is_closed']) ? 1 : 0, $tgId]);
        if ($q->rowCount() === 0) return false;
        // Keep the poll's own totals in step, so a list can show them without
        // reading every send row.
        $db->exec('UPDATE waiz_bot_polls p SET p.total_voters = (SELECT COALESCE(SUM(total_voters),0) FROM waiz_bot_poll_sends s WHERE s.poll_id = p.id)
                    WHERE p.id IN (SELECT poll_id FROM waiz_bot_poll_sends WHERE tg_poll_id = ' . $db->quote($tgId) . ')');
        return true;
    }

    /** Close it everywhere; Telegram answers with the final counts. */
    function waizPollClose(int $id): array
    {
        $row = waizPollRow($id);
        $bot = (string) $row['bot'];
        $db = getDB();
        $q = $db->prepare('SELECT * FROM waiz_bot_poll_sends WHERE poll_id = ? AND is_closed = 0 AND message_id > 0');
        $q->execute([$id]);
        $mark = $db->prepare('UPDATE waiz_bot_poll_sends SET is_closed = 1, results_json = ?, total_voters = ?, updated_at = NOW() WHERE poll_id = ? AND chat_id = ?');
        $closed = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $s) {
            $res = waizBotApiFor($bot, 'stopPoll', ['chat_id' => (int) $s['chat_id'], 'message_id' => (int) $s['message_id']]);
            $counts = [];
            $voters = (int) $s['total_voters'];
            if (is_array($res)) {
                foreach ((array) ($res['options'] ?? []) as $o) $counts[] = (int) ($o['voter_count'] ?? 0);
                // Only trust the closing answer when it actually carries the
                // counts; a thin response must not erase the votes already
                // collected from the webhook.
                if ($counts) $voters = (int) ($res['total_voter_count'] ?? $voters);
            }
            $mark->execute([json_encode($counts ?: (json_decode((string) ($s['results_json'] ?? '[]'), true) ?: [])), $voters, $id, (int) $s['chat_id']]);
            $closed++;
        }
        $final = waizPollGet($id);
        $db->prepare("UPDATE waiz_bot_polls SET status='closed', closed_at=NOW(), results_json=?, total_voters=? WHERE id=?")
           ->execute([json_encode($final['totals']), (int) $final['voters'], $id]);
        return ['success' => true, 'message' => $closed . ' ' . ($closed === 1 ? 'poll' : 'polls') . ' closed. Members can still read the result.', 'poll' => waizPollGet($id)];
    }

    function waizPollDelete(int $id): array
    {
        $row = waizPollRow($id);
        $db = getDB();
        // Remove the message too where Telegram still allows it, so a mistake
        // does not stay in the chat forever.
        if ((string) $row['status'] !== 'draft') {
            $q = $db->prepare('SELECT chat_id, message_id FROM waiz_bot_poll_sends WHERE poll_id = ? AND message_id > 0');
            $q->execute([$id]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $s) {
                waizBotApiFor((string) $row['bot'], 'deleteMessage', ['chat_id' => (int) $s['chat_id'], 'message_id' => (int) $s['message_id']]);
            }
        }
        $db->prepare('DELETE FROM waiz_bot_poll_sends WHERE poll_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM waiz_bot_polls WHERE id = ?')->execute([$id]);
        return ['success' => true, 'message' => 'Poll removed.'];
    }
}
