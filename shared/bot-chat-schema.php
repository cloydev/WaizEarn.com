<?php
/** Destination fields shared by the dashboard and the standalone webhook. */
function waizBotChatPolicySchema(PDO $db): void
{
    static $done = [];
    $key = spl_object_id($db);
    if (isset($done[$key])) return;
    $columns = [
        'receipt_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'auto_delete_join' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'auto_delete_left' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'auto_delete_forwards' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'bot_only' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'welcome_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'welcome_replace' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'last_welcome_message_id' => 'BIGINT NOT NULL DEFAULT 0',
        'last_welcome_sent_at' => 'BIGINT NOT NULL DEFAULT 0',
        'last_welcome_join_id' => 'BIGINT NOT NULL DEFAULT 0',
        'welcome_text' => 'TEXT NULL',
        'welcome_delete_min' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
        'approve_requests' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'approve_dm' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'approve_dm_text' => 'TEXT NULL',
        'joined_count' => 'INT NOT NULL DEFAULT 0',
        'approved_count' => 'INT NOT NULL DEFAULT 0',
        'can_restrict_members' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'moderation_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'auto_delete_words' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'anti_flood' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'blocked_words' => 'TEXT NULL',
        'suspend_forward_spam' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'ban_forwarders' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'admin_only_links' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'auto_delete_buttons' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'link_allowed_users' => 'TEXT NULL',
        'link_allowed_domains' => 'TEXT NULL',
        'commands_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'faq_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'faq_profile_version' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
        'protected_connection' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'moderation_profile_version' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
        // Welcome & access with a title, one image or video and buttons (2026-11-05). Buttons are JSON; a NULL
        // approval keyboard means the original "Open the app" button.
        'welcome_title' => "VARCHAR(160) NOT NULL DEFAULT ''",
        'welcome_media_path' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'welcome_media_type' => "VARCHAR(12) NOT NULL DEFAULT 'none'",
        'welcome_buttons' => 'TEXT NULL',
        'welcome_button_columns' => 'TINYINT UNSIGNED NOT NULL DEFAULT 1',
        'last_welcome_kind' => "VARCHAR(8) NOT NULL DEFAULT 'text'",
        'approve_dm_title' => "VARCHAR(160) NOT NULL DEFAULT ''",
        'approve_dm_media_path' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'approve_dm_media_type' => "VARCHAR(12) NOT NULL DEFAULT 'none'",
        'approve_dm_buttons' => 'TEXT NULL',
        'approve_dm_button_columns' => 'TINYINT UNSIGNED NOT NULL DEFAULT 1',
        // Up to five images / videos per welcome and approval message, and the album messages of the last welcome
        // (so the next one can remove all of them) — 2026-11-14, shared/bot-cards.php.
        'welcome_media_json' => 'TEXT NULL',
        'approve_dm_media_json' => 'TEXT NULL',
        'last_welcome_extra' => "VARCHAR(400) NOT NULL DEFAULT ''",
        // Groups with topics (2026-11-26): General is for the admins' announcements — @waizearn_bot removes member posts
        // there (shared/bot-main-chat.php). On by default; Destinations › switches can turn it off per group.
        'general_admin_only' => 'TINYINT(1) NOT NULL DEFAULT 1',
    ];
    $existing = array_column($db->query('SHOW COLUMNS FROM waiz_bot_broadcast_chats')->fetchAll(PDO::FETCH_ASSOC), 'Field');
    foreach ($columns as $name => $type) {
        if (in_array($name, $existing, true)) continue;
        try { $db->exec("ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN `$name` $type"); }
        catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    // Preserve older installations where one switch handled both service notices.
    $db->exec('UPDATE waiz_bot_broadcast_chats SET auto_delete_join=1,auto_delete_left=1,auto_clean_members=0 WHERE auto_clean_members=1 AND auto_delete_join=0 AND auto_delete_left=0');
    $done[$key] = true;
}
