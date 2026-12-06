<?php
/*
 * Waiz Exam — dashboard admin helpers.
 *
 * Self-contained functions the DASHBOARD (root functions.php) uses to manage the
 * Wednesday exam. They operate on the SAME waiz_exam_* tables the Mini App uses, but
 * carry a unique `waizExam*` prefix so they never collide with the identically-behaving
 * copies inside app/functions.php (the two files are never loaded in the same request).
 *
 * Only getDB() + ensureColumns() + insertWaizCashTransaction()/insertPointsHistory()
 * (all defined in root functions.php) are relied on here.
 */

if (!defined('WAIZ_EXAM_ADMIN_LOADED')) {
    define('WAIZ_EXAM_ADMIN_LOADED', 1);

    function waizExamEnsureTables(PDO $db): void {
        static $done = false;
        if ($done) return;
        $done = true;
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_settings (
            id TINYINT(1) NOT NULL PRIMARY KEY DEFAULT 1,
            timer_minutes INT(11) NOT NULL DEFAULT 30,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("INSERT IGNORE INTO waiz_exam_settings (id, timer_minutes, active) VALUES (1, 30, 1)");
        ensureColumns($db, 'waiz_exam_settings', [
            'per_question_seconds' => "ALTER TABLE waiz_exam_settings ADD COLUMN per_question_seconds INT(11) NOT NULL DEFAULT 10",
            'points_per_question'  => "ALTER TABLE waiz_exam_settings ADD COLUMN points_per_question INT(11) NOT NULL DEFAULT 5",
            'topic'                => "ALTER TABLE waiz_exam_settings ADD COLUMN topic VARCHAR(160) NOT NULL DEFAULT ''",
            // Rank-based rewards for the top 3 finishers (JSON) — the reward the Mini App
            // actually auto-credits when the exam closes. Same column the app reads.
            'top_rewards'          => "ALTER TABLE waiz_exam_settings ADD COLUMN top_rewards TEXT DEFAULT NULL",
            // Question composition (JSON) — which region quiz banks feed the exam and
            // how many of each type, plus whether manual questions are included. Same
            // column examCompositionSettings() reads in app/functions.php.
            'composition'          => "ALTER TABLE waiz_exam_settings ADD COLUMN composition TEXT DEFAULT NULL",
        ]);
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_questions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            type VARCHAR(40) NOT NULL DEFAULT 'multiple_choice',
            question TEXT NOT NULL,
            choices_json LONGTEXT DEFAULT NULL,
            answer VARCHAR(255) NOT NULL,
            answer_text VARCHAR(255) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_exam_questions_active (active, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_reward_tiers (
            id INT(11) NOT NULL AUTO_INCREMENT,
            min_correct INT(11) NOT NULL,
            max_correct INT(11) NOT NULL,
            reward_points INT(11) NOT NULL DEFAULT 0,
            reward_xp INT(11) NOT NULL DEFAULT 0,
            reward_waizcash DECIMAL(10,2) NOT NULL DEFAULT 0,
            reward_keys INT(11) NOT NULL DEFAULT 0,
            label VARCHAR(100) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_chat_filters (
            id INT(11) NOT NULL AUTO_INCREMENT,
            phrase VARCHAR(120) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_exam_filter_phrase (phrase)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // Parse/normalize the top-3 rank reward config. Always returns ranks 1..3.
    // Mirrors examParseTopRewards() in app/functions.php (same JSON shape/column).
    function waizExamParseTopRewards($raw): array {
        $data = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
        if (!is_array($data)) $data = [];
        $out = [];
        for ($rank = 1; $rank <= 3; $rank++) {
            $r = $data[$rank] ?? ($data[(string) $rank] ?? []);
            $r = is_array($r) ? $r : [];
            $out[$rank] = [
                'points' => max(0, (int) ($r['points'] ?? 0)),
                'xp'     => max(0, (int) ($r['xp'] ?? 0)),
                'wc'     => max(0, round((float) ($r['wc'] ?? ($r['waizcash'] ?? 0)), 2)),
            ];
        }
        return $out;
    }

    // Question composition (which region quiz banks + counts + manual). Mirrors
    // examNormalizeComposition() in app/functions.php (same JSON shape/column).
    function waizExamNormalizeComposition($raw): array {
        $data = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
        $default = [
            'include_manual' => 1,
            'banks' => [
                'easy'       => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
                'starter'    => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
                'challenger' => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
                'hard'       => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
            ],
        ];
        if (!is_array($data)) return $default;
        $out = ['include_manual' => !empty($data['include_manual']) ? 1 : 0, 'banks' => []];
        $banks = is_array($data['banks'] ?? null) ? $data['banks'] : [];
        foreach (['easy', 'starter', 'challenger', 'hard'] as $d) {
            $b = is_array($banks[$d] ?? null) ? $banks[$d] : [];
            $out['banks'][$d] = [
                'enabled'         => !empty($b['enabled']) ? 1 : 0,
                'multiple_choice' => max(0, min(100, (int) ($b['multiple_choice'] ?? 0))),
                'identification'  => max(0, min(100, (int) ($b['identification'] ?? 0))),
            ];
        }
        return $out;
    }

    // Live inventory of each region quiz bank so the dashboard can show the admin
    // how many questions are actually available to draw from per type/difficulty.
    function waizExamBankInventory(): array {
        $db = getDB();
        $out = [];
        try {
            $rows = $db->query("SELECT bank, type, COUNT(*) c FROM quiz_questions WHERE active = 1 GROUP BY bank, type")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $out[(string) $r['bank']][(string) $r['type']] = (int) $r['c'];
            }
        } catch (Throwable $e) {}
        return $out;
    }

    function waizExamGetSettings(): array {
        $db = getDB(); waizExamEnsureTables($db);
        $row = $db->query("SELECT * FROM waiz_exam_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $questionCount = (int) $db->query("SELECT COUNT(*) FROM waiz_exam_questions WHERE active = 1")->fetchColumn();
        return [
            'timer_minutes'        => max(1, min(240, (int) ($row['timer_minutes'] ?? 30))),
            'per_question_seconds' => max(5, min(300, (int) ($row['per_question_seconds'] ?? 10))),
            'points_per_question'  => max(0, min(1000, (int) ($row['points_per_question'] ?? 5))),
            'topic'                => trim((string) ($row['topic'] ?? '')),
            'active'               => (int) ($row['active'] ?? 1) === 1,
            'question_count'       => $questionCount,
            'top_rewards'          => waizExamParseTopRewards($row['top_rewards'] ?? ''),
            'composition'          => waizExamNormalizeComposition($row['composition'] ?? null),
            'bank_inventory'       => waizExamBankInventory(),
        ];
    }

    function waizExamSaveComposition(array $d): array {
        $db = getDB(); waizExamEnsureTables($db);
        $raw = $d['composition'] ?? null;
        if (is_string($raw)) { $decoded = json_decode($raw, true); if (is_array($decoded)) $raw = $decoded; }
        $norm = waizExamNormalizeComposition($raw);
        $db->prepare("UPDATE waiz_exam_settings SET composition = ? WHERE id = 1")
           ->execute([json_encode($norm, JSON_UNESCAPED_SLASHES)]);
        return ['success' => true, 'message' => 'Exam composition saved.', 'composition' => $norm];
    }

    function waizExamSaveSettings(array $d): array {
        $db = getDB(); waizExamEnsureTables($db);
        $timer      = max(1, min(240, (int) ($d['timer_minutes'] ?? 30)));
        $perQ       = max(5, min(300, (int) ($d['per_question_seconds'] ?? 10)));
        $points     = max(0, min(1000, (int) ($d['points_per_question'] ?? 5)));
        $topic      = mb_substr(trim((string) ($d['topic'] ?? '')), 0, 160);
        $active     = !empty($d['active']) && $d['active'] !== '0' ? 1 : 0;
        $db->prepare("UPDATE waiz_exam_settings SET timer_minutes=?, per_question_seconds=?, points_per_question=?, topic=?, active=?, updated_at=NOW() WHERE id=1")
           ->execute([$timer, $perQ, $points, $topic, $active]);
        // Top-3 winner rewards (JSON) — only touched when the dashboard posts them, so a
        // settings save from an older form can never wipe existing rewards.
        if (isset($d['top_rewards'])) {
            $raw = $d['top_rewards'];
            if (is_string($raw)) { $decoded = json_decode($raw, true); if (is_array($decoded)) $raw = $decoded; }
            $db->prepare("UPDATE waiz_exam_settings SET top_rewards = ? WHERE id = 1")
               ->execute([json_encode(waizExamParseTopRewards($raw), JSON_UNESCAPED_SLASHES)]);
        }
        if (isset($d['composition'])) {
            $raw = $d['composition'];
            if (is_string($raw)) { $decoded = json_decode($raw, true); if (is_array($decoded)) $raw = $decoded; }
            $db->prepare("UPDATE waiz_exam_settings SET composition = ? WHERE id = 1")
               ->execute([json_encode(waizExamNormalizeComposition($raw), JSON_UNESCAPED_SLASHES)]);
        }
        return ['success' => true, 'message' => 'Exam settings saved.'] + waizExamGetSettings();
    }

    // Question types match the Quiz Bank's vocabulary: multiple_choice (4 fixed choices
    // A-D), identification (free-text answer), math (free-text/numeric answer, graded
    // the same way as identification via quizNormalizeAnswer in the Mini App).
    function waizExamQuestionTypes(): array {
        return ['multiple_choice' => 'Multiple Choice', 'identification' => 'Identification', 'math' => 'Math'];
    }

    function waizExamSaveQuestion(array $data): array {
        $db = getDB(); waizExamEnsureTables($db);
        $types = waizExamQuestionTypes();
        $type = (string) ($data['type'] ?? '');
        if (!isset($types[$type])) $type = 'multiple_choice';
        $question = trim((string) ($data['question'] ?? ''));
        if ($question === '') return ['success' => false, 'message' => 'Question text is required.'];

        $choices = [];
        $answer = '';
        $answerText = '';
        if ($type === 'multiple_choice') {
            foreach (['A', 'B', 'C', 'D'] as $l) $choices[$l] = trim((string) ($data['choice_' . strtolower($l)] ?? ''));
            $filled = array_filter($choices, static function ($v) { return $v !== ''; });
            if (count($filled) < 2) return ['success' => false, 'message' => 'Provide at least two choices.'];
            $answer = strtoupper(trim((string) ($data['answer'] ?? '')));
            if (!isset($choices[$answer]) || $choices[$answer] === '') {
                return ['success' => false, 'message' => 'Pick which choice (A, B, C or D) is correct — that choice must be filled in.'];
            }
            $answerText = $choices[$answer];
        } else {
            // identification / math — single free-text/numeric answer
            $answer = trim((string) ($data['answer'] ?? ''));
            if ($answer === '') return ['success' => false, 'message' => 'Answer is required.'];
            $answerText = $answer;
        }

        $id = (int) ($data['question_id'] ?? 0);
        $choicesJson = $type === 'multiple_choice' ? json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        if ($id > 0) {
            $db->prepare("UPDATE waiz_exam_questions SET type=?, question=?, choices_json=?, answer=?, answer_text=?, updated_at=NOW() WHERE id=?")
               ->execute([$type, $question, $choicesJson, $answer, $answerText, $id]);
            return ['success' => true, 'message' => 'Exam question updated.', 'id' => $id];
        }
        $db->prepare("INSERT INTO waiz_exam_questions (type, question, choices_json, answer, answer_text, active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())")
           ->execute([$type, $question, $choicesJson, $answer, $answerText]);
        return ['success' => true, 'message' => 'Exam question added.', 'id' => (int) $db->lastInsertId()];
    }

    function waizExamListQuestions(int $limit = 300): array {
        $db = getDB(); waizExamEnsureTables($db);
        $limit = max(1, min(1000, $limit));
        $rows = $db->query("SELECT id, type, question, choices_json, answer, answer_text FROM waiz_exam_questions WHERE active = 1 ORDER BY id DESC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $choices = json_decode((string) ($r['choices_json'] ?? ''), true);
            $out[] = [
                'id'       => (int) $r['id'],
                'type'     => (string) $r['type'],
                'question' => (string) $r['question'],
                'choices'  => is_array($choices) ? $choices : [],
                'answer'   => (string) $r['answer'],
                'answer_text' => (string) ($r['answer_text'] ?? ''),
            ];
        }
        return ['success' => true, 'questions' => $out];
    }

    function waizExamDeleteQuestion(int $id): array {
        $db = getDB(); waizExamEnsureTables($db);
        $db->prepare("UPDATE waiz_exam_questions SET active = 0 WHERE id = ?")->execute([$id]);
        return ['success' => true, 'message' => 'Question removed.'];
    }

    function waizExamDeleteAllQuestions(): array {
        $db = getDB(); waizExamEnsureTables($db);
        $count = (int) $db->query("SELECT COUNT(*) FROM waiz_exam_questions WHERE active = 1")->fetchColumn();
        $db->exec("UPDATE waiz_exam_questions SET active = 0 WHERE active = 1");
        return ['success' => true, 'message' => $count . ' question' . ($count === 1 ? '' : 's') . ' removed.', 'removed' => $count];
    }

    function waizExamSaveRewardTier(array $data): array {
        $db = getDB(); waizExamEnsureTables($db);
        $min = max(0, (int) ($data['min_correct'] ?? 0));
        $max = max($min, (int) ($data['max_correct'] ?? 0));
        $pts = max(0, (int) ($data['reward_points'] ?? 0));
        $xp = max(0, (int) ($data['reward_xp'] ?? 0));
        $wc = max(0, round((float) ($data['reward_waizcash'] ?? 0), 2));
        $keys = 0; // Keys were retired on 2026-09-11.
        $label = mb_substr(trim((string) ($data['label'] ?? '')), 0, 100);
        $id = (int) ($data['tier_id'] ?? 0);
        if ($id > 0) {
            $db->prepare("UPDATE waiz_exam_reward_tiers SET min_correct=?, max_correct=?, reward_points=?, reward_xp=?, reward_waizcash=?, reward_keys=?, label=? WHERE id=?")
               ->execute([$min, $max, $pts, $xp, $wc, $keys, $label, $id]);
            return ['success' => true, 'message' => 'Reward tier updated.'];
        }
        $db->prepare("INSERT INTO waiz_exam_reward_tiers (min_correct, max_correct, reward_points, reward_xp, reward_waizcash, reward_keys, label) VALUES (?,?,?,?,?,?,?)")
           ->execute([$min, $max, $pts, $xp, $wc, $keys, $label]);
        return ['success' => true, 'message' => 'Reward tier added.'];
    }

    function waizExamListRewardTiers(): array {
        $db = getDB(); waizExamEnsureTables($db);
        $rows = $db->query("SELECT * FROM waiz_exam_reward_tiers WHERE active = 1 ORDER BY min_correct ASC")->fetchAll(PDO::FETCH_ASSOC);
        return ['success' => true, 'tiers' => $rows];
    }

    function waizExamDeleteRewardTier(int $id): array {
        $db = getDB(); waizExamEnsureTables($db);
        $db->prepare("DELETE FROM waiz_exam_reward_tiers WHERE id = ?")->execute([$id]);
        return ['success' => true, 'message' => 'Reward tier removed.'];
    }

    function waizExamListChatFilters(): array {
        $db = getDB(); waizExamEnsureTables($db);
        $rows = $db->query("SELECT id, phrase FROM waiz_exam_chat_filters WHERE active = 1 ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        return ['success' => true, 'filters' => $rows];
    }

    function waizExamAddChatFilter(string $phrase): array {
        $phrase = mb_substr(trim($phrase), 0, 120);
        if ($phrase === '') return ['success' => false, 'message' => 'Phrase cannot be empty.'];
        $db = getDB(); waizExamEnsureTables($db);
        $db->prepare("INSERT IGNORE INTO waiz_exam_chat_filters (phrase, active) VALUES (?, 1)")->execute([$phrase]);
        return ['success' => true, 'message' => 'Filter added.'];
    }

    function waizExamDeleteChatFilter(int $id): array {
        $db = getDB(); waizExamEnsureTables($db);
        $db->prepare("DELETE FROM waiz_exam_chat_filters WHERE id = ?")->execute([$id]);
        return ['success' => true, 'message' => 'Filter removed.'];
    }

    // Lightweight, current roster payload for the Telegram announcement image.
    // The image is built in the dashboard immediately before the bot sends it.
    function waizExamAnnouncementSnapshot(): array {
        $db = getDB(); waizExamEnsureTables($db);
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
        $date = $now->format('Y-m-d');
        $settings = waizExamGetSettings();
        $participants = [];
        if (waizTableExistsSafe($db, 'waiz_exam_attempts')) {
            $st = $db->prepare("SELECT a.batch_no, a.status, COALESCE(u.username, 'User') AS username
                FROM waiz_exam_attempts a LEFT JOIN users u ON u.id = a.user_id
                WHERE a.exam_date = ? AND a.status IN ('joined', 'active', 'completed')
                ORDER BY a.batch_no ASC, a.started_at ASC, a.id ASC LIMIT 18");
            $st->execute([$date]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $participants[] = ['username' => (string) $row['username'], 'batch_no' => (int) $row['batch_no'], 'status' => (string) $row['status']];
            }
        }
        return [
            'success' => true, 'exam_date' => $date, 'topic' => (string) ($settings['topic'] ?? ''),
            'active' => !empty($settings['active']) && $now->format('N') === '3', 'participant_count' => count($participants),
            'participants' => $participants, 'join_url' => 'https://waizearn.com/app/'
        ];
    }

    // Top scores of the most recent exam date that has completed attempts.
    function waizExamTopScores(int $limit = 10): array {
        $db = getDB(); waizExamEnsureTables($db);
        $limit = max(1, min(50, $limit));
        if (!waizTableExistsSafe($db, 'waiz_exam_attempts')) {
            return ['success' => true, 'exam_date' => null, 'scores' => []];
        }
        $date = $db->query("SELECT exam_date FROM waiz_exam_attempts WHERE status = 'completed' ORDER BY exam_date DESC LIMIT 1")->fetchColumn();
        if (!$date) return ['success' => true, 'exam_date' => null, 'scores' => []];
        $st = $db->prepare("
            SELECT a.correct_count, a.total_time_ms, a.points_earned,
                   COALESCE(u.username, 'User') AS username
            FROM waiz_exam_attempts a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.exam_date = ? AND a.status = 'completed'
            ORDER BY a.correct_count DESC, a.total_time_ms ASC
            LIMIT {$limit}
        ");
        $st->execute([$date]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $scores = [];
        $rank = 0;
        foreach ($rows as $r) {
            $rank++;
            $scores[] = [
                'rank'          => $rank,
                'username'      => (string) $r['username'],
                'correct_count' => (int) $r['correct_count'],
                'total_time_ms' => (int) $r['total_time_ms'],
                'points_earned' => (int) $r['points_earned'],
            ];
        }
        return ['success' => true, 'exam_date' => $date, 'scores' => $scores];
    }

    // Small guard: some installs may not have run an exam yet (attempts table absent).
    function waizTableExistsSafe(PDO $db, string $table): bool {
        try {
            $st = $db->prepare("SHOW TABLES LIKE ?");
            $st->execute([$table]);
            return (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }
}
