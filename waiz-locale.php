<?php
declare(strict_types=1);
/**
 * Waiz locale engine — one money and language source of truth for every app
 * (Learnify, Hearnify, PaldEarn) and for the dashboard.
 *
 * ────────────────────────────────────────────────────────────────────────────
 * HOW MONEY WORKS HERE
 *
 * The whole economy is denominated in PHP: 1,000 points = ₱1. Nothing about
 * that changes per country. A player in Cambodia earning 600,000 points has
 * earned ₱600 of value — we only *display* and *pay out* that value in their
 * own currency.
 *
 * Each currency carries a `rate` = how many of its units equal ₱1. Rates are
 * deliberately set BELOW the market rate (roughly a 15% haircut) and are
 * admin-editable. That haircut is the safety margin the operator asked for:
 * a rate that drifts against us costs money, a conservative rate never does.
 *
 * ROUNDING IS DIRECTIONAL — this is the part that protects the business:
 *
 *   • A REQUIREMENT (minimum withdrawal, a goal, a price) rounds UP to the
 *     currency's step. The player must always reach at least the peso value.
 *   • A PAYOUT (what we actually hand over) rounds DOWN to the step. We never
 *     pay out more than the peso value we owe.
 *
 * Both directions produce whole, clean numbers — never ₱60.55 style noise —
 * because every currency declares a `step` (KHR rounds to 100, VND to 1,000,
 * EUR to 1, and so on).
 *
 * ────────────────────────────────────────────────────────────────────────────
 * HOW LANGUAGE AND CURRENCY RELATE
 *
 * Language controls translation. Currency follows the country detected from
 * the connection, independently of language. Dashboard defaults can explicitly
 * override either value. Unknown countries use the configured fallback country;
 * countries without a supported local currency use USD.
 */

// ─────────────────────────────────────────────────────────────────────────────
//  Currencies
// ─────────────────────────────────────────────────────────────────────────────

/**
 * rate     units of this currency per ₱1 (conservative; admin-editable)
 * step     display/settlement rounding step, so amounts stay whole and clean
 * dec      decimals to show (0 for everything we round to whole units)
 * pos      'before' or 'after' the number
 * space    whether to put a space between symbol and number
 */
/** Read Dashboard currency settings from every app's bootstrap. */
function waizLocaleSetting(string $key): ?array
{
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        if (function_exists('getRewardSetting')) return $cache[$key] = getRewardSetting($key);
        $db = waizLocaleSettingsPdo();
        if (!$db instanceof PDO) return $cache[$key] = null;
        $q = $db->prepare('SELECT setting_value FROM waiz_reward_settings WHERE setting_key = ? LIMIT 1');
        $q->execute([$key]);
        $value = json_decode((string) $q->fetchColumn(), true);
        return $cache[$key] = is_array($value) ? $value : null;
    } catch (Throwable $e) {
        return $cache[$key] = null;
    }
}

/**
 * The database that holds Dashboard › Company › Currency Values
 * (waiz_reward_settings, wh_fx_rates): the site's main database.
 *
 * Promoters runs on its own bootstrap. On live its tables sit in that same
 * database, but locally (and anywhere it is pointed at its own database) only
 * the main connection carries the operator's rates — reading Promoters' own
 * database showed default rates there while every other app showed the saved
 * ones. The Promoters test harness (WPR_TEST_BOT_TOKEN) keeps its isolated
 * database so a test can never read real settings.
 */
function waizLocaleSettingsPdo(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    try {
        if (defined('WPR_BOOTSTRAPPED')) {
            $own = \Waiz\Promoters\Lib\Db::pdo();
            if (defined('WPR_TEST_BOT_TOKEN')) return $pdo = $own;
            // Live: Promoters' tables share the main database — reuse that connection.
            if ($own->query("SHOW TABLES LIKE 'waiz_reward_settings'")->fetchColumn()) return $pdo = $own;
        }
        if (function_exists('getDB')) return $pdo = getDB();
    } catch (Throwable $e) {
        error_log('waizLocaleSettingsPdo: ' . $e->getMessage());
    }
    require_once __DIR__ . '/shared/app-dbs.php';
    return $pdo = waizMainPdo();
}

