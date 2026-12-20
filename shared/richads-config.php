<?php
declare(strict_types=1);

/** Read only RichAds' public publisher settings, never an auction or an ad. */
function waizRichAdsPublisherConfig(string $publisherId, string $appId): array
{
    if (!preg_match('/^\d{1,16}$/', $publisherId) || !preg_match('/^\d{1,16}$/', $appId)) {
        throw new InvalidArgumentException('Valid RichAds publisher and app IDs are required.');
    }
    $url = 'https://cdn.adx1.com/publisher-config/' . md5($publisherId) . '.json';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12, CURLOPT_ENCODING => '', CURLOPT_MAXFILESIZE => 2097152,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_USERAGENT => 'Mozilla/5.0 (WaizEarn config check)']);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($body === false || $code !== 200) throw new RuntimeException('RichAds publisher configuration could not be fetched. Try again shortly.');
    } else {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12]]));
        if ($body === false) throw new RuntimeException('RichAds publisher configuration could not be fetched.');
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data) || (string) ($data['publisher'] ?? '') !== $publisherId) {
        throw new RuntimeException('RichAds returned an unexpected publisher configuration.');
    }
    return waizRichAdsPublisherAppState($data, $publisherId, $appId);
}

function waizRichAdsPublisherAppState(array $data, string $publisherId, string $appId): array
{
    $app = $data['telegram']['app_id'][$appId] ?? null;
    if (!is_array($app)) throw new RuntimeException('App ' . $appId . ' is missing from this RichAds publisher configuration.');
    $embeddedId = (string) ($app['widgetTypes']['EMBEDDED_BANNER'] ?? '');
    $widget = $data['telegram']['widget'][$embeddedId] ?? [];
    $placements = $widget['config-banner'] ?? $widget['config-embedded-banner'] ?? [];
    $selectors = [];
    foreach (is_array($placements) ? $placements : [] as $placement) {
        if (is_array($placement) && is_string($placement['selector'] ?? null) && trim($placement['selector']) !== '') {
            $selectors[] = mb_substr($placement['selector'], 0, 200);
        }
        if (count($selectors) >= 12) break;
    }
    return [
        'source' => 'publisher_config', 'checked_at' => gmdate('c'),
        'publisherId' => $publisherId, 'appId' => $appId,
        'configured' => !empty($app['activeWidgetTypes']),
        'widgetTypes' => is_array($app['widgetTypes'] ?? null) ? $app['widgetTypes'] : [],
        'activeWidgetTypes' => is_array($app['activeWidgetTypes'] ?? null) ? $app['activeWidgetTypes'] : [],
        'embeddedSelectors' => $selectors,
        'embeddedAutoMode' => !empty($app['embeddedBannerAutoMode']),
        'videoOldStyle' => !empty($app['interstitialVideoOldStyleEnabled']),
        'bannerOldStyle' => !empty($app['interstitialBannerOldStyleEnabled']),
        'autoMode' => !empty($app['pushStyleAutoMode']) || !empty($app['interstitialMixedAutoMode']),
    ];
}

function waizStoreRichAdsPublisherState(PDO $db, string $app, array $state): void
{
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT richads_status FROM waiz_ad_network_settings WHERE app_slug=? FOR UPDATE');
        $q->execute([$app]);
        $status = json_decode((string) $q->fetchColumn(), true) ?: [];
        $status['publisherConfig'] = $state;
        $db->prepare('UPDATE waiz_ad_network_settings SET richads_status=? WHERE app_slug=?')
            ->execute([json_encode($status, JSON_UNESCAPED_SLASHES), $app]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
