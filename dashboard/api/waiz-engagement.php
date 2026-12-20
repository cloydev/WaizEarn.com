<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require dirname(__DIR__) . '/services/WaizEngagementService.php';

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') dashJson(['success' => true] + WaizEngagementService::snapshot());
    $input = $_POST ?: dashInput();
    dashRequireCsrf($input);
    $action = (string) ($input['action'] ?? '');
    if ($action === 'notification_save') dashJson(WaizEngagementService::savePost($input, $_FILES['image'] ?? null));
    if ($action === 'notification_toggle') dashJson(WaizEngagementService::togglePost((int) ($input['id'] ?? 0), !empty($input['active'])));
    if ($action === 'notification_delete') dashJson(WaizEngagementService::deletePost((int) ($input['id'] ?? 0)));
    if ($action === 'hero_save') dashJson(WaizEngagementService::saveHero($input));
    throw new DomainException('Unknown Waiz engagement action.');
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Waiz engagement API: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The Waiz engagement action failed safely.'], 500);
}
