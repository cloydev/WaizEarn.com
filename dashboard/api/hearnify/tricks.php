<?php
declare(strict_types=1);

/**
 * Hearnify Tricks — the same feature Learnify has, on Hearnify's own table.
 *
 * Deliberately the SAME data model as waiz_tricks: title, short description, an
 * ordered stack of blocks, a card_mode that is either a post or a plain link,
 * and an updated stamp the client uses to red-dot new AND edited cards. Two
 * different shapes for one idea is how the two apps end up needing two
 * renderers; only the surface differs.
 *
 * Blocks and links are sanitised with the SHARED helpers from functions.php —
 * waizSanitizeTricksBlocks() and waizTricksHref() — so a block type Learnify
 * refuses is not quietly accepted here. Media is uploaded through the existing
 * announcement store, which is why this endpoint has no uploader of its own.
 */

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/_admin.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/** Hearnify's copy of the tricks table. Same columns, plus explicit ordering. */
function hfTricksEnsureSchema(PDO $db): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $exists = (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_tricks'")->fetchColumn();
        if ($exists === 1) return;
        $db->exec("CREATE TABLE IF NOT EXISTS hf_tricks (
            id INT(11) NOT NULL AUTO_INCREMENT,
            title VARCHAR(160) NOT NULL DEFAULT '',
            short_desc VARCHAR(300) NOT NULL DEFAULT '',
            blocks LONGTEXT DEFAULT NULL,
            card_mode VARCHAR(16) NOT NULL DEFAULT 'post',
            link_url VARCHAR(500) NOT NULL DEFAULT '',
            sort_order SMALLINT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_hftricks_active (active, sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { error_log('hf_tricks: ' . $e->getMessage()); }
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    $db = getHearnifyDB();
    hfTricksEnsureSchema($db);

    if ($op === 'list') {
        $rows = $db->query('SELECT id,title,short_desc,blocks,card_mode,link_url,sort_order,active,created_at,updated_at
                              FROM hf_tricks ORDER BY sort_order, id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id']        = (int) $r['id'];
            $r['active']    = (int) $r['active'];
            $r['sort_order']= (int) $r['sort_order'];
            $r['card_mode'] = ((string) $r['card_mode'] === 'link') ? 'link' : 'post';
            $decoded        = json_decode((string) ($r['blocks'] ?? '[]'), true);
            $r['blocks']    = function_exists('waizSanitizeTricksBlocks')
                ? waizSanitizeTricksBlocks(is_array($decoded) ? $decoded : [])
                : (is_array($decoded) ? $decoded : []);
            // The same stamp the app red-dots on: an edit is as new as a new card.
            $r['stamp']     = (string) (strtotime((string) ($r['updated_at'] ?: $r['created_at'])) ?: 0);
        }
        unset($r);
        $enabled = (int) (hfSettings()['tricks_enabled'] ?? 1);
        dashJson(['success' => true, 'tricks' => $rows, 'enabled' => $enabled]);
    }

    if ($op === 'save_switch') {
        hfAdminSetting($db, 'tricks_enabled', !empty($input['tricks_enabled']) ? '1' : '0', 'int');
        dashJson(['success' => true, 'message' => 'Tricks visibility saved.']);
    }

    if ($op === 'save') {
        $id    = (int) ($input['id'] ?? 0);
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') throw new DomainException('A trick needs a title.');
        $mode  = ((string) ($input['card_mode'] ?? 'post') === 'link') ? 'link' : 'post';
        $link  = function_exists('waizTricksHref') ? waizTricksHref((string) ($input['link_url'] ?? '')) : '';
        if ($mode === 'link' && $link === '') throw new DomainException('A link card needs a URL the app will accept.');

        $blocks = $input['blocks'] ?? [];
        if (is_string($blocks)) $blocks = json_decode($blocks, true);
        $blocks = function_exists('waizSanitizeTricksBlocks')
            ? waizSanitizeTricksBlocks(is_array($blocks) ? $blocks : [])
            : (is_array($blocks) ? $blocks : []);
        // A post with nothing in it opens an empty sheet in the app, which reads
        // as a broken card rather than an empty one.
        if ($mode === 'post' && !$blocks) throw new DomainException('A post needs at least one block.');

        $args = [
            mb_substr($title, 0, 160),
            mb_substr(trim((string) ($input['short_desc'] ?? '')), 0, 300),
            json_encode($mode === 'link' ? [] : $blocks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $mode, $link,
            max(0, min(999, (int) ($input['sort_order'] ?? 0))),
            !empty($input['active']) ? 1 : 0,
        ];
        if ($id > 0) {
            $args[] = $id;
            $db->prepare('UPDATE hf_tricks SET title=?,short_desc=?,blocks=?,card_mode=?,link_url=?,sort_order=?,active=?,updated_at=NOW() WHERE id=?')->execute($args);
        } else {
            $db->prepare('INSERT INTO hf_tricks(title,short_desc,blocks,card_mode,link_url,sort_order,active,created_at,updated_at) VALUES(?,?,?,?,?,?,?,NOW(),NOW())')->execute($args);
            $id = (int) $db->lastInsertId();
        }
        dashJson(['success' => true, 'id' => $id, 'message' => 'Trick saved.']);
    }

    if ($op === 'delete') {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) throw new DomainException('Choose a trick.');
        $db->prepare('DELETE FROM hf_tricks WHERE id = ?')->execute([$id]);
        dashJson(['success' => true, 'message' => 'Trick deleted.']);
    }

    /*
     * Ordering is written as a whole list rather than per-row, so two rows can
     * never end up claiming the same place after a half-finished drag.
     */
    if ($op === 'reorder') {
        $ids = array_values(array_filter(array_map('intval', (array) ($input['ids'] ?? []))));
        if (!$ids) throw new DomainException('Nothing to reorder.');
        $st = $db->prepare('UPDATE hf_tricks SET sort_order = ? WHERE id = ?');
        foreach ($ids as $i => $id) $st->execute([$i, $id]);
        dashJson(['success' => true, 'message' => 'Order saved.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify tricks admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That change could not be saved.'], 500);
}