function waizCurrencyTable(): array
{
    static $table = null;
    if ($table !== null) return $table;

    $table = [
        // Anchored on the operator's own figures: PHP600 = USD10 = KHR36,000,
        // so $1 = P60 and P1 = 60 riel.
        'PHP' => ['flag' => '🇵🇭', 'symbol' => '₱',  'name' => 'Philippine Peso',   'rate' => 1,       'step' => 1,    'dec' => 0, 'pos' => 'before', 'space' => false],
        'KHR' => ['flag' => '🇰🇭', 'symbol' => '៛',  'name' => 'Cambodian Riel',    'rate' => 60,      'step' => 100,  'dec' => 0, 'pos' => 'before', 'space' => false],
        'THB' => ['flag' => '🇹🇭', 'symbol' => '฿',  'name' => 'Thai Baht',         'rate' => 0.52,    'step' => 5,    'dec' => 0, 'pos' => 'before', 'space' => false],
        'VND' => ['flag' => '🇻🇳', 'symbol' => '₫',  'name' => 'Vietnamese Dong',   'rate' => 370,     'step' => 1000, 'dec' => 0, 'pos' => 'after',  'space' => true],
        'IDR' => ['flag' => '🇮🇩', 'symbol' => 'Rp',      'name' => 'Indonesian Rupiah', 'rate' => 240,     'step' => 1000, 'dec' => 0, 'pos' => 'before', 'space' => false],
        'JPY' => ['flag' => '🇯🇵', 'symbol' => '¥',  'name' => 'Japanese Yen',      'rate' => 2.2,     'step' => 10,   'dec' => 0, 'pos' => 'before', 'space' => false],
        'INR' => ['flag' => '🇮🇳', 'symbol' => '₹',  'name' => 'Indian Rupee',      'rate' => 1.24,    'step' => 10,   'dec' => 0, 'pos' => 'before', 'space' => false],
        'EUR' => ['flag' => '🇪🇺', 'symbol' => '€',  'name' => 'Euro',              'rate' => 0.0135,  'step' => 1,    'dec' => 0, 'pos' => 'before', 'space' => false],
        'TRY' => ['flag' => '🇹🇷', 'symbol' => '₺',  'name' => 'Turkish Lira',      'rate' => 0.50,    'step' => 5,    'dec' => 0, 'pos' => 'before', 'space' => false],
        'CAD' => ['flag' => '🇨🇦', 'symbol' => 'C$',      'name' => 'Canadian Dollar',    'rate' => 0.0228,  'step' => 1,    'dec' => 0, 'pos' => 'before', 'space' => false],
        'GBP' => ['flag' => '🇬🇧', 'symbol' => '£',       'name' => 'British Pound',      'rate' => 0.01353, 'step' => 0.01, 'dec' => 2, 'pos' => 'before', 'space' => false],
        'AUD' => ['flag' => '🇦🇺', 'symbol' => 'A$',      'name' => 'Australian Dollar',  'rate' => 0.02605, 'step' => 0.01, 'dec' => 2, 'pos' => 'before', 'space' => false],
        'SGD' => ['flag' => '🇸🇬', 'symbol' => 'S$',      'name' => 'Singapore Dollar',   'rate' => 0.02298, 'step' => 0.01, 'dec' => 2, 'pos' => 'before', 'space' => false],
        'MYR' => ['flag' => '🇲🇾', 'symbol' => 'RM',      'name' => 'Malaysian Ringgit',  'rate' => 0.07680, 'step' => 0.1,  'dec' => 1, 'pos' => 'before', 'space' => true],
        'KRW' => ['flag' => '🇰🇷', 'symbol' => '₩',       'name' => 'South Korean Won',   'rate' => 23.48,   'step' => 10,   'dec' => 0, 'pos' => 'before', 'space' => false],
        'CNY' => ['flag' => '🇨🇳', 'symbol' => '¥',       'name' => 'Chinese Yuan',       'rate' => 0.1228,  'step' => 0.1,  'dec' => 1, 'pos' => 'before', 'space' => false],
        'HKD' => ['flag' => '🇭🇰', 'symbol' => 'HK$',     'name' => 'Hong Kong Dollar',   'rate' => 0.1336,  'step' => 0.1,  'dec' => 1, 'pos' => 'before', 'space' => false],
        'AED' => ['flag' => '🇦🇪', 'symbol' => 'د.إ',     'name' => 'UAE Dirham',          'rate' => 0.06117, 'step' => 0.1,  'dec' => 1, 'pos' => 'after',  'space' => true],
        'SAR' => ['flag' => '🇸🇦', 'symbol' => 'ر.س',     'name' => 'Saudi Riyal',        'rate' => 0.0625,  'step' => 0.1,  'dec' => 1, 'pos' => 'after',  'space' => true],
        // Everywhere else falls back to USD. P60 = $1 exactly.
        'USD' => ['flag' => '🇺🇸', 'symbol' => '$',       'name' => 'US Dollar',         'rate' => 1 / 60,  'step' => 1,    'dec' => 0, 'pos' => 'before', 'space' => false],
    ];

    // Admin overrides (rate/step only — symbols and names stay canonical).
    $allOverrides = waizLocaleOverrides();
    /*
     * Precedence: an explicit admin rate BEATS the automatic feed.
     *
     * The feed used to be applied on top, so a rate saved in
     * Dashboard > Company > Currency Values was silently replaced on the
     * next request for any of the ~36 currencies wh_fx_rates carries. The
     * Save button appeared to work and changed nothing. An operator who
     * deliberately sets a rate means it; the feed now only fills the
     * currencies they have not spoken for.
     */
    /*
     * The automatic FX feed is OFF unless the operator turns it on.
     *
     * These are payout rates, not a trading screen. A feed that re-rates
     * every currency overnight moves what players are promised without
     * anyone deciding to, and it silently overwrote the rates saved in
     * Dashboard > Company > Currency Values. The dashboard is the source
     * of truth; the feed is an opt-in convenience.
     */
    if (waizFxFeedEnabled()) {
        foreach (waizStoredFxRates() as $code => $rate) {
            $code = strtoupper((string) $code);
            if (isset($allOverrides[$code]['rate'])) continue;   // an explicit rate always wins
            $allOverrides[$code]['rate'] = $rate;
        }
    }
    // USD is a platform rate, not a market quote: ₱60 is always exactly $1.
    $allOverrides['USD']['rate'] = 1 / 60;
    foreach ($allOverrides as $code => $over) {
        $code = strtoupper((string) $code);
        if (!isset($table[$code]) || !is_array($over)) continue;
        if (isset($over['rate']) && is_numeric($over['rate']) && (float) $over['rate'] > 0) {
            $table[$code]['rate'] = (float) $over['rate'];
        }
        if (isset($over['step']) && is_numeric($over['step']) && (float) $over['step'] > 0) {
            $table[$code]['step'] = (float) $over['step'];
        }
    }
    $table['PHP']['rate'] = 1;
    $table['PHP']['step'] = 1;
    foreach ($table as &$currency) {
        $stepText = rtrim(rtrim(sprintf('%.6F', (float) $currency['step']), '0'), '.');
        $precision = str_contains($stepText, '.') ? strlen(substr(strrchr($stepText, '.'), 1)) : 0;
        $currency['dec'] = max((int) $currency['dec'], $precision);
    }
    unset($currency);
    return $table;
}

