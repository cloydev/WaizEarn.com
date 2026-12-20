<?php
declare(strict_types=1);
/** Common navigation for private subscriber updates across every Waiz app. */
if (!function_exists('waizBotUpdateLinks')) {
    function waizBotUpdateLinks(string $bot, string $username = '', string $openUrl = ''): array
    {
        $defaults = ['learnify' => 'learnifyapp_bot', 'hearnify' => 'hearnify_bot',
            'paldearn' => 'paldearn_bot', 'tracearn' => 'tracearn_bot',
            'promoters' => 'waizearnpromoters_bot', 'company' => 'waizearn_bot'];
        // The hub's bot follows its move to @ChooseWaizEarn_Bot (2026-12-19, shared/hub-bot.php): @waizearn_bot's own
        // "Open Mini App Hub" and every "Other Earning App" open the hub where it is now.
        require_once __DIR__ . '/hub-bot.php';
        if ($bot === 'company') $username = waizHubUsername();
        if ($username === '' && function_exists('waizBotUsername')) $username = waizBotUsername($bot);
        $username = preg_replace('/[^A-Za-z0-9_]/', '', ltrim($username ?: ($defaults[$bot] ?? ''), '@'));
        if ($openUrl === '' && $username !== '') $openUrl = 'https://t.me/' . $username . '?startapp';
        $hub = preg_replace('/[^A-Za-z0-9_]/', '', waizHubUsername());
        $links = [];
        $labels = ['learnify'=>'Learnify','hearnify'=>'Hearnify','paldearn'=>'PaldEarn',
            'tracearn'=>'Tracearn','promoters'=>'Promoters','company'=>'Mini App Hub'];
        if ($openUrl !== '') $links[] = ['text' => 'Open ' . ($labels[$bot] ?? 'App'), 'url' => $openUrl];
        $links[] = ['text' => 'Other Earning App', 'url' => 'https://t.me/' . $hub . '?startapp'];
        return $links;
    }

    /** Preserve custom buttons and row layout; put navigation on its own last row. */
    function waizBotUpdateKeyboard(string $bot, array $keyboard = [], string $username = '', string $openUrl = ''): array
    {
        $links = waizBotUpdateLinks($bot, $username, $openUrl);
        $labels = array_merge(array_column($links, 'text'), ['Open App']);
        $urls = array_column($links, 'url');
        $rows = [];
        foreach ($keyboard as $row) {
            $keep = [];
            foreach ($row as $button) {
                if (!is_array($button) || in_array(trim((string) ($button['text'] ?? '')), $labels, true)
                    || in_array((string) ($button['url'] ?? ''), $urls, true)) continue;
                $keep[] = $button;
            }
            if ($keep) $rows[] = $keep;
        }
        $rows[] = $links;
        return $rows;
    }
}
