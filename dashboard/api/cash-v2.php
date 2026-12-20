<?php
declare(strict_types=1);
/**
 * Dashboard › Waiz Cash (Learnify) and Hearn Cash (Hearnify) — Cash v2 (owner, 2026-11-19).
 *
 * GET  ?app=learnify|hearnify&op=summary        → {success, data}
 * GET  ?app=hearnify&op=qr | op=proof&id=N       → the GCash QR / a payment screenshot (image)
 * POST {app, op, …, csrf_token}                  → settings save, Convert all (preview, start, step), boost orders, QR upload
 *
 * Reads: dashboard administrators and managers (auth.php). Every write: the main admin only + the dashboard CSRF token.
 * Money moves only through shared/learnify-wc-cash.php and hearnify/services/HearnRunService.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';

header('X-Content-Type-Options: nosniff');
$cxMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$cxIn = $cxMethod === 'POST' ? dashInput() + $_GET : $_GET;
$cxApp = (string) ($cxIn['app'] ?? '') === 'hearnify' ? 'hearnify' : 'learnify';
$cxOp = preg_replace('/[^a-z_]/', '', (string) ($cxIn['op'] ?? 'summary'));
try {
    if ($cxMethod === 'POST') {
        dashRequireCsrf($cxIn);
        if (!function_exists('isMainAdmin') || !isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the main admin can change Waiz Cash and Hearn Cash.'], 403);
    } elseif ($cxMethod !== 'GET') {
        dashJson(['success' => false, 'message' => 'Use GET or POST.'], 405);
    }
    $cxWho = (string) ($_SESSION['dashboard_user_id'] ?? $_SESSION['admin_id'] ?? '');
    $cxActor = 'admin:' . ($cxWho !== '' ? $cxWho : (getDashboardAuthRole() ?: 'dashboard'));
    $num = static fn(string $k, float $d = 0.0): float => is_numeric($cxIn[$k] ?? null) ? (float) $cxIn[$k] : $d;
    $flag = static fn(string $k): bool => in_array((string) ($cxIn[$k] ?? ''), ['1', 'true', 'on', 'yes'], true) || ($cxIn[$k] ?? null) === true;

    if ($cxApp === 'learnify') {
        if (!function_exists('lwcAdminSummary')) require_once dirname(__DIR__, 2) . '/shared/learnify-wc-cash.php';
        switch ($cxOp) {
            case 'summary':
                dashJson(['success' => true, 'data' => lwcAdminSummary()]);
            case 'save': {
                if ($cxMethod !== 'POST') break;
                $in = is_array($cxIn['settings'] ?? null) ? $cxIn['settings'] : [];
                $r = lwcSaveSettings($in);
                if (empty($r['ok'])) dashJson(['success' => false, 'message' => $r['msg'] ?? 'Could not save.'], 422);
                if (function_exists('logDashboardActivity')) { try { logDashboardActivity('wc2_settings', 'wc_cash', 1, 'Waiz Cash settings saved.', $r['settings']); } catch (Throwable $e) {} }
                dashJson(['success' => true, 'data' => lwcAdminSummary(), 'message' => 'Saved.']);
            }
            // Step 1 before Convert all (owner, 2026-11-20): cancel every player's progress and return what it holds.
            case 'refund_preview':
                dashJson(['success' => true, 'data' => lwcRefundPreview($flag('withdrawals'))]);
            case 'refund_step': {
                if ($cxMethod !== 'POST') break;
                if (strtoupper(trim((string) ($cxIn['confirm'] ?? ''))) !== 'REFUND') dashJson(['success' => false, 'message' => 'Type REFUND to confirm.'], 422);
                dashJson(['success' => true, 'data' => lwcRefundStep($flag('withdrawals'), $cxActor, 150)]);
            }
            case 'preview':
                dashJson(['success' => true, 'data' => lwcConvertPreview($num('rate_cash', 1000), (int) $num('rate_points', 10000), $flag('include_held'))]);
            case 'start': {
                if ($cxMethod !== 'POST') break;
                if (strtoupper(trim((string) ($cxIn['confirm'] ?? ''))) !== 'CONVERT') dashJson(['success' => false, 'message' => 'Type CONVERT to confirm.'], 422);
                $r = lwcConvertStart($num('rate_cash'), (int) $num('rate_points'), $flag('include_held'), $flag('start_new'), $cxActor);
                if (empty($r['ok'])) dashJson(['success' => false, 'message' => $r['msg'] ?? 'Could not start.'], 422);
                dashJson(['success' => true, 'data' => $r]);
            }
            case 'step': {
                if ($cxMethod !== 'POST') break;
                $r = lwcConvertStep((int) $num('batch'), 150);
                if (empty($r['ok'])) dashJson(['success' => false, 'message' => $r['msg'] ?? 'Could not continue.'], 422);
                dashJson(['success' => true, 'data' => $r]);
            }
        }
        dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
    }

    // ---- Hearnify ----
    dashLoadHearnifyRuntime();
    if (!hfHasDatabase()) dashJson(['success' => false, 'message' => 'Hearnify database is not connected.'], 503);
    $hfStore = HEARNIFY_ROOT . '/storage/';
    $sendImage = static function (string $rel) use ($hfStore): never {
        $file = $rel !== '' ? $hfStore . $rel : '';
        $real = $file !== '' ? realpath($file) : false;
        $root = realpath($hfStore . 'hc-boost');
        if (!$real || !$root || !str_starts_with($real, $root) || !is_file($real)) { http_response_code(404); exit; }
        header('Content-Type: ' . (mime_content_type($real) ?: 'image/png'));
        header('Cache-Control: private, max-age=120');
        readfile($real);
        exit;
    };
    switch ($cxOp) {
        case 'summary':
            dashJson(['success' => true, 'data' => HearnRunService::adminSummary()]);
        case 'qr':
            $sendImage(HearnRunService::settings()['gcash_qr']);
        case 'proof': {
            $q = getHearnifyDB()->prepare('SELECT proof FROM hf_hc_boost_orders WHERE id = ?');
            $q->execute([(int) $num('id')]);
            $sendImage((string) ($q->fetchColumn() ?: ''));
        }
        case 'save': {
            if ($cxMethod !== 'POST') break;
            $in = is_array($cxIn['settings'] ?? null) ? $cxIn['settings'] : [];
            unset($in['gcash_qr'], $in['started_at']);   // the QR has its own upload; the start time is the server's
            $s = HearnRunService::save($in);
            if (function_exists('logDashboardActivity')) { try { logDashboardActivity('hc2_settings', 'hc_v2', 1, 'Hearn Cash settings saved.', $s); } catch (Throwable $e) {} }
            dashJson(['success' => true, 'data' => HearnRunService::adminSummary(), 'message' => 'Saved.']);
        }
        case 'qr_upload': {
            if ($cxMethod !== 'POST') break;
            $f = $_FILES['qr'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) dashJson(['success' => false, 'message' => 'Choose the QR image to upload.'], 422);
            try { $path = HearnRunService::storeImage((string) $f['tmp_name'], 'qr'); }
            catch (DomainException $e) { dashJson(['success' => false, 'message' => $e->getMessage() === 'HC_IMAGE_TOO_BIG' ? 'That image is too large (4 MB max).' : 'Upload a PNG, JPG or WebP image.'], 422); }
            $old = HearnRunService::settings(true)['gcash_qr'];
            HearnRunService::save(['gcash_qr' => $path]);
            if ($old !== '' && $old !== $path && preg_match('#^hc-boost/qr-#', $old)) @unlink($hfStore . $old);
            dashJson(['success' => true, 'data' => HearnRunService::adminSummary(), 'message' => 'GCash QR uploaded.']);
        }
        case 'qr_remove': {
            if ($cxMethod !== 'POST') break;
            $old = HearnRunService::settings(true)['gcash_qr'];
            HearnRunService::save(['gcash_qr' => '']);
            if ($old !== '' && preg_match('#^hc-boost/qr-#', $old)) @unlink($hfStore . $old);
            dashJson(['success' => true, 'data' => HearnRunService::adminSummary(), 'message' => 'QR removed.']);
        }
        case 'order': {
            if ($cxMethod !== 'POST') break;
            $decision = (string) ($cxIn['decision'] ?? '');
            try { HearnRunService::decideOrder((int) $num('id'), $decision === 'approve' ? 'approve' : 'decline', (string) ($cxIn['note'] ?? ''), $cxActor); }
            catch (DomainException $e) { dashJson(['success' => false, 'message' => $e->getMessage()], 422); }
            dashJson(['success' => true, 'data' => HearnRunService::adminSummary(), 'message' => $decision === 'approve' ? 'Boost started.' : 'Order declined.']);
        }
        // Step 1 before Convert all (owner, 2026-11-20): cancel every listener's progress and return what it holds.
        case 'refund_preview':
            dashJson(['success' => true, 'data' => HearnRunService::refundPreview($flag('withdrawals'))]);
        case 'refund_step': {
            if ($cxMethod !== 'POST') break;
            if (strtoupper(trim((string) ($cxIn['confirm'] ?? ''))) !== 'REFUND') dashJson(['success' => false, 'message' => 'Type REFUND to confirm.'], 422);
            dashJson(['success' => true, 'data' => HearnRunService::refundStep($flag('withdrawals'), $cxActor, 150)]);
        }
        case 'preview':
            dashJson(['success' => true, 'data' => HearnRunService::convertPreview($num('rate_cash', 1), (int) $num('rate_points', 100))]);
        case 'start': {
            if ($cxMethod !== 'POST') break;
            if (strtoupper(trim((string) ($cxIn['confirm'] ?? ''))) !== 'CONVERT') dashJson(['success' => false, 'message' => 'Type CONVERT to confirm.'], 422);
            $r = HearnRunService::convertStart($num('rate_cash'), (int) $num('rate_points'), $flag('start_new'), $cxActor);
            if (empty($r['ok'])) dashJson(['success' => false, 'message' => $r['msg'] ?? 'Could not start.'], 422);
            dashJson(['success' => true, 'data' => $r]);
        }
        case 'step': {
            if ($cxMethod !== 'POST') break;
            $r = HearnRunService::convertStep((int) $num('batch'), 150);
            if (empty($r['ok'])) dashJson(['success' => false, 'message' => $r['msg'] ?? 'Could not continue.'], 422);
            dashJson(['success' => true, 'data' => $r]);
        }
    }
    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('Dashboard cash v2: ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    dashJson(['success' => false, 'message' => 'The server could not complete this action.'], 500);
}