/** Current admin-refreshed FX values, when the hub rate table is available. */
function waizStoredFxRates(): array
{
    static $rates = null;
    if ($rates !== null) return $rates;
    $rates = [];
    try {
        $db = waizLocaleSettingsPdo();
        if (!$db instanceof PDO || !$db->query("SHOW TABLES LIKE 'wh_fx_rates'")->fetchColumn()) return $rates;
        foreach ($db->query('SELECT currency, rate FROM wh_fx_rates WHERE rate > 0') as $row) {
            $rates[strtoupper((string) $row['currency'])] = (float) $row['rate'];
        }
    } catch (Throwable $e) { error_log('waizStoredFxRates: ' . $e->getMessage()); }
    return $rates;
}

/**
 * Operator defaults, saved from the dashboard.
 *
 *   language  force every player into this language ('' = follow the country)
 *   currency  force every player onto this currency ('' = follow the country)
 *   lock      true  → the forced values win even over a player's own choice
 *             false → they are only the STARTING point; once a player picks a
 *                     language for themselves, their choice wins
 *
 * This is what lets the operator say "show Japan dollars and English" without
 * touching a rate or redeploying.
 */
function waizLocaleDefaults(): array
{
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $cfg = ['language' => '', 'currency' => '', 'lock' => false, 'country' => 'PH', 'fx_feed' => false];
    try {
        {
            $raw = waizLocaleSetting('locale_default');
            if (is_array($raw)) {
                $lang = (string) ($raw['language'] ?? '');
                $cur  = strtoupper((string) ($raw['currency'] ?? ''));
                $cfg['language'] = isset(waizLanguageTable()[$lang]) ? $lang : '';
                $cfg['lock']     = !empty($raw['lock']);
                $country = strtoupper(trim((string) ($raw['country'] ?? 'PH')));
                $cfg['country'] = preg_match('/^[A-Z]{2}$/', $country) ? $country : 'PH';
                $cfg['fx_feed'] = !empty($raw['fx_feed']);
                $cfg['currency'] = $cur !== '' && isset(waizCurrencyTable()[$cur]) ? $cur : '';
            }
        }
    } catch (Throwable $e) {
        error_log('waizLocaleDefaults: ' . $e->getMessage());
    }
    return $cfg;
}

/**
 * Country used when detection yields nothing.
 *
 * Settable from the dashboard (locale_default.country). Defaults to PH
 * because the peso is the base unit of the economy: falling back to the
 * currency everything is already denominated in involves no conversion and
 * cannot misstate a reward.
 */
function waizFallbackCountry(): string
{
    $d = waizLocaleDefaults();
    $cc = strtoupper(trim((string) ($d['country'] ?? '')));
    return preg_match('/^[A-Z]{2}$/', $cc) ? $cc : 'PH';
}

/** Whether the automatic FX feed may set rates. Off unless switched on. */
function waizFxFeedEnabled(): bool
{
    $d = waizLocaleDefaults();
    return !empty($d['fx_feed']);
}

/** Admin-saved rate overrides, read once per request and never fatal. */
function waizLocaleOverrides(): array
{
    static $over = null;
    if ($over !== null) return $over;
    $over = [];
    try {
        {
            $raw = waizLocaleSetting('currency_rates');
            if (is_array($raw)) $over = $raw;
        }
    } catch (Throwable $e) {
        error_log('waizLocaleOverrides: ' . $e->getMessage());
    }
    return $over;
}

/**
 * The two-letter code that names a currency's CSS flag class (wz-flag-xx).
 *
 * Emoji flags are regional-indicator pairs with no glyph on Windows, so Chrome
 * and Edge print the bare letters "PH" instead of a flag. The apps and the
 * dashboard therefore draw flags in CSS and only need this code.
 */
function waizCurrencyFlagCode(string $currency): string
{
    $map = ['PHP'=>'ph','KHR'=>'kh','THB'=>'th','VND'=>'vn','IDR'=>'id',
            'JPY'=>'jp','INR'=>'in','EUR'=>'eu','TRY'=>'tr','USD'=>'us','CAD'=>'ca','GBP'=>'gb',
            'AUD'=>'au','SGD'=>'sg','MYR'=>'my','KRW'=>'kr','CNY'=>'cn','HKD'=>'hk',
            'AED'=>'ae','SAR'=>'sa'];
    return $map[strtoupper(trim($currency))] ?? 'unknown';
}

function waizCurrency(string $code): array
{
    $table = waizCurrencyTable();
    $code = strtoupper(trim($code));
    return $table[$code] ?? $table['USD'];
}

function waizCurrencyExists(string $code): bool
{
    return isset(waizCurrencyTable()[strtoupper(trim($code))]);
}

// ─────────────────────────────────────────────────────────────────────────────
//  Countries → currency
// ─────────────────────────────────────────────────────────────────────────────

