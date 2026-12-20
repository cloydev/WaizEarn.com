<?php
declare(strict_types=1);

/**
 * Waiz Prism hub management.
 *
 * Everything the launcher shows is edited here: the apps, the two action
 * buttons, the ticker lines, the earners and their per-app ledger, and the
 * conversion settings. The hub's own lib/* does the work so the dashboard and
 * the Mini App can never disagree about what a figure means.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/lib/fx.php';
require_once dirname(__DIR__, 2) . '/waiz-locale.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$isUpload = !empty($_FILES['logo']);
$input = $isUpload ? $_POST : dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/**
 * Mirror every Mini App short name to protected/app-links.json.
 *
 * Hearnify, PaldEarn, Tracearn and the share-preview code cannot read wh_apps,
 * so without this mirror their links would stay bot-chat links whatever an
 * operator saves here.
 */
function waizHubMirrorAppLinks(): void
{
    try {
        require_once dirname(__DIR__, 2) . '/shared/app-links.php';
        $names = [];
        foreach (whRows('SELECT slug, app_short_name FROM wh_apps') as $row) {
            $name = trim((string) ($row['app_short_name'] ?? ''));
            // A blank column means "use the built-in link", not "clear it".
            if ($name !== '') $names[(string) $row['slug']] = $name;
        }
        // Always write: this also clears a name an operator has removed.
        waizAppLinksMirror($names);
    } catch (Throwable $e) {
        error_log('App links mirror: ' . $e->getMessage());
    }
}

/** Accept only a real 6-digit hex; a bad accent would break every gradient. */
function whAccent(string $hex, string $fallback = '#7B4DFF'): string
{
    $hex = trim($hex);
    if ($hex !== '' && $hex[0] !== '#') $hex = '#' . $hex;
    return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtoupper($hex) : $fallback;
}

