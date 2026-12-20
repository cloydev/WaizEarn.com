<?php
declare(strict_types=1);

/**
 * Geo → currency → converted figure.
 *
 * The peso is the ledger unit; displayed money uses the visitor's currency.
 * Detection is resolved once per session — a geo lookup on every
 * request would cost more than the feature is worth.
 */

require_once dirname(__DIR__, 2) . '/waiz-locale.php';

// FX feed catalogue. Display-country mappings come from the shared locale engine.
const WH_COUNTRY_CURRENCY = [
  'PH'=>'PHP','US'=>'USD','GB'=>'GBP','AU'=>'AUD','CA'=>'CAD','SG'=>'SGD',
  'MY'=>'MYR','ID'=>'IDR','TH'=>'THB','KH'=>'KHR','VN'=>'VND','IN'=>'INR','JP'=>'JPY',
  'KR'=>'KRW','CN'=>'CNY','HK'=>'HKD','TW'=>'TWD','AE'=>'AED','SA'=>'SAR',
  'QA'=>'QAR','KW'=>'KWD','BH'=>'BHD','OM'=>'OMR','NZ'=>'NZD','DE'=>'EUR',
  'FR'=>'EUR','ES'=>'EUR','IT'=>'EUR','NL'=>'EUR','PT'=>'EUR','IE'=>'EUR',
  'BR'=>'BRL','MX'=>'MXN','NG'=>'NGN','ZA'=>'ZAR','EG'=>'EGP','PK'=>'PKR',
  'BD'=>'BDT','LK'=>'LKR','NP'=>'NPR','TR'=>'TRY','RU'=>'RUB','UA'=>'UAH',
];

const WH_CURRENCY_SYMBOL = [
  'PHP'=>'₱','USD'=>'$','EUR'=>'€','GBP'=>'£','JPY'=>'¥','CNY'=>'¥',
  'KRW'=>'₩','INR'=>'₹','VND'=>'₫','THB'=>'฿','KHR'=>'៛','IDR'=>'Rp','MYR'=>'RM',
  'SGD'=>'S$','AUD'=>'A$','CAD'=>'C$','HKD'=>'HK$','TWD'=>'NT$','NZD'=>'NZ$',
  'AED'=>'د.إ','SAR'=>'﷼','BRL'=>'R$','MXN'=>'MX$','NGN'=>'₦','ZAR'=>'R',
  'EGP'=>'E£','PKR'=>'₨','BDT'=>'৳','LKR'=>'Rs','NPR'=>'रू','TRY'=>'₺',
  'RUB'=>'₽','UAH'=>'₴','QAR'=>'﷼','KWD'=>'د.ك','BHD'=>'.د.ب','OMR'=>'﷼',
];

/** Emergency fallback: units per 1 PHP. Used only when wh_fx_rates is empty. */
const WH_FX_FALLBACK = [
  'PHP'=>1,'USD'=>0.01712,'EUR'=>0.01585,'GBP'=>0.01353,'JPY'=>2.6410,
  'SGD'=>0.02298,'MYR'=>0.07680,'IDR'=>278.40,'THB'=>0.5730,'VND'=>435.20,
  'INR'=>1.4930,'AED'=>0.06288,'SAR'=>0.06420,'AUD'=>0.02605,'CAD'=>0.02348,
  'HKD'=>0.13360,'KRW'=>23.480,'CNY'=>0.12280,'TWD'=>0.5480,'NZD'=>0.02870,
];

/** Leftmost public address in the forwarding chain, never a private hop. */
function whClientIp(): string
{
    return waizGeoClientIp();
}

/**
 * Shared connection detector, then the dashboard's fallback country.
 */
function whDetectCountry(?string $languageCode = null): string
{
    static $cached = null;
    if ($cached !== null) return $cached;
    $cc = waizDetectCountryShared();
    return $cached = ($cc !== '' ? $cc : waizFallbackCountry());
}

function whCurrencyFor(string $country): string
{
    return (string) waizResolveLocale('', strtoupper($country))['currency'];
}

/** Units of $currency per 1 PHP. */
function whFxRate(string $currency): float
{
    $currency = strtoupper($currency);
    return waizCurrencyExists($currency) ? (float) waizCurrency($currency)['rate'] : 0.0;
}

/** How stale the FX table is, in hours. -1 when it has never been filled. */
function whFxAgeHours(): float
{
    try {
        $ts = whRow('SELECT MAX(updated_at) AS t FROM wh_fx_rates')['t'] ?? null;
        if (!$ts) return -1;
        return max(0, (time() - strtotime((string) $ts)) / 3600);
    } catch (Throwable $e) { return -1; }
}

/**
 * Own-currency headline, keeping the legacy `peso` display key for clients.
 * The numeric ledger is still PHP; balance labels retain fractional value.
 */
function whMoneyPair(float $peso, ?string $country = null): array
{
    $cc = $country ?: whDetectCountry();
    $cur = whSettingBool('show_local_currency', true) ? whCurrencyFor($cc) : 'PHP';
    $definition = waizCurrency($cur);
    $value = $peso * (float) $definition['rate'];
    $label = waizDisplayMoney($value, $cur);
    return ['peso'=>$label, 'local'=>null, 'currency'=>$cur, 'country'=>$cc, 'value'=>$value, 'base_php'=>$peso];
}

/**
 * One figure, headline-sized, in the visitor's OWN currency: "₱399,522" for a
 * Manila visitor, "$6,838" for a New York one. Promotional lines use this
 * (whTickerLines) so the figure speaks the reader's money, not a peso with a
 * dimmed approximation beside it. Uses the shared display precision. Falls back to
 * pesos when local display is switched off or no rate is known.
 */
function whMoneyLocal(float $peso, ?string $country = null): string
{
    $cur = whSettingBool('show_local_currency', true) ? whCurrencyFor($country ?: whDetectCountry()) : 'PHP';
    return waizMoneyDisplay($peso, 'PHP', $cur)['label'];
}