function waizCountryCurrencyMap(): array
{
    return [
        'PH' => 'PHP', 'KH' => 'KHR', 'TH' => 'THB', 'VN' => 'VND', 'ID' => 'IDR',
        'IN' => 'INR', 'GB' => 'GBP', 'AU' => 'AUD', 'NZ' => 'USD', 'SG' => 'SGD',
        'MY' => 'MYR', 'KR' => 'KRW', 'CN' => 'CNY', 'HK' => 'HKD',
        'AE' => 'AED', 'SA' => 'SAR',
        // Canada reads US dollars like the United States (owner, 2026-11-26: "US, CANADA … the money sign is $").
        'JP' => 'JPY', 'TR' => 'TRY', 'CA' => 'USD', 'US' => 'USD',
        // Eurozone - Germany is the named market, its neighbours share the euro.
        'DE' => 'EUR', 'AT' => 'EUR', 'FR' => 'EUR', 'IT' => 'EUR', 'ES' => 'EUR',
        'NL' => 'EUR', 'BE' => 'EUR', 'PT' => 'EUR', 'IE' => 'EUR', 'FI' => 'EUR',
        'GR' => 'EUR', 'SK' => 'EUR', 'SI' => 'EUR', 'LU' => 'EUR', 'HR' => 'EUR',
    ];
}

function waizCurrencyForCountry(string $cc): string
{
    $cc = strtoupper(trim($cc));
    if ($cc === '') return 'USD';
    return waizCountryCurrencyMap()[$cc] ?? 'USD';
}

// ─────────────────────────────────────────────────────────────────────────────
//  Languages
// ─────────────────────────────────────────────────────────────────────────────

/**
 * `country` is the single country a language implies. null means the language
 * spans many countries, so the player's detected country decides the currency.
 * `rtl` flags right-to-left scripts so the apps can flip direction.
 */
function waizLanguageTable(): array
{
    return [
        'english'    => ['label' => 'English',    'native' => 'English',          'country' => null, 'code' => 'en', 'rtl' => false],
        'tagalog'    => ['label' => 'Filipino',   'native' => 'Tagalog',          'country' => 'PH', 'code' => 'tl', 'rtl' => false],
        'khmer'      => ['label' => 'Khmer',      'native' => 'ភាសាខ្មែរ', 'country' => 'KH', 'code' => 'km', 'rtl' => false],
        'thai'       => ['label' => 'Thai',       'native' => 'ไทย',  'country' => 'TH', 'code' => 'th', 'rtl' => false],
        'vietnamese' => ['label' => 'Vietnamese', 'native' => 'Tiếng Việt', 'country' => 'VN', 'code' => 'vi', 'rtl' => false],
        'indonesian' => ['label' => 'Indonesian', 'native' => 'Bahasa Indonesia', 'country' => 'ID', 'code' => 'id', 'rtl' => false],
        'japanese'   => ['label' => 'Japanese',   'native' => '日本語', 'country' => 'JP', 'code' => 'ja', 'rtl' => false],
        'hindi'      => ['label' => 'Hindi',      'native' => 'हिन्दी', 'country' => 'IN', 'code' => 'hi', 'rtl' => false],
        'german'     => ['label' => 'German',     'native' => 'Deutsch',          'country' => 'DE', 'code' => 'de', 'rtl' => false],
        'turkish'    => ['label' => 'Turkish',    'native' => 'Türkçe',  'country' => 'TR', 'code' => 'tr', 'rtl' => false],
    ];
}

/** The language a country should open in before the player picks one. */
function waizLanguageForCountry(string $cc): string
{
    // Every player opens in English, everywhere. Money still follows the
    // country they connect from — a Cambodian starts on English text with
    // riel, a Canadian on English text with dollars. Changing the language
    // never changes that country-based money view.
    //
    // The country is deliberately NOT used to pick a starting language: the
    // interface is written in English, so opening someone in a language the
    // app cannot actually render would show them English text under a foreign
    // label. $cc is kept in the signature because callers pass it and the
    // currency side of the engine still depends on it.
    unset($cc);
    return 'english';
}

function waizNormalizeLanguage(string $lang): string
{
    $lang = strtolower(trim($lang));
    $table = waizLanguageTable();
    if (isset($table[$lang])) return $lang;
    // ISO codes and common aliases
    $alias = ['en' => 'english', 'fil' => 'tagalog', 'filipino' => 'tagalog', 'tl' => 'tagalog',
        'km' => 'khmer', 'cambodian' => 'khmer', 'th' => 'thai', 'vi' => 'vietnamese',
        'id' => 'indonesian', 'ms' => 'indonesian', 'malay' => 'indonesian',
        'ja' => 'japanese', 'jp' => 'japanese', 'hi' => 'hindi', 'de' => 'german',
        'tr' => 'turkish'];
    return $alias[$lang] ?? 'english';
}

/**
 * True when the request named a language this build actually knows about.
 * waizNormalizeLanguage() coerces anything unknown to English, which is the
 * right default for a stored value but hides a bad request: asking for
 * "spanish" came back success/english, so the picker looked broken.
 */
function waizIsKnownLanguage(string $lang): bool
{
    $lang = strtolower(trim($lang));
    if ($lang === '') return false;
    if (isset(waizLanguageTable()[$lang])) return true;
    return waizNormalizeLanguage($lang) !== 'english' || in_array($lang, ['en', 'english'], true);
}

