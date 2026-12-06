<?php
declare(strict_types=1);

// Production fallback for hosts where cron is delayed or briefly unavailable.
// At most one normal site request per minute triggers the isolated worker URL.
// The real minute cron remains the primary exact-time scheduler.
function waizRegisterTelegramSchedulerPulse(): void {
    static $registered = false;
    if ($registered || PHP_SAPI === 'cli') return;
    $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if (!in_array($host, ['waizearn.com', 'www.waizearn.com'], true)) return;
    $registered = true;
    register_shutdown_function(static function (): void {
        $lockPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'waiz-tg-scheduler-pulse.lock';
        $handle = @fopen($lockPath, 'c+');
        if (!$handle || !@flock($handle, LOCK_EX | LOCK_NB)) { if (is_resource($handle)) @fclose($handle); return; }
        $last = (int)trim((string)stream_get_contents($handle));
        if ($last > 0 && time() - $last < 50) { @flock($handle, LOCK_UN); @fclose($handle); return; }
        /* Hand the visitor (or Telegram) their response BEFORE the pulse runs
           (2026-10-08). The host runs LiteSpeed, which offers
           litespeed_finish_request() — fastcgi_finish_request() exists only
           under PHP-FPM — so this request used to hang up to 25 s once a
           minute: a bot reply or a page view, and Telegram saw webhook
           504s. Without a way to release the request, skip the pulse: the
           minute cron is the real scheduler. */
        if (function_exists('litespeed_finish_request')) @litespeed_finish_request();
        elseif (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        else { @flock($handle, LOCK_UN); @fclose($handle); return; }
        @rewind($handle); @ftruncate($handle, 0); @fwrite($handle, (string)time()); @fflush($handle);
        @require_once __DIR__ . '/learnify/protected/config.local.php';
        if (defined('WAIZ_TG_WEBHOOK_SECRET') && WAIZ_TG_WEBHOOK_SECRET !== '' && function_exists('curl_init')) {
            $url = 'https://waizearn.com/telegram_schedule.php?key=' . rawurlencode((string)WAIZ_TG_WEBHOOK_SECRET);
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_HTTPHEADER=>['X-Waiz-Scheduler-Pulse: 1']]);
            @curl_exec($ch); @curl_close($ch);
        }
        @flock($handle, LOCK_UN); @fclose($handle);
    });
}

waizRegisterTelegramSchedulerPulse();
