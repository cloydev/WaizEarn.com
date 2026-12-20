<?php
declare(strict_types=1);
require_once __DIR__ . '/app-paths.php';
/** Shared component, also usable when the site is installed in a subfolder. */
function waizRenderActivityNoticeAssets(bool $defer = false): void
{
    $base = waizSiteUrlBase();
    foreach (['css', 'js'] as $ext) {
        $url = htmlspecialchars($base . '/shared/waiz-notice.' . $ext . '?v=' . (int) filemtime(__DIR__ . '/waiz-notice.' . $ext), ENT_QUOTES, 'UTF-8');
        echo $ext === 'css' ? '<link rel="stylesheet" href="' . $url . '">' : '<script' . ($defer ? ' defer' : '') . ' src="' . $url . '"></script>';
    }
}