/**
 * Which languages actually translate the interface, as opposed to only pinning
 * a currency. lang.php carries the strings; anything without a block there
 * renders entirely in English no matter what the listener picks.
 *
 * @return array<string,int> language => percent of strings translated
 */
function waizTranslationCoverage(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    if (!function_exists('loadLanguage')) return $cache;
    try {
        $english = loadLanguage('english');
        $total = max(1, count($english));
        foreach (array_keys(waizLanguageTable()) as $language) {
            if ($language === 'english') { $cache[$language] = 100; continue; }
            $strings = loadLanguage($language);
            $different = 0;
            foreach ($english as $key => $value) if (($strings[$key] ?? $value) !== $value) $different++;
            $cache[$language] = (int) round($different / $total * 100);
        }
    } catch (Throwable $e) {
        error_log('waizTranslationCoverage: ' . $e->getMessage());
    }
    return $cache;
}

// ─────────────────────────────────────────────────────────────────────────────
//  Resolving one player's locale
// ─────────────────────────────────────────────────────────────────────────────

/**
 * @param string $lang    the language the player explicitly chose ('' if none)
 * @param string $country the country detected from their connection ('' if none)
 * @return array{language:string,country:string,currency:string,symbol:string,
 *               rate:float,step:int,pos:string,space:bool,rtl:bool,code:string,
 *               auto:bool}
 */
function waizResolveLocale(string $lang = '', string $country = '', bool $appPreference = false): array
{
    $country = strtoupper(trim($country));
    if (!waizValidCountry($country)) $country = '';
    $auto = trim($lang) === '';
    $defaults = waizLocaleDefaults();

    // An operator default replaces the country's language. When it is locked it
    // also overrules a language the player picked for themselves.
    $language = $auto ? waizLanguageForCountry($country) : waizNormalizeLanguage($lang);
    if (!$appPreference && $defaults['language'] !== '' && ($auto || $defaults['lock'])) {
        $language = $defaults['language'];
    }

    $langRow = waizLanguageTable()[$language] ?? waizLanguageTable()['english'];

    /*
     * When the country is unknown we fall back to the BASE currency of the
     * economy, not to the United States.
     *
     * Every reward in this system is denominated in pesos — PHP has rate 1
     * and every other currency is a conversion away from it. Defaulting to
     * USD meant a failed geo lookup silently converted the whole site into
     * a currency nobody had asked for, which is exactly what happened on a
     * host with no CDN country header: every visitor, including Filipino
     * ones, saw dollars. waizFallbackCountry() is operator-settable.
     */
    // Language controls translation; money always follows the connection's
    // country. A Filipino interface in Cambodia must still show riel.
    $currencyCountry = $country !== '' ? $country : waizFallbackCountry();
    $currency = waizCurrencyForCountry((string) $currencyCountry);
    // A forced currency is independent of whether a player chose a language.
    if (!$appPreference && $defaults['currency'] !== '') {
        $currency = $defaults['currency'];
    }
    $cur = waizCurrency($currency);

    return [
        'language' => $language,
        'country'  => $country !== '' ? $country : (string) $currencyCountry,
        'currency' => $currency,
        'symbol'   => $cur['symbol'],
        'flag'     => (string) ($cur['flag'] ?? ''),
        'flag_cc'  => waizCurrencyFlagCode($currency),
        'name'     => $cur['name'],
        'rate'     => (float) $cur['rate'],
        'step'     => (float) $cur['step'],
        'pos'      => $cur['pos'],
        'space'    => (bool) $cur['space'],
        'rtl'      => (bool) $langRow['rtl'],
        'code'     => (string) $langRow['code'],
        'auto'     => $auto,
    ];
}

/** Learnify/Hearnify: English until chosen; money follows country, never language. */
function waizResolveAppLocale(string $language = '', string $country = ''): array
{
    return waizResolveLocale($language, $country, true);
}

/**
 * The money sign a player picked for their balances (2026-11-26: "user can change the money sign and it automatically
 * the value display change too"), or '' to follow their country. DISPLAY ONLY: withdrawals are always quoted and paid by
 * the server in the payout currency, whatever is shown on the balances.
 */
function waizValidDisplayCurrency(string $code): string
{
    $code = strtoupper(trim($code));
    return $code !== '' && waizCurrencyExists($code) ? $code : '';
}

/** The money choices offered in the apps: the country's own first, then pesos and dollars, then the rest. */
function waizDisplayCurrencyChoices(string $country): array
{
    $own = waizCurrencyForCountry($country);
    $order = array_values(array_unique(array_merge([$own, 'PHP', 'USD'], array_keys(waizCurrencyTable()))));
    $out = [];
    foreach ($order as $code) {
        $c = waizCurrency($code);
        $out[] = ['code' => $code, 'symbol' => (string) $c['symbol'], 'name' => (string) $c['name'], 'flag_cc' => waizCurrencyFlagCode($code), 'own' => $code === $own];
    }
    return $out;
}

/**
 * Points-per-unit for showing the same value in another currency. $ppu points = 1 unit of $from; returns the points that
 * make 1 unit of $to (both currencies' rates are units per ₱1), so a balance keeps its value when the sign changes.
 */
function waizDisplayPointsPerUnit(float $ppu, string $from, string $to): float
{
    $rFrom = (float) waizCurrency($from)['rate'];
    $rTo = (float) waizCurrency($to)['rate'];
    return ($rFrom > 0 && $rTo > 0 && $ppu > 0) ? $ppu * $rFrom / $rTo : $ppu;
}

