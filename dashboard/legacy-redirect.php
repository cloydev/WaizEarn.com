<?php
declare(strict_types=1);

/**
 * Where a retired legacy console URL lands in the modular dashboard.
 *
 * dashboard.php redirects authenticated admin page views here, and legacy.php
 * uses the same map after a successful admin PIN login and as a final backstop,
 * so the old console never renders a management screen again — it is only a
 * login form and the admin_action AJAX backend now.
 *
 * The path returned is ROOT-ABSOLUTE, derived from the running script, because
 * the same code answers from doors at different depths: /dashboard.php,
 * /admin52193847706314 (rewritten to dashboard.php), /dashboard/legacy.php, and
 * a local XAMPP copy under /waiz/. A relative Location would resolve against
 * whichever of those the browser asked for and land in the wrong place.
 */
function dashboardLegacyBasePath(): string
{
    // Strip the file name off SCRIPT_NAME with a regex rather than dirname():
    // on Windows dirname('/dashboard.php') answers with the OS separator, which
    // produced a Location beginning "\/" and broke the redirect locally.
    $dir = rtrim((string) preg_replace('~/[^/]*$~', '', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard.php')), '/');
    // legacy.php and index.php run one folder deeper than the site root.
    if (substr($dir, -10) === '/dashboard') $dir = substr($dir, 0, -10);
    return ($dir === '' || $dir === '.') ? '/' : $dir . '/';
}

function dashboardMaskedPath(): string
{
    // Win32 Apache rejects literal '*' before .htaccess runs. U+2217 survives a refresh.
    return dashboardLegacyBasePath() . (PHP_OS_FAMILY === 'Windows' ? rawurlencode('∗∗∗') : '***');
}

function dashboardLegacyMenuTarget(string $menu): string
{
    static $map = [
        'dashboard'          => 'overview',
        'users'              => 'users',
        'ads'                => 'waizearn-ads',
        'rewards'            => 'waizearn-rewards',
        'exam'               => 'waizearn-exam',
        'quizbank'           => 'waizearn-quizbank',
        'announcement'       => 'telegram-announcements',
        'notification_posts' => 'waizearn-notifications',
        'object_designer'    => 'waizearn-object-designer',
        'linktree'           => 'waizearn-linktree',
        'keyranking'         => 'waizearn-rankings',
        'tools'              => 'waizearn-tools',
        'task_requests'      => 'waizearn-task-requests',
        'redeem_requests'    => 'waizearn-redeem-requests',
        'support'            => 'waizearn-support',
    ];

    return dashboardLegacyBasePath() . 'dashboard/?page=' . rawurlencode($map[$menu] ?? 'overview');
}