try {
    whEnsureSchema();
    $db = whDb();

    /* wh_apps.balance_source arrives with whEnsureSchema(); never assume it has. */
    $hasBalanceColumn = static function (): bool {
        static $has = null;
        if ($has === null) {
            whEnsureSchema();
            $has = (bool) whRow("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                   AND TABLE_NAME = 'wh_apps' AND COLUMN_NAME = 'balance_source'");
        }
        return $has;
    };

    /* ------------------------------------------------------------- APPS -- */
    if ($op === 'apps') {
        require_once dirname(__DIR__, 2) . '/shared/maintenance.php';
        $rows = whRows(
            'SELECT id, slug, name, tagline, bot_username, startapp, startapp_enabled, app_short_name, logo_url, accent_hex,
                    badge_label, card_effect, card_style, card_size, entrance_anim, hover_effect, badge_style,
                    is_recommended, supported_languages,
                    availability_regions, points_per_peso, cash_per_peso, '
                    . ($hasBalanceColumn() ? 'balance_source' : 'NULL AS balance_source') . ',
                    sort_order, is_active, status, status_until
               FROM wh_apps ORDER BY sort_order ASC, id ASC');
        // Whether each app's members' balances are counted in the members' total,
        // and if not, exactly why — so a new app can never be missed quietly.
        waizHubMirrorAppLinks();
        $sources  = waizBalanceSources();
        $problems = waizCrossAppBalanceValue()['problems'];
        foreach ($rows as &$r) {
            $releaseAt = max(0, (int) ($r['status_until'] ?? 0));
            if ((string) $r['status'] !== 'active' && $releaseAt > 0 && $releaseAt <= time()) {
                $db->prepare("UPDATE wh_apps SET status='active', status_until=0 WHERE id=? AND status<>'active' AND status_until>0 AND status_until<=?")
                   ->execute([(int) $r['id'], time()]);
                $r['status'] = 'active';
                $r['status_until'] = 0;
                if (in_array((string) $r['slug'], explode(',', WAIZ_MAINTENANCE_APPS), true)) {
                    waizMaintenanceSet((string) $r['slug'], false);
                }
            }
            $s = $sources[(string) $r['slug']] ?? null;
            $r['balance_origin'] = $s['origin'] ?? 'none';
            $r['balance_error']  = $problems[(string) $r['slug']] ?? ($s['error'] ?? '');
            $r['balance_ok']     = $s !== null && $s['source'] !== null && !isset($problems[(string) $r['slug']]);
            $r['maintenance'] = waizMaintenancePublic((string)$r['slug']);
            if (in_array((string)$r['slug'], explode(',', WAIZ_MAINTENANCE_APPS), true) && $r['status'] !== 'coming_soon') {
                $r['status'] = $r['maintenance']['active'] ? 'maintenance' : 'active';
            }
        }
        unset($r);
        dashJson(['success' => true, 'rows' => $rows, 'builtin_balances' => waizBuiltinBalanceSources(),
                  'card_options' => whCardOptions(), 'card_layout_options' => whCardLayoutOptions(),
                  'card_layout' => whCardLayout()]);
    }

    /* Card design files on THIS server. A design saves fine but cannot show while the
       server still runs an older stylesheet or page, so name exactly what is out of date. */
    if ($op === 'design_check') {
        $root = dirname(__DIR__, 2);
        // Fallback only for a server whose cardstyle.php predates the revision.
        $rev  = function_exists('whCardDesignRevision') ? whCardDesignRevision() : 2;
        $need = [
            'app/lib/cardstyle.php'              => 'function whCardDesignRevision',
            'app/lib/hub.php'                    => 'whCardDesign',
            'app/index.php'                      => 'whCardClasses',
            'app/assets/css/stage.css'           => '--wh-card-design:' . $rev,
            'includes/waiz/apps.php'             => 'whCardClasses',
            // 2026-11-04: the main index no longer renders these card designs (its chooser has fixed artwork), so its files are not checked.
        ];
        $files = [];
        foreach ($need as $rel => $marker) {
            $path = $root . '/' . $rel;
            $body = is_file($path) ? (string) file_get_contents($path) : null;
            $files[] = ['file' => $rel, 'ok' => $body !== null && str_contains($body, $marker), 'missing' => $body === null];
        }
        dashJson(['success' => true, 'revision' => $rev, 'files' => $files]);
    }

    /* Try a balance source before saving it: the exact totals, or the reason. */
    if ($op === 'test_balance_source') {
        $slug    = strtolower(trim((string) ($input['slug'] ?? '')));
        $raw     = trim((string) ($input['balance_source'] ?? ''));
        $builtin = waizBuiltinBalanceSources();
        $origin  = ($raw === '' && isset($builtin[$slug])) ? 'built-in' : 'dashboard';
        [$src, $err] = waizNormalizeBalanceSource($origin === 'built-in' ? $builtin[$slug] : $raw);
        if (!$src) dashJson(['success' => false, 'message' => $err]);
        if ($src['db'] === 'own' && !isset($builtin[$slug]) && !preg_match('/^[a-z0-9-]{2,40}$/', $slug)) {
            dashJson(['success' => false, 'message' => 'Give the app a valid slug first: its own database is opened from protected/<slug>.local.php.']);
        }
        $read = waizReadBalanceSource(waizAppPdo($slug, $src['db']), $src);
        if (!$read['ok']) {
            $missingFile = $src['db'] === 'own' && !isset($builtin[$slug])
                && !is_file(WAIZ_ROOT . '/protected/' . $slug . '.local.php');
            dashJson(['success' => false, 'message' => $read['error']
                . ($missingFile ? ' protected/' . $slug . '.local.php does not exist yet.' : '')]);
        }
        $ppp  = max(0.0001, (float) ($input['points_per_peso'] ?? 1000));
        $cpp  = max(0.0001, (float) ($input['cash_per_peso'] ?? 1));
        $peso = $read['points'] / $ppp + $read['cash'] / $cpp;
        dashJson(['success' => true, 'origin' => $origin, 'points' => $read['points'], 'cash' => $read['cash'],
                  'holders' => $read['holders'], 'peso' => floor($peso * 100) / 100,
                  'money' => whMoneyLocal($peso, 'PH')]);
    }

    /* The members' total ({paid_total}), app by app, with anything not counted. */
    if ($op === 'balances') {
        $b = waizCrossAppBalanceValue();
        $names = [];
        foreach (waizBalanceSources() as $slug => $s) $names[$slug] = $s['name'];
        $apps = [];
        foreach ($b['apps'] as $slug => $a) $apps[] = $a + ['slug' => $slug, 'money' => whMoneyLocal($a['peso'], 'PH')];
        $problems = [];
        foreach ($b['problems'] as $slug => $why) $problems[] = ['slug' => $slug, 'name' => $names[$slug] ?? $slug, 'why' => $why];
        dashJson(['success' => true, 'peso' => $b['peso'], 'money' => whMoneyLocal($b['peso'], 'PH'),
                  'points' => $b['points'], 'cash' => $b['cash'], 'holders' => $b['holders'],
                  'apps' => $apps, 'problems' => $problems]);
    }

    if ($op === 'save_app') {
        $id      = (int) ($input['id'] ?? 0);
        $slug    = strtolower(trim((string) ($input['slug'] ?? '')));
        $name    = trim((string) ($input['name'] ?? ''));
        $bot     = ltrim(trim((string) ($input['bot_username'] ?? '')), '@');
        $tagline = trim((string) ($input['tagline'] ?? ''));
        // Every design value is validated against app/lib/cardstyle.php, the
        // same list the editor draws its pickers from. Anything else falls back
        // to that field's default rather than being stored.
        $design = whCardDesign($input);
        $effect = $design['card_effect'];
        $languageKeys = array_keys(function_exists('waizLanguageTable') ? waizLanguageTable() : ['english' => []]);
        $languages = array_values(array_intersect($languageKeys,
            array_filter(array_map('trim', explode(',', (string) ($input['supported_languages'] ?? 'english'))))));
        if (!$languages) $languages = ['english'];
        $regions = trim((string) ($input['availability_regions'] ?? 'Global'));
        $pointsPerPeso = max(0.0001, (float) ($input['points_per_peso'] ?? 1000));
        $cashPerPeso = max(0.0001, (float) ($input['cash_per_peso'] ?? 2));
        if (mb_strlen($regions) > 255) throw new DomainException('Availability is capped at 255 characters.');

        if (!preg_match('/^[a-z0-9-]{2,40}$/', $slug)) throw new DomainException('Use a slug of letters, numbers and dashes.');
        if ($name === '') throw new DomainException('Give the app a name.');
        if (!preg_match('/^[A-Za-z0-9_]{4,64}$/', $bot)) throw new DomainException('Enter a valid bot username.');
        if (mb_strlen(trim((string) ($input['badge_label'] ?? ''))) > 14) throw new DomainException('Badges are capped at 14 characters.');
        // Every stored tagline is a short sentence (33–43 characters), so the old
        // 28-character cap made Save fail on apps nobody had touched. Cards clamp
        // the line visually; 60 keeps it to one short sentence.
        if (mb_strlen($tagline) > 60) throw new DomainException('The tagline is capped at 60 characters.');

        // Where this app's members' balances live, for "paid out to members so
        // far". Blank = the built-in source (existing apps) or not counted yet.
        // Only touched when the editor sent the field, so an older page can
        // never wipe a source it did not show.
        $balanceGiven = array_key_exists('balance_source', $input);
        $balanceJson  = null;
        if ($balanceGiven && trim((string) $input['balance_source']) !== '') {
            [$balanceSrc, $balanceErr] = waizNormalizeBalanceSource((string) $input['balance_source']);
            if (!$balanceSrc) throw new DomainException("Members' balances: " . $balanceErr);
            $balanceJson = json_encode($balanceSrc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        // One value drives both the row and the maintenance flag below.
        $status = in_array((string) ($input['status'] ?? ''), ['active', 'maintenance', 'coming_soon'], true)
            ? (string) $input['status'] : 'active';
        $statusUntil = 0;
        $statusUntilRaw = trim((string) ($input['status_until'] ?? ''));
        if ($status !== 'active' && $statusUntilRaw !== '') {
            $release = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $statusUntilRaw, new DateTimeZone('Asia/Manila'));
            $errors = DateTimeImmutable::getLastErrors();
            if (!$release || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) {
                throw new DomainException('Enter a valid automatic activation date and time.');
            }
            $statusUntil = $release->getTimestamp();
            if ($statusUntil <= time()) throw new DomainException('Automatic activation must be in the future.');
            // Ten years is an input-error guard, not a product limit.
            if ($statusUntil > time() + 10 * 366 * 86400) throw new DomainException('Automatic activation must be within ten years.');
        }

        // BotFather › Mini Apps short name, e.g. "waizapp" in t.me/learnifyapp_bot/waizapp.
        $shortName = mb_substr((string) preg_replace('/[^A-Za-z0-9_]/', '', (string) ($input['app_short_name'] ?? '')), 0, 32);
        // Preserve this setting if an older cached editor does not send it.
        $startappEnabled = 1;
        if (array_key_exists('startapp_enabled', $input)) {
            $startappEnabled = !empty($input['startapp_enabled']) ? 1 : 0;
        } elseif ($id > 0) {
            $q = $db->prepare('SELECT startapp_enabled FROM wh_apps WHERE id = ?');
            $q->execute([$id]);
            $savedStartappEnabled = $q->fetchColumn();
            if ($savedStartappEnabled !== false) $startappEnabled = (int) $savedStartappEnabled;
        }

        $fields = [
            $slug, $name, $tagline !== '' ? $tagline : null, $bot,
            trim((string) ($input['startapp'] ?? '')) ?: null,
            $startappEnabled,
            $shortName !== '' ? $shortName : null,
            trim((string) ($input['logo_url'] ?? '')) ?: 'assets/img/apps/prism.svg',
            whAccent((string) ($input['accent_hex'] ?? '')),
            trim((string) ($input['badge_label'] ?? '')) ?: null,
            $effect,
            $design['card_style'], $design['card_size'], $design['entrance_anim'],
            $design['hover_effect'], $design['badge_style'],
            !empty($input['is_recommended']) ? 1 : 0,
            implode(',', $languages),
            $regions !== '' ? $regions : 'Global',
            $pointsPerPeso,
            $cashPerPeso,
            (int) ($input['sort_order'] ?? 0),
            !empty($input['is_active']) ? 1 : 0,
            $status,
            $statusUntil,
        ];

        if ($id > 0) {
            $fields[] = $id;
            $db->prepare('UPDATE wh_apps SET slug=?, name=?, tagline=?, bot_username=?, startapp=?, startapp_enabled=?, app_short_name=?,
                                 logo_url=?, accent_hex=?, badge_label=?, card_effect=?, card_style=?, card_size=?,
                                 entrance_anim=?, hover_effect=?, badge_style=?, is_recommended=?,
                                 supported_languages=?, availability_regions=?, points_per_peso=?, cash_per_peso=?, sort_order=?, is_active=?, status=?, status_until=?
                           WHERE id=?')->execute($fields);
            whAudit('app_save', $slug, 'Updated.');
        } else {
            $db->prepare('INSERT INTO wh_apps(slug,name,tagline,bot_username,startapp,startapp_enabled,app_short_name,logo_url,
                                 accent_hex,badge_label,card_effect,card_style,card_size,entrance_anim,hover_effect,badge_style,
                                 is_recommended,supported_languages,
                                 availability_regions,points_per_peso,cash_per_peso,sort_order,is_active,status,status_until)
                          VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($fields);
            whAudit('app_create', $slug, 'Created.');
        }
        if ($balanceGiven && $hasBalanceColumn()) {
            $db->prepare('UPDATE wh_apps SET balance_source = ? WHERE slug = ?')->execute([$balanceJson, $slug]);
        }
        waizHubMirrorAppLinks();
        if (!empty($input['is_recommended'])) {
            $db->prepare('UPDATE wh_apps SET is_recommended = 0 WHERE slug <> ?')->execute([$slug]);
        }

        /*
         * ONE switch, both surfaces.
         *
         * status='maintenance' used to grey the card on waizearn.com while the
         * Telegram bot still opened the app normally, because the public site
         * reads wh_apps and the apps read protected/maintenance.json. An
         * operator flipping this switch means "nobody gets in", so the flag
         * file is written here too and the app shows its Maintenance screen
         * after loading.
         *
         * File-backed on purpose: it still answers when the app's own database
         * is the thing being worked on.
         */
        $maintFile = dirname(__DIR__, 2) . '/shared/maintenance.php';
        // Always sync: changing only the scheduled activation time must also
        // update the file-backed maintenance gate.
        if (is_file($maintFile)) {
            require_once $maintFile;
            if (function_exists('waizMaintenanceSet') && in_array($slug, explode(',', WAIZ_MAINTENANCE_APPS), true)) {
                $down = $status === 'maintenance';
                // coming_soon is not maintenance: it was never open.
                if (!waizMaintenanceSet($slug, $down, $down ? $statusUntil : 0, $down ? 'We are making improvements. Please check back shortly.' : '')) {
                    throw new RuntimeException('App settings saved, but the maintenance switch could not be updated. Retry in Applications.');
                }
            }
        }
        dashJson(['success' => true, 'message' => 'App saved.']);
    }

    if ($op === 'delete_app') {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) throw new DomainException('Choose an app.');
        $slug = (string) ($db->query('SELECT slug FROM wh_apps WHERE id = ' . $id)->fetchColumn() ?: '');
        // The ledger's foreign key cascades, so this also drops that app's rows.
        $db->prepare('DELETE FROM wh_apps WHERE id = ?')->execute([$id]);
        whAudit('app_delete', $slug, 'Deleted with its ledger rows.');
        dashJson(['success' => true, 'message' => 'App removed.']);
    }

    if ($op === 'reorder_apps') {
        $order = $input['order'] ?? [];
        if (!is_array($order)) throw new DomainException('Send an order.');
        $st = $db->prepare('UPDATE wh_apps SET sort_order = ? WHERE id = ?');
        foreach (array_values($order) as $i => $appId) $st->execute([$i + 1, (int) $appId]);
        whAudit('app_reorder', null, count($order) . ' app(s) reordered.');
        dashJson(['success' => true, 'message' => 'Order saved.']);
    }

    if ($op === 'upload_logo') {
        if (empty($_FILES['logo']) || !is_array($_FILES['logo'])) throw new DomainException('Choose an image.');
        $file = $_FILES['logo'];
        if ((int) $file['error'] !== UPLOAD_ERR_OK) throw new DomainException('That upload did not complete.');
        if ((int) $file['size'] > 2 * 1024 * 1024) throw new DomainException('Use a logo up to 2 MB.');

        // Trust the sniffed type, never the filename or the browser is claim.
        $mime = (string) (@mime_content_type((string) $file['tmp_name']) ?: '');
        $allowed = ['image/png' => 'png', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/jpeg' => 'jpg'];
        if (!isset($allowed[$mime])) throw new DomainException('Use a PNG, WebP, AVIF or JPG. PNG and WebP keep transparency.');

        $dir = dirname(__DIR__, 2) . '/app/assets/img/apps';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('The logo directory is unavailable.');
        }
        $slug = preg_replace('/[^a-z0-9-]/i', '', (string) ($input['slug'] ?? 'app')) ?: 'app';
        $name = $slug . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) {
            throw new RuntimeException('Could not save that logo.');
        }
        @chmod($dir . '/' . $name, 0644);
        $stored = 'assets/img/apps/' . $name;
        whAudit('logo_upload', $slug, $stored);
        dashJson(['success' => true, 'message' => 'Logo uploaded.',
                  'logo_url' => $stored, 'url' => '../app/' . $stored]);
    }

    /* ---------------------------------------------------------- BUTTONS -- */
    if ($op === 'buttons') {
        dashJson(['success' => true, 'rows' => whRows(
            'SELECT id,label,icon_key,url,link_type,variant,sort_order,is_active
               FROM wh_action_buttons ORDER BY sort_order ASC, id ASC'),
            'icons' => whIconKeys()]);
    }

    if ($op === 'save_button') {
        $id    = (int) ($input['id'] ?? 0);
        $label = trim((string) ($input['label'] ?? ''));
        $url   = trim((string) ($input['url'] ?? ''));
        if ($label === '' || mb_strlen($label) > 28) throw new DomainException('Labels are 1 to 28 characters.');
        if (!filter_var($url, FILTER_VALIDATE_URL)) throw new DomainException('Enter a full URL.');
        $icon = in_array((string) ($input['icon_key'] ?? ''), whIconKeys(), true) ? (string) $input['icon_key'] : 'send';
        $type = ((string) ($input['link_type'] ?? '')) === 'external' ? 'external' : 'telegram';
        $variant = ((string) ($input['variant'] ?? '')) === 'ghost' ? 'ghost' : 'primary';

        $fields = [$label, $icon, $url, $type, $variant, (int) ($input['sort_order'] ?? 0), !empty($input['is_active']) ? 1 : 0];
        if ($id > 0) {
            $fields[] = $id;
            $db->prepare('UPDATE wh_action_buttons SET label=?,icon_key=?,url=?,link_type=?,variant=?,sort_order=?,is_active=? WHERE id=?')->execute($fields);
        } else {
            $db->prepare('INSERT INTO wh_action_buttons(label,icon_key,url,link_type,variant,sort_order,is_active) VALUES(?,?,?,?,?,?,?)')->execute($fields);
        }
        whAudit('button_save', $label, 'Saved.');

        // Only two buttons reach the row; the rest move behind the More sheet.
        $active = (int) $db->query('SELECT COUNT(*) FROM wh_action_buttons WHERE is_active = 1')->fetchColumn();
        dashJson(['success' => true, 'message' => 'Button saved.',
                  'warning' => $active > 2 ? 'Only 2 buttons show on screen. The other ' . ($active - 2) . ' move into the More sheet.' : null]);
    }

    if ($op === 'delete_button') {
        $db->prepare('DELETE FROM wh_action_buttons WHERE id = ?')->execute([(int) ($input['id'] ?? 0)]);
        whAudit('button_delete', (string) ($input['id'] ?? ''), 'Deleted.');
        dashJson(['success' => true, 'message' => 'Button removed.']);
    }

    /* ----------------------------------------------------------- TICKER -- */
    if ($op === 'ticker') {
        $rows = whRows('SELECT id,template,peso_value,sort_order,is_active FROM wh_ticker_lines ORDER BY sort_order ASC, id ASC');
        // Show each line as a PH visitor and a US visitor would read it, with its
        // real figures resolved exactly as the hub resolves them
        // (app/lib/hub.php whTickerResolve) and shown in that visitor's currency.
        $rates = waizRegistryRates();
        foreach ($rows as &$r) {
            $template = (string) $r['template'];
            $resolved = whTickerResolve($template, $r['peso_value'] !== null ? (float) $r['peso_value'] : null, $rates);
            foreach (['PH', 'US'] as $cc) {
                if ($resolved === null) {
                    $r['preview_' . strtolower($cc)] = 'Hidden: its figure is 0, or no amount is set';
                    continue;
                }
                $vars = ['{app}' => 'Learnify', '{local}' => ''];
                foreach ($resolved['figures'] as $token => $peso) $vars[$token] = whMoneyLocal($peso, $cc);
                $r['preview_' . strtolower($cc)] = trim(preg_replace('/\s{2,}/', ' ', strtr($template, $vars)) ?? '');
            }
        }
        unset($r);
        dashJson(['success' => true, 'rows' => $rows]);
    }

    if ($op === 'save_ticker') {
        $id = (int) ($input['id'] ?? 0);
        $template = trim((string) ($input['template'] ?? ''));
        if ($template === '' || mb_strlen($template) > 90) throw new DomainException('Templates are 1 to 90 characters.');
        $peso = $input['peso_value'] === '' || $input['peso_value'] === null ? null : (float) $input['peso_value'];
        $fields = [$template, $peso, (int) ($input['sort_order'] ?? 0), !empty($input['is_active']) ? 1 : 0];
        if ($id > 0) {
            $fields[] = $id;
            $db->prepare('UPDATE wh_ticker_lines SET template=?,peso_value=?,sort_order=?,is_active=? WHERE id=?')->execute($fields);
        } else {
            $db->prepare('INSERT INTO wh_ticker_lines(template,peso_value,sort_order,is_active) VALUES(?,?,?,?)')->execute($fields);
        }
        whAudit('ticker_save', mb_substr($template, 0, 40), 'Saved.');
        dashJson(['success' => true, 'message' => 'Ticker line saved.']);
    }

    if ($op === 'delete_ticker') {
        $db->prepare('DELETE FROM wh_ticker_lines WHERE id = ?')->execute([(int) ($input['id'] ?? 0)]);
        whAudit('ticker_delete', (string) ($input['id'] ?? ''), 'Deleted.');
        dashJson(['success' => true, 'message' => 'Ticker line removed.']);
    }

    /* ---------------------------------------------------------- EARNERS -- */
    if ($op === 'earners') {
        $rows = whRows('SELECT e.id, e.telegram_id, e.display_name, e.is_pinned_top, e.is_visible,
                               COALESCE(SUM(l.points),0) AS points,
                               COALESCE(SUM(l.waiz_cash),0) AS cash,
                               COUNT(DISTINCT l.app_id) AS app_count,
                               MAX(l.source) AS source
                          FROM wh_earners e
                          LEFT JOIN wh_earnings_ledger l ON l.earner_id = e.id
                         GROUP BY e.id, e.telegram_id, e.display_name, e.is_pinned_top, e.is_visible
                         ORDER BY e.is_pinned_top DESC, e.id DESC LIMIT 200');
        $ppp = whSettingFloat('points_per_peso', 1000);
        $cpp = whSettingFloat('waizcash_per_peso', 2);
        foreach ($rows as &$r) {
            $peso = whPointsToPeso((int) $r['points'], $ppp) + whCashToPeso((float) $r['cash'], $cpp);
            $r['peso'] = round($peso, 2);
            $r['masked'] = whMaskHandle((string) $r['display_name']);
        }
        unset($r);
        dashJson(['success' => true, 'rows' => $rows,
                  'apps' => whRows('SELECT id, slug, name, accent_hex FROM wh_apps ORDER BY sort_order'),
                  'rates' => ['points_per_peso' => $ppp, 'waizcash_per_peso' => $cpp]]);
    }

    if ($op === 'earner_detail') {
        $id = (int) ($input['id'] ?? 0);
        $earner = whRow('SELECT * FROM wh_earners WHERE id = ?', [$id]);
        if (!$earner) throw new DomainException('That earner no longer exists.');
        dashJson(['success' => true, 'earner' => $earner,
                  'ledger' => whRows('SELECT l.*, a.slug, a.name, a.accent_hex
                                        FROM wh_earnings_ledger l
                                        JOIN wh_apps a ON a.id = l.app_id
                                       WHERE l.earner_id = ? ORDER BY a.sort_order', [$id])]);
    }

    if ($op === 'save_earner') {
        $id = (int) ($input['id'] ?? 0);
        $name = trim((string) ($input['display_name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 48) throw new DomainException('Names are 1 to 48 characters.');
        $tg = trim((string) ($input['telegram_id'] ?? ''));
        $tg = ($tg !== '' && ctype_digit($tg)) ? $tg : null;
        $pinned = !empty($input['is_pinned_top']) ? 1 : 0;

        if ($id > 0) {
            $db->prepare('UPDATE wh_earners SET telegram_id=?, display_name=?, is_pinned_top=?, is_visible=? WHERE id=?')
               ->execute([$tg, $name, $pinned, !empty($input['is_visible']) ? 1 : 0, $id]);
        } else {
            $db->prepare('INSERT INTO wh_earners(telegram_id, display_name, is_pinned_top, is_visible) VALUES(?,?,?,?)')
               ->execute([$tg, $name, $pinned, !empty($input['is_visible']) ? 1 : 0]);
            $id = (int) $db->lastInsertId();
        }
        // Only one earner can hold slot 1, so pinning this one clears the rest.
        if ($pinned) $db->prepare('UPDATE wh_earners SET is_pinned_top = 0 WHERE id <> ?')->execute([$id]);
        whAudit('earner_save', $name, 'Saved.');
        dashJson(['success' => true, 'message' => 'Earner saved.', 'id' => $id]);
    }

    if ($op === 'save_ledger') {
        $earnerId = (int) ($input['earner_id'] ?? 0);
        $appId = (int) ($input['app_id'] ?? 0);
        if ($earnerId <= 0 || $appId <= 0) throw new DomainException('Choose an earner and an app.');
        $points = max(0, (int) ($input['points'] ?? 0));
        $cash = max(0, (float) ($input['waiz_cash'] ?? 0));
        $db->prepare('INSERT INTO wh_earnings_ledger(earner_id, app_id, points, waiz_cash, period_start, source)
                      VALUES(?,?,?,?,NULL,"manual")
                      ON DUPLICATE KEY UPDATE points=VALUES(points), waiz_cash=VALUES(waiz_cash), source="manual"')
           ->execute([$earnerId, $appId, $points, $cash]);
        whAudit('ledger_save', 'earner:' . $earnerId, 'app ' . $appId . ' = ' . $points . ' pts / ' . $cash . ' WC');
        dashJson(['success' => true, 'message' => 'Ledger row saved.']);
    }

    if ($op === 'delete_earner') {
        $db->prepare('DELETE FROM wh_earners WHERE id = ?')->execute([(int) ($input['id'] ?? 0)]);
        whAudit('earner_delete', (string) ($input['id'] ?? ''), 'Deleted with its ledger.');
        dashJson(['success' => true, 'message' => 'Earner removed.']);
    }

    if ($op === 'sync_live') {
        // Replaces typed figures with the balances the accounts actually hold.
        $report = whSyncLiveEarnings(max(5, min(100, (int) ($input['limit'] ?? 25))));
        $total = array_sum(array_map(static fn($r) => (int) ($r['matched'] ?? 0), $report));
        whAudit('earner_sync', null, $total . ' account(s) synced from the live apps.');
        dashJson(['success' => true, 'message' => $total . ' account(s) synced from the live apps.', 'report' => $report]);
    }

    if ($op === 'import_csv') {
        // telegram_id,display_name,app_slug,points,waiz_cash
        $csv = (string) ($input['csv'] ?? '');
        if (trim($csv) === '') throw new DomainException('Paste some CSV first.');
        $apps = [];
        foreach (whRows('SELECT id, slug FROM wh_apps') as $a) $apps[(string) $a['slug']] = (int) $a['id'];

        $added = 0; $skipped = 0;
        foreach (preg_split('/\r\n|\r|\n/', $csv) as $lineNo => $line) {
            $line = trim($line);
            if ($line === '') continue;
            $cols = str_getcsv($line);
            if ($lineNo === 0 && stripos($cols[0] ?? '', 'telegram') !== false) continue;  // header
            if (count($cols) < 4) { $skipped++; continue; }
            [$tg, $name, $slug, $points] = $cols;
            $cash = (float) ($cols[4] ?? 0);
            $slug = strtolower(trim($slug));
            if (!isset($apps[$slug])) { $skipped++; continue; }
            $tg = trim($tg);
            $tg = ($tg !== '' && ctype_digit($tg)) ? $tg : null;
            try {
                $earnerId = 0;
                if ($tg !== null) {
                    $q = $db->prepare('SELECT id FROM wh_earners WHERE telegram_id = ?');
                    $q->execute([$tg]);
                    $earnerId = (int) ($q->fetchColumn() ?: 0);
                }
                if ($earnerId <= 0) {
                    $db->prepare('INSERT INTO wh_earners(telegram_id, display_name) VALUES(?,?)')
                       ->execute([$tg, mb_substr(trim($name) ?: 'earner', 0, 48)]);
                    $earnerId = (int) $db->lastInsertId();
                }
                $db->prepare('INSERT INTO wh_earnings_ledger(earner_id, app_id, points, waiz_cash, period_start, source)
                              VALUES(?,?,?,?,NULL,"manual")
                              ON DUPLICATE KEY UPDATE points=VALUES(points), waiz_cash=VALUES(waiz_cash)')
                   ->execute([$earnerId, $apps[$slug], max(0, (int) $points), max(0, $cash)]);
                $added++;
            } catch (Throwable $e) { $skipped++; error_log('Hub CSV row: ' . $e->getMessage()); }
        }
        whAudit('earner_import', null, $added . ' imported, ' . $skipped . ' skipped.');
        dashJson(['success' => true, 'message' => $added . ' row(s) imported' . ($skipped ? ', ' . $skipped . ' skipped' : '') . '.']);
    }

    /* --------------------------------------------------------- SETTINGS -- */
    if ($op === 'settings') {
        dashJson(['success' => true, 'settings' => whSettings(true),
                  'fx_age_hours' => round(whFxAgeHours(), 1),
                  'fx_count' => (int) $db->query('SELECT COUNT(*) FROM wh_fx_rates')->fetchColumn()]);
    }

    if ($op === 'save_settings') {
        $layoutKeys = array_keys(whCardLayoutOptions());
        $allowed = array_merge(['points_per_peso', 'waizcash_per_peso', 'rail_label', 'rail_rows', 'rail_period',
                    'max_stage_apps', 'show_local_currency', 'disclaimer', 'hero_kicker', 'stage_title'], $layoutKeys);
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $input)) continue;
            $value = trim((string) $input[$key]);
            // A zero rate would divide every earner's total by nothing.
            if (in_array($key, ['points_per_peso', 'waizcash_per_peso'], true) && (float) $value <= 0) {
                throw new DomainException('Conversion rates must be greater than zero.');
            }
            if ($key === 'rail_rows') $value = (string) max(1, min(6, (int) $value));
            if ($key === 'max_stage_apps') $value = (string) max(1, min(6, (int) $value));
            if ($key === 'rail_period') {
                $value = in_array($value, ['last_week', 'last_month', 'month', 'lifetime'], true) ? $value : 'last_week';
            }
            if ($key === 'show_local_currency') $value = $value === '1' ? '1' : '0';
            if (in_array($key, $layoutKeys, true)) $value = whCardPick($key, $value);
            if ($key === 'stage_title') $value = mb_substr(strip_tags($value), 0, 40);
            whSaveSetting($key, $value);
        }
        // Orbit Command design (2026-11-04, app/lib/orbit.php): every value validated; an emptied text field
        // returns to its default, an unacceptable link is refused with a clear message.
        $orbitLabels = ['orbit_creators_url' => 'Creators link', 'orbit_help_url' => 'Help link', 'hub_design' => 'Hub design',
                        'orbit_default_app' => 'First app', 'orbit_effects' => 'Effects', 'orbit_show_payouts' => 'Platform payouts'];
        foreach (array_keys(whOrbitRules()) as $key) {
            if (!array_key_exists($key, $input)) continue;
            $raw = trim((string) $input[$key]);
            $clean = whOrbitClean($key, $raw);
            if ($clean === null) {
                if ($raw === '' && whOrbitRules()[$key][0] !== 'choice') { whSaveSetting($key, ''); continue; }
                throw new DomainException(($orbitLabels[$key] ?? $key) . ': use a https://t.me/… or https://waizearn.com/… link, or one of the listed choices.');
            }
            whSaveSetting($key, $clean);
            // An operator's own Effects choice is final: the one-time move to "off" (whOrbitLiteDefault) never revisits it.
            if ($key === 'orbit_effects') whSaveSetting('orbit_effects_lite', '1');
        }        whAudit('settings_save', null, 'Hub settings updated.');
        dashJson(['success' => true, 'message' => 'Settings saved.']);
    }

    if ($op === 'refresh_fx') {
        $r = whRefreshFxRates();
        dashJson(['success' => $r['ok'], 'message' => $r['message']]);
    }

    /* ---------------------------------------------------------- OVERVIEW -- */
    if ($op === 'overview') {
        $perApp = whRows('SELECT a.slug, a.name, a.accent_hex,
                                 COUNT(l.id) AS launches,
                                 SUM(l.created_at >= NOW() - INTERVAL 7 DAY) AS week
                            FROM wh_apps a
                            LEFT JOIN wh_launch_log l ON l.app_id = a.id
                           GROUP BY a.id, a.slug, a.name, a.accent_hex
                           ORDER BY a.sort_order');
        // A 7-day series per app, for the inline sparkline.
        foreach ($perApp as &$row) {
            $series = array_fill(0, 7, 0);
            foreach (whRows('SELECT DATE(l.created_at) d, COUNT(*) c
                               FROM wh_launch_log l JOIN wh_apps a ON a.id = l.app_id
                              WHERE a.slug = ? AND l.created_at >= CURDATE() - INTERVAL 6 DAY
                              GROUP BY DATE(l.created_at)', [$row['slug']]) as $d) {
                $idx = 6 - (int) ((strtotime('today') - strtotime((string) $d['d'])) / 86400);
                if ($idx >= 0 && $idx < 7) $series[$idx] = (int) $d['c'];
            }
            $row['series'] = $series;
        }
        unset($row);

        dashJson(['success' => true,
            'apps' => $perApp,
            'earners' => (int) $db->query('SELECT COUNT(*) FROM wh_earners WHERE is_visible = 1')->fetchColumn(),
            'launches_total' => (int) $db->query('SELECT COUNT(*) FROM wh_launch_log')->fetchColumn(),
            'fx_age_hours' => round(whFxAgeHours(), 1),
            'audit' => whRows('SELECT actor, action, target, detail, created_at FROM wh_admin_log ORDER BY id DESC LIMIT 12'),
        ]);
    }

    /* ------------------------------------------------- LAYOUT SAFETY (§13.7) */
    if ($op === 'safety') {
        $apps = whActiveApps();
        $count = count($apps);
        $checks = [];

        $overlap = whAuditStage($count, 360, 380);
        $checks[] = ['ok' => !$overlap, 'label' => 'No two gems overlap',
                     'detail' => $overlap ? implode(' ', $overlap) : $count . ' apps arranged cleanly'];

        $resolved = whResolveStage($count, 360, 380);
        $checks[] = ['ok' => true, 'label' => 'Stage mode',
                     'detail' => $resolved['mode'] === 'rail'
                        ? 'Snap rail (past the ' . whSettingInt('max_stage_apps', 6) . '-app ceiling)'
                        : 'Constellation'];

        foreach ($apps as $a) {
            $ratio = whContrastRatio($a['accent'], '#06050F');
            if ($ratio < 4.5) {
                $checks[] = ['ok' => false, 'warn' => true,
                             'label' => $a['name'] . ' accent contrast',
                             'detail' => $ratio . ':1 against the page floor — below 4.5:1'];
            }
        }
        $longTagline = array_filter($apps, static fn($a) => $a['tagline'] !== null && mb_strlen($a['tagline']) > 60);
        $checks[] = ['ok' => !$longTagline, 'warn' => true, 'label' => 'Taglines within 60 characters',
                     'detail' => $longTagline ? count($longTagline) . ' over the cap' : 'All within the cap'];

        $activeButtons = (int) $db->query('SELECT COUNT(*) FROM wh_action_buttons WHERE is_active = 1')->fetchColumn();
        $checks[] = ['ok' => $activeButtons <= 2, 'warn' => true, 'label' => 'At most 2 buttons on screen',
                     'detail' => $activeButtons <= 2 ? $activeButtons . ' active'
                        : $activeButtons . ' active — ' . ($activeButtons - 2) . ' move into the More sheet'];

        dashJson(['success' => true, 'checks' => $checks, 'apps' => $count]);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Waiz hub admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That hub operation could not be completed.'], 500);
}