// ─────────────────────────────────────────────────────────────────────────────
//  Converting and formatting
// ─────────────────────────────────────────────────────────────────────────────

/** Round to a step in the direction that never costs the operator money. */
function waizLocaleRound(float $amount, float $step, string $direction = 'require'): float
{
    $step = max(0.000001, $step);
    if ($amount <= 0) return 0.0;
    $units = $amount / $step;
    // 'require' = what the player must reach → round UP.
    // 'payout'  = what we hand over        → round DOWN.
    $units = $direction === 'payout' ? floor($units + 1e-9) : ceil($units - 1e-9);
    return round($units * $step, 6);
}

/** ₱ amount → target currency, rounded in the safe direction for that currency. */
function waizConvertFromPhp(float $php, string $currency, string $direction = 'require'): float
{
    $cur = waizCurrency($currency);
    return waizLocaleRound($php * (float) $cur['rate'], (float) $cur['step'], $direction);
}

/** Local currency amount → ₱, for the admin side of a payout. */
function waizConvertToPhp(float $amount, string $currency): float
{
    $cur = waizCurrency($currency);
    $rate = (float) $cur['rate'];
    return $rate > 0 ? round($amount / $rate, 2) : 0.0;
}

/** "₱600", "36,000៛", "Rp 144.000" — symbol placement per currency. */
function waizFormatMoney(float $amount, string $currency, bool $compact = false): string
{
    $cur = waizCurrency($currency);
    $num = $compact
        ? waizCompactNumber($amount, (int) $cur['dec'])
        : number_format($amount, (int) $cur['dec']);
    $gap = !empty($cur['space']) ? ' ' : '';
    return $cur['pos'] === 'after'
        ? $num . $gap . $cur['symbol']
        : $cur['symbol'] . $gap . $num;
}

/** Exact money label for quotes, receipts and live payouts. Whole values lose .00. */
function waizDisplayMoney(float $amount, string $currency): string
{
    $cur = waizCurrency($currency);
    // Dong, yen, won, rupiah and riel have no everyday cents: "4,567.65 ₫" is
    // false precision. Whole units, rounded down — never higher than it is.
    if (in_array(strtoupper(trim($currency)), ['VND', 'JPY', 'KRW', 'IDR', 'KHR'], true)) {
        $number = number_format(floor(round(abs($amount), 6)), 0, '.', ',');
    } else {
        // Cents stay as a pair ("$0.50", not "$0.5"); only a whole amount drops them ("₱30").
        $number = number_format(abs($amount), max(2, (int) $cur['dec']), '.', ',');
        $number = (string) preg_replace('/\.0+$/', '', $number);
    }
    $gap = !empty($cur['space']) ? ' ' : '';
    $label = $cur['pos'] === 'after' ? $number . $gap . $cur['symbol'] : $cur['symbol'] . $gap . $number;
    return ($amount < 0 ? '−' : '') . $label;
}

/**
 * A recorded amount expressed in another display currency. The source amount
 * keeps its recorded currency. No payout-step rounding: a receipt reports
 * money that already exists, including cents, rather than quoting a new payout.
 */
function waizMoneyDisplay(float $amount, string $sourceCurrency, string $displayCurrency): array
{
    $sourceCurrency = strtoupper(trim($sourceCurrency));
    $displayCurrency = strtoupper(trim($displayCurrency));
    if (!waizCurrencyExists($sourceCurrency)) $sourceCurrency = 'PHP';
    if (!waizCurrencyExists($displayCurrency)) $displayCurrency = 'PHP';
    $source = waizCurrency($sourceCurrency);
    $display = waizCurrency($displayCurrency);
    $php = $amount / (float) $source['rate'];
    $local = $sourceCurrency === $displayCurrency ? $amount : $php * (float) $display['rate'];
    return ['amount'=>round($local, 6), 'currency'=>$displayCurrency, 'symbol'=>$display['symbol'],
        'label'=>waizDisplayMoney($local, $displayCurrency), 'base_php'=>$php,
        'source_amount'=>$amount, 'source_currency'=>$sourceCurrency,
        'source_label'=>waizDisplayMoney($amount, $sourceCurrency)];
}

/**
 * 1,000 → "1k", 1,500,000 → "1.5M". Below 1,000 the exact number is kept, which
 * is what the navigation bar asked for: ₱950 stays ₱950, ₱1,000 becomes ₱1k.
 */
function waizCompactNumber(float $n, int $decimals = 0): string
{
    $abs = abs($n);
    if ($abs < 1000)          return number_format($n, max(0, min(6, $decimals)));
    if ($abs < 1000000)       return waizTrimZero($n / 1000) . 'k';
    if ($abs < 1000000000)    return waizTrimZero($n / 1000000) . 'M';
    return waizTrimZero($n / 1000000000) . 'B';
}

function waizTrimZero(float $v): string
{
    // Truncate rather than round: rounding 999.999 up to "1,000.0" would print
    // "1,000k" instead of rolling into the next unit, and a balance shown to the
    // player should never read higher than it really is.
    $v = floor($v * 10) / 10;
    $s = number_format($v, 1);
    return substr($s, -2) === '.0' ? substr($s, 0, -2) : $s;
}

/**
 * The points chip in the top navigation. The operator's rule is that the POINT
 * count itself is abbreviated once it reaches a thousand — 1,000 points reads
 * "₱1k" — while the cash chip always shows its full number. The symbol is the
 * player's own, so a Cambodian sees "៛1k".
 */
