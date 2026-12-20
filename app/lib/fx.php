<?php
declare(strict_types=1);

/**
 * FX refresh.
 *
 * The upstream returns units of each currency per 1 PHP, which is exactly the
 * direction wh_fx_rates stores. A failed call is reported and the existing rows
 * are left untouched: stale rates beat no rates, because an empty table sends
 * every visitor to the hard-coded fallback.
 */
function whRefreshFxRates(): array
{
    whEnsureSchema();

    $json = null;
    if (function_exists('curl_init')) {
        $ch = curl_init(WH_FX_ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_USERAGENT      => 'WaizPrism/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $json = curl_exec($ch);
        if ($json === false) $json = null;
        curl_close($ch);
    }
    if ($json === null) {
        $ctx = stream_context_create(['http' => ['timeout' => 12, 'user_agent' => 'WaizPrism/1.0']]);
        $json = @file_get_contents(WH_FX_ENDPOINT, false, $ctx) ?: null;
    }

    $rates = null;
    if ($json !== null) {
        $decoded = json_decode((string) $json, true);
        if (is_array($decoded) && !empty($decoded['rates']) && is_array($decoded['rates'])) {
            $rates = $decoded['rates'];
        }
    }

    if (!$rates) {
        return [
            'ok'      => false,
            'updated' => 0,
            'age_hours' => round(whFxAgeHours(), 1),
            'message' => 'The rate service could not be reached. The previous rates are still in use.',
        ];
    }

    $wanted = array_values(array_unique(array_values(WH_COUNTRY_CURRENCY)));
    $stmt = whDb()->prepare('INSERT INTO wh_fx_rates(currency, rate, symbol) VALUES(?,?,?)
                             ON DUPLICATE KEY UPDATE rate = VALUES(rate), symbol = VALUES(symbol)');
    $updated = 0;
    foreach ($wanted as $currency) {
        $rate = $currency === 'PHP' ? 1.0 : (float) ($rates[$currency] ?? 0);
        if ($rate <= 0) continue;
        try {
            $stmt->execute([$currency, $rate, WH_CURRENCY_SYMBOL[$currency] ?? $currency]);
            $updated++;
        } catch (Throwable $e) {
            error_log('Hub fx upsert (' . $currency . '): ' . $e->getMessage());
        }
    }

    if ($updated > 0) whAudit('fx_refresh', null, $updated . ' rate(s) updated.');

    return [
        'ok'        => $updated > 0,
        'updated'   => $updated,
        'age_hours' => 0.0,
        'message'   => $updated > 0
            ? $updated . ' currencies refreshed.'
            : 'The response held no usable rates. The previous rates are still in use.',
    ];
}
