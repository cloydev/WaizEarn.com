<?php
/**
 * Editable automatic replies for a group or discussion (WAIZEARN CHAT first; every group since 2026-11-15, owner:
 * "when I put that link in group command or auto reply … the bot automatically forwards that post to the group").
 * Each reply is a full card — title, words, up to five images / videos, buttons — and may forward a channel post.
 */
require_once __DIR__ . '/bot-group-commands.php';

/** WAIZEARN CHAT through @waizearn_bot — the group whose replies also answer privately and start switched on. */
function waizGroupIsMainChat(string $bot, int $chat): bool
{
    return $bot === 'company' && in_array($chat, [-1004416172735, -4416172735], true);
}

/** Automatic replies need a place members write in: a group or a channel's discussion group, never a channel. */
function waizGroupAutoAllowed(string $chatType): bool
{
    return in_array($chatType, ['group', 'supergroup'], true);
}

function waizGroupAutoTopics(): array
{
    return ['earn'=>'Earning and getting started', 'withdraw'=>'Withdrawals', 'pending'=>'Pending payments',
        'invite'=>'Inviting friends', 'rewards'=>'Rewards and balance', 'convert'=>'Converting rewards',
        'verify'=>'Joining and verification', 'support'=>'Support', 'about'=>'About WaizEarn', 'rules'=>'Group rules'];
}