function waizFormatPointsChip(int $points, string $currency): string
{
    return waizCompactNumber((float) $points);
}

/** The cash chip: never abbreviated. 1000 cash reads "₱1,000". */
function waizFormatCashChip(float $cash, string $currency): string
{
    return waizFormatMoney($cash, $currency, false);
}

/**
 * Points → the money they are worth, in the player's currency.
 * 1,000 points = ₱1 everywhere; only the display currency changes.
 */
function waizPointsToMoney(int $points, string $currency, string $direction = 'payout'): float
{
    $php = $points / 1000;
    return waizConvertFromPhp($php, $currency, $direction);
}

/** The money value of the minimum withdrawal, in the player's own currency. */
function waizMinWithdrawal(float $minPhp, string $currency): float
{
    return waizConvertFromPhp($minPhp, $currency, 'require');
}

/**
 * Everything a client needs to render money itself, so the apps do not have to
 * round-trip to PHP for every label.
 */
function waizLocalePayload(string $lang = '', string $country = '', float $minPhp = 600.0): array
{
    $loc = waizResolveLocale($lang, $country);
    $minLocal = waizMinWithdrawal($minPhp, $loc['currency']);
    return $loc + [
        'min_php'        => $minPhp,
        'min_local'      => $minLocal,
        'min_points'     => (int) round($minPhp * 1000),
        'min_display'    => waizFormatMoney((float) $minLocal, $loc['currency']),
        'points_per_php' => 1000,
        // Clients format their own chips; these mirror the PHP helpers exactly.
        'compact_from'   => 1000,
    ];
}

/* ==========================================================================
   PAYOUT METHOD MARKS
   Every app used to carry its own copy of the wallet icons and its own idea of
   what a method is called, so "GCash" appeared as bare text in one place, as
   learnify/images/icons/gcash.ico in another, and not at all in a third. The
   marks now live in ONE folder at the web root — images/wallet-methods/ — and
   every surface resolves them through here.
   ========================================================================== */

/**
 * The site root as a URL prefix: "/waiz" locally, "" when the app is the
 * document root. Derived from where this file sits rather than configured, so
 * it cannot drift between the apps that include it.
 */
function waizSiteRootUrl(): string
{
    static $base;
    if ($base !== null) return $base;
    $docRoot = str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));
    $here    = str_replace('\\', '/', __DIR__);
    $base = ($docRoot !== '' && str_starts_with($here, $docRoot)) ? substr($here, strlen($docRoot)) : '';
    return $base = rtrim($base, '/');
}

/**
 * Canonical payout methods. `file` is the mark in images/wallet-methods/.
 * Anything not listed falls back to the generic wallet mark, so an admin adding
 * a new method never produces a broken image.
 */
function waizWalletMethodMarks(): array
{
    return [
        'gcash'  => ['label' => 'GCash',        'file' => 'gcash.ico',  'tone' => '#0074e0'],
        'maya'   => ['label' => 'Maya',         'file' => 'maya.ico',   'tone' => '#12c299'],
        'paypal' => ['label' => 'PayPal',       'file' => 'paypal.ico', 'tone' => '#0070ba'],
        'ton'    => ['label' => 'USDT on TON',  'file' => 'ton.svg',    'tone' => '#0098ea'],
        'gotyme' => ['label' => 'GoTyme Bank',  'file' => 'bank.svg',   'tone' => '#2f2950'],
        'bank'   => ['label' => 'Bank transfer','file' => 'bank.svg',   'tone' => '#2f2950'],
    ];
}

/** Loose text ("GoTyme Bank", "gcash", "PayMaya") to a canonical key. */
function waizWalletMethodKey(string $method): string
{
    $k = strtolower(trim($method));
    $k = (string) preg_replace('/[^a-z]/', '', $k);
    if ($k === '') return 'wallet';
    if (str_contains($k, 'gcash')) return 'gcash';
    if (str_contains($k, 'maya')) return 'maya';          // covers PayMaya
    if (str_contains($k, 'paypal')) return 'paypal';
    if (str_contains($k, 'gotyme')) return 'gotyme';
    if (str_starts_with($k, 'ton')) return 'ton';          // TON, Tonkeeper, Toncoin
    if (str_contains($k, 'bank')) return 'bank';
    return array_key_exists($k, waizWalletMethodMarks()) ? $k : 'wallet';
}

/** Root-absolute URL of the mark for a payout method. */
function waizWalletMethodIcon(string $method): string
{
    $marks = waizWalletMethodMarks();
    $key   = waizWalletMethodKey($method);
    $file  = $marks[$key]['file'] ?? 'wallet.svg';
    // The light .webp copy of the same mark when one sits beside it (2026-10-19):
    // gcash.ico and maya.ico are 432 KB each — the copies are 2–3 KB, which is
    // what a wallet sheet on mobile data can afford.
    $webp = (string) preg_replace('/\.ico$/', '.webp', $file);
    if ($webp !== $file && is_file(__DIR__ . '/images/wallet-methods/' . $webp)) $file = $webp;
    return waizSiteRootUrl() . '/images/wallet-methods/' . $file;
}

/** The display name, so "gcash" from the database still renders as "GCash". */
function waizWalletMethodLabel(string $method): string
{
    $marks = waizWalletMethodMarks();
    $key   = waizWalletMethodKey($method);
    return $marks[$key]['label'] ?? ($method !== '' ? $method : 'Wallet');
}

