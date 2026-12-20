<?php
declare(strict_types=1);
/**
 * Dashboard › Company › Mini App Hub › Hub bot (2026-12-19) — dashboard/services/HubBotService.php does the work.
 *
 *   GET  ?do=status                          → {success, hub}
 *   POST ?do=save    {token, csrf_token}     → token checked with getMe and saved; the hub does not move yet
 *   POST ?do=connect {csrf_token}            → the bot's webhook and command menu
 *   POST ?do=move    {live, csrf_token}      → live 1: every hub link names the new bot · live 0: back to @waizearn_bot
 *   POST ?do=forget  {csrf_token}            → removes the saved token (only while the hub has not moved)
 *
 * The main admin only. The token never comes back in a reply.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__) . '/services/HubBotService.php';

header('Cache-Control: no-store');
if (!function_exists('isMainAdmin') || !isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the main admin can move the hub.'], 403);

$do = (string) ($_GET['do'] ?? 'status');
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$in = $post ? dashInput() : [];
if ($post) dashRequireCsrf($in);
try {
    $hub = match (true) {
        $do === 'status' => HubBotService::status(),
        $post && $do === 'save' => HubBotService::save((string) ($in['token'] ?? '')),
        $post && $do === 'connect' => HubBotService::connect(),
        $post && $do === 'move' => HubBotService::move(!empty($in['live'])),
        $post && $do === 'forget' => HubBotService::forget(),
        default => throw new DomainException('Unknown action.'),
    };
    dashJson(['success' => true, 'hub' => $hub]);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hub bot (' . $do . '): ' . get_class($e) . ' ' . $e->getMessage());
    dashJson(['success' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Try again.'], 500);
}