function waizGroupAutoSchema(?PDO $db = null): void
{
    $db = $db ?: getDB();
    static $done = [];
    if (isset($done[spl_object_id($db)])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_auto_replies (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, replies_json MEDIUMTEXT NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY(bot,chat_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[spl_object_id($db)] = true;
}

/**
 * "How to Earn" (owner, 2026-11-25): a member who asks how to earn gets "Which app?" with PaldEarn, Hearnify and Learnify
 * buttons — each opens that app on its Tutorials page ("How to Earn" video). The bot deletes its previous answer and
 * posts a new one, so the group never fills up with copies. Admins can edit it (images, videos, Tutorial buttons).
 */
function waizGroupHowToEarnReply(int $enabled = 1): array
{
    // v2 (2026-11-25): more phrases (raffle, getting started) and "📚 Choose App Tutorial" under the three apps.
    require_once __DIR__ . '/bot-tutorial-commands.php';
    return ['id'=>'how_to_earn', 'label'=>'How to Earn', 'match_mode'=>'contains', 'topic'=>'',
        'keywords'=>waizHowToEarnPhrases(),
        'title'=>'How to Earn', 'reply_text'=>'Which app? 👇', 'enabled'=>$enabled, 'replace'=>1, 'media_path'=>'', 'media_type'=>'none',
        'buttons'=>waizTutorialAppButtons(), 'button_columns'=>3];
}

function waizGroupAutoDefaults(array $settings): array
{
    require_once __DIR__ . '/bot-group-faq.php';
    $out = [];
    // WAIZEARN CHAT starts with every common-question reply on; another group starts with them off, so switching
    // automatic replies on there answers only what its admin turns on (its own phrases always run first).
    $on = waizGroupIsMainChat((string) ($settings['bot'] ?? ''), (int) ($settings['chat_id'] ?? 0)) ? 1 : 0;
    $out[] = waizGroupHowToEarnReply($on);
    foreach (waizGroupAutoTopics() as $topic => $label) {
        $answer = waizGroupFaqAnswer($topic, $settings);
        $out[] = ['id'=>$topic, 'label'=>$label, 'match_mode'=>'topic', 'topic'=>$topic, 'keywords'=>[],
            'title'=>$answer['title'], 'reply_text'=>$answer['body'], 'enabled'=>$on,
            'media_path'=>'', 'media_type'=>'none', 'buttons'=>[['type'=>'link', 'text'=>'Open WaizEarn', 'url'=>'https://t.me/waizearn_bot', 'target_app'=>'']], 'button_columns'=>1];
    }
    return $out;
}

function waizGroupAutoList(int $chat, string $bot, array $settings): array
{
    waizGroupAutoSchema();
    $db = getDB();
    $q = $db->prepare('SELECT replies_json FROM waiz_bot_group_auto_replies WHERE bot=? AND chat_id=?');
    $q->execute([$bot, $chat]);
    $json = $q->fetchColumn();
    if ($json === false) {
        $defaults = waizGroupAutoDefaults($settings);
        $db->prepare('INSERT IGNORE INTO waiz_bot_group_auto_replies(bot,chat_id,replies_json) VALUES(?,?,?)')
            ->execute([$bot, $chat, json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
        $q->execute([$bot, $chat]);
        $json = $q->fetchColumn();
    }
    $rows = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($rows) || !array_is_list($rows)) throw new RuntimeException('Invalid saved automatic replies.');
    // Once (2026-11-25): WAIZEARN CHAT's saved replies gain "How to Earn" at the top (switched on). Other groups get it
    // in their defaults, off, like every other default reply there.
    if (waizGroupIsMainChat($bot, $chat) && !in_array('how_to_earn', array_column($rows, 'id'), true)) {
        $mark = $db->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)');
        try { $mark->execute(['group_how_to_earn_v1']); } catch (Throwable $e) { $mark = null; }
        if ($mark && $mark->rowCount() === 1) {
            array_unshift($rows, waizGroupHowToEarnReply(1));
            $db->prepare('UPDATE waiz_bot_group_auto_replies SET replies_json=? WHERE bot=? AND chat_id=?')
                ->execute([json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $bot, $chat]);
        }
    }
    // v2 (2026-11-25): a saved "How to Earn" still holding the first version's phrases or buttons gets the new phrases and
    // the "Choose App Tutorial" button (waizHowToEarnUpgrade keeps what an admin changed).
    foreach ($rows as $i => $row) {
        if (($row['id'] ?? '') !== 'how_to_earn') continue;
        require_once __DIR__ . '/bot-tutorial-commands.php';
        $up = waizHowToEarnUpgrade((array) ($row['keywords'] ?? []), (array) ($row['buttons'] ?? []));
        if (!$up) continue;
        $rows[$i]['keywords'] = $up['keywords']; $rows[$i]['buttons'] = $up['buttons'];
        $db->prepare('UPDATE waiz_bot_group_auto_replies SET replies_json=? WHERE bot=? AND chat_id=? AND replies_json=?')
            ->execute([json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $bot, $chat, (string) $json]);
    }
    return $rows;
}

function waizGroupAutoRevision(array $rows, bool $enabled): string
{
    return hash('sha256', json_encode([$enabled, $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

/** Caller validates first and owns the transaction; lock the destination before replacing its replies. */
function waizGroupAutoWrite(PDO $db, int $chat, string $bot, array $rows, string $revision): void
{
    if (!$db->inTransaction()) throw new LogicException('Automatic replies must be saved in a transaction.');
    $lock = $db->prepare('SELECT faq_enabled FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? FOR UPDATE');
    $lock->execute([$chat, $bot]);
    $enabled = $lock->fetchColumn();
    if ($enabled === false) throw new DomainException('The group connection no longer exists.');
    $q = $db->prepare('SELECT replies_json FROM waiz_bot_group_auto_replies WHERE bot=? AND chat_id=?');
    $q->execute([$bot, $chat]);
    $latest = json_decode((string) $q->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    if (!hash_equals(waizGroupAutoRevision($latest, (bool) $enabled), $revision)) {
        throw new DomainException('Automatic replies changed in another panel. Reopen Group Tools before saving. Your saved replies were not changed.');
    }
    $db->prepare('UPDATE waiz_bot_group_auto_replies SET replies_json=? WHERE bot=? AND chat_id=?')
        ->execute([json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $bot, $chat]);
}

function waizGroupAutoValidate(array $rows): array
{
    require_once __DIR__ . '/bot-group-faq.php';
    if (!array_is_list($rows) || count($rows) > 40) throw new DomainException('Add at most 40 automatic replies.');
    $out = []; $seen = [];
    foreach ($rows as $row) {
        if (!is_array($row)) throw new DomainException('Each automatic reply must be a reply card.');
        $id = (string) ($row['id'] ?? '');
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $id) || isset($seen[$id])) throw new DomainException('Reply IDs must be unique. Reopen Group Tools and try again.');
        $seen[$id] = true;
        $label = trim((string) ($row['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 100 || preg_match('/[\r\n]/', $label)) throw new DomainException('Give each reply a one-line name of up to 100 characters.');
        $mode = (string) ($row['match_mode'] ?? 'contains');
        if (!in_array($mode, ['topic','contains','exact','starts'], true)) throw new DomainException('Choose a supported matching method.');
        $topic = (string) ($row['topic'] ?? '');
        if ($mode === 'topic' && !isset(waizGroupAutoTopics()[$topic])) throw new DomainException('Choose a common question topic.');
        $words = $row['keywords'] ?? [];
        if (!is_array($words) || count($words) > 40) throw new DomainException('Use up to 40 trigger phrases per reply.');
        $clean = [];
        foreach ($words as $word) {
            if (!is_string($word) || mb_strlen($word) > 100) throw new DomainException('Trigger phrases must be text of up to 100 characters.');
            $word = waizGroupFaqNormalize($word);
            if ($word !== '') $clean[] = $word;
        }
        $clean = array_values(array_unique($clean));
        if ($mode !== 'topic' && !$clean) throw new DomainException($label . ' needs at least one trigger phrase.');
        // Reuse the group card validator for media confinement, HTTPS buttons and Telegram text limits.
        $card = waizGroupValidateCommands([array_merge($row, ['command'=>'auto_reply', 'description'=>$label])])[0];
        unset($card['command'], $card['description']);
        // replace: the bot deletes its previous copy of this answer in the chat before posting the new one.
        $out[] = ['id'=>$id, 'label'=>$label, 'match_mode'=>$mode, 'topic'=>$mode === 'topic' ? $topic : '', 'keywords'=>$mode === 'topic' ? [] : $clean,
            'replace'=>!empty($row['replace']) ? 1 : 0] + $card;
    }
    return $out;
}

/** Custom phrases take priority; broad topic detection runs only afterwards. No catch-all in a group. */
function waizGroupAutoMatch(string $text, array $rows): ?array
{
    require_once __DIR__ . '/bot-group-faq.php';
    if (mb_strlen($text, 'UTF-8') > 600 || preg_match('/^\s*\//u', $text)) return null;
    $needle = waizGroupFaqNormalize($text);
    if ($needle === '') return null;
    foreach ($rows as $row) {
        if (empty($row['enabled']) || ($row['match_mode'] ?? '') === 'topic') continue;
        foreach ($row['keywords'] ?? [] as $word) {
            $word = waizGroupFaqNormalize($word);
            if ($word === '') continue;
            $hit = match ($row['match_mode']) {
                'exact' => $needle === $word,
                'starts' => $needle === $word || str_starts_with($needle, $word . ' '),
                'contains' => preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '(?![\p{L}\p{N}])/u', $needle) === 1,
                default => false,
            };
            if ($hit) return $row;
        }
    }
    $topic = waizGroupFaqTopic($text);
    if ($topic === null) return null;
    foreach ($rows as $row) {
        if (!empty($row['enabled']) && ($row['match_mode'] ?? '') === 'topic' && ($row['topic'] ?? '') === $topic) return $row;
    }
    return null;
}