/**
 * A ready-to-print <img> for the method. The name stays in alt and title so the
 * icon-only treatment the design calls for is still readable to a screen reader
 * and still hoverable for anyone who does not recognise the mark.
 */
function waizWalletMethodImg(string $method, int $size = 22, string $class = 'wallet-mark'): string
{
    $label = waizWalletMethodLabel($method);
    return sprintf(
        '<img src="%s" width="%d" height="%d" class="%s" alt="%s" title="%s" loading="lazy" decoding="async">',
        htmlspecialchars(waizWalletMethodIcon($method), ENT_QUOTES),
        $size, $size,
        htmlspecialchars($class, ENT_QUOTES),
        htmlspecialchars($label, ENT_QUOTES),
        htmlspecialchars($label, ENT_QUOTES)
    );
}

/* ==========================================================================
   SERVER (COUNTRY) DETECTION — one implementation for every app
   Learnify and PaldEarn each grew their own copy of this chain. Hearnify grew
   NONE, so a Hearnify player's country_code was whatever signup happened to
   store and never anything to do with where they actually are — which is why
   money looked wrong there and right elsewhere.
   ========================================================================== */

/** The client IP, preferring the CDN's view of it over the socket peer. */
function waizGeoClientIp(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value === '') continue;
        foreach (explode(',', $value) as $candidate) {
            $candidate = trim($candidate);
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $candidate;
        }
    }
    $peer = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($peer, FILTER_VALIDATE_IP) ? $peer : '';
}

/** Free request-level country signal; no network access or account cache. */
function waizRequestCountryHint(): string
{
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_X_GEO_COUNTRY', 'GEOIP_COUNTRY_CODE'] as $header) {
        $value = strtoupper(trim((string) ($_SERVER[$header] ?? '')));
        if (waizValidCountry($value)) return $value;
    }
    return '';
}

function waizValidCountry(string $country): bool
{
    return preg_match('/^[A-Z]{2}$/', $country) === 1 && !in_array($country, ['XX', 'T1'], true);
}

/**
 * Two-letter country for this request, or '' when it genuinely cannot be told.
 *
 * Order matters: a CDN header is free and authoritative, so it is tried first
 * and no network call happens at all behind Cloudflare. The IP lookups are the
 * fallback and are deliberately short-timeout — geography is never worth
 * stalling a page load for.
 *
 * Returns '' rather than guessing. Callers decide what an unknown country
 * means; silently defaulting to PH here is how a Canadian ends up seeing pesos.
 */
function waizDetectCountryShared(): string
{
    static $resolved;
    if ($resolved !== null) return $resolved;

    $value = waizRequestCountryHint();
    if ($value !== '') {
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['waiz_geo'] = ['cc'=>$value, 'ip'=>waizGeoClientIp(), 'at'=>time()];
        return $resolved = $value;
    }

    // Public visitors have no account row to cache against. Keep a successful
    // lookup for six hours in the server-side session, while authoritative CDN
    // headers above always win immediately (including after a VPN move).
    $cached = session_status() === PHP_SESSION_ACTIVE ? ($_SESSION['waiz_geo'] ?? null) : null;
    if (is_array($cached) && ($cached['ip'] ?? '') === waizGeoClientIp() && time() - (int) ($cached['at'] ?? 0) < 21600) {
        $cc = strtoupper((string) ($cached['cc'] ?? ''));
        if (waizValidCountry($cc)) return $resolved = $cc;
    }

    $ip = waizGeoClientIp();
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return $resolved = '';
    }

    foreach ([
        "https://ipwho.is/{$ip}?fields=success,country_code",
        "http://ip-api.com/json/{$ip}?fields=status,countryCode",
    ] as $url) {
        try {
            $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 2]]));
            if (!is_string($raw) || $raw === '') continue;
            $json = json_decode($raw, true);
            if (!is_array($json)) continue;
            if (empty($json['success']) && (($json['status'] ?? '') !== 'success')) continue;
            $cc = strtoupper(trim((string) ($json['country_code'] ?? $json['countryCode'] ?? '')));
            if (waizValidCountry($cc)) {
                if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['waiz_geo'] = ['cc'=>$cc, 'ip'=>$ip, 'at'=>time()];
                return $resolved = $cc;
            }
        } catch (Throwable $e) { /* try the next provider */ }
    }
    return $resolved = '';
}

/* ==========================================================================
   WITHDRAWAL RULES — one source, worded per app
   The terms a player agrees to must not differ between our apps, but rule 1
   has to describe what THAT app actually pays for. Everything else is shared
   verbatim so nobody can end up under two different sets of terms.
   ========================================================================== */
function waizWithdrawalRules(string $app = 'waiz'): array
{
    $earn = [
        'hearnify' => 'Every qualified minute you listen adds to your balance.',
        'learnify' => 'Every quiz, mission and bonus you complete adds to your balance.',
        'paldearn' => 'Every game, task and daily bonus you finish adds to your balance.',
    ];
    $key = strtolower(trim($app));
    return [
        $earn[$key] ?? 'Every qualified activity adds to your balance.',
        'You can withdraw once your balance reaches the minimum shown.',
        'You can withdraw at most once a day.',
        'Money reaches your account within 1-3 working days.',
        // Owner, 2026-11-26: big requests take longer (same words in the Waiz Cash / Hearn Cash screens).
        'Requests of $2 (₱120) or more take longer to process — bigger payouts are checked carefully first.',
        'Using tools, emulators or any other cheat voids the withdrawal.',
        'Held balance becomes withdrawable again once a review clears.',
    ];
}
