<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — workflows around a page (2026-11-15):
 *   · scheduled publication (frozen candidate, lease-locked runner, idempotent, bounded retries, audit)
 *   · the apps.waizearn.com connection check (DNS + HTTPS + this app's own marker header)
 *   · sign-up form submissions and their admin inbox (validation, honeypot, origin check, rate limits, retention)
 *   · JSON export/import of pages and templates, CSV/link-list import, reusable sections
 * Loaded by store.php. Nothing here touches balances, rewards, ads or payouts.
 */

const WL_TZ = 'Asia/Manila';

/* ───────────────────────────── scheduled publication ───────────────────────────── */

/** "2026-11-20T18:00" (Manila, from the editor) → "2026-11-20 10:00:00" UTC, or '' when invalid. */
function wlManilaToUtc(string $local): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $local)) return '';
    $d = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $local, new DateTimeZone(WL_TZ));
    return $d ? $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : '';
}

function wlUtcToManila(string $utc): string
{
    if ($utc === '') return '';
    try { return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(WL_TZ))->format('Y-m-d\TH:i'); }
    catch (Throwable $e) { return ''; }
}

/** The page's publication waiting for its time, or null. */
function wlScheduled(int $pageId): ?array
{
    $q = wlDb()->prepare("SELECT id, page_id, kind, slug, draft_revision, summary, run_at, state, attempts, last_error, author, created_at FROM wl_jobs WHERE page_id = ? AND state IN ('pending','running') ORDER BY id DESC LIMIT 1");
    $q->execute([$pageId]);
    $j = $q->fetch(PDO::FETCH_ASSOC);
    return $j ? wlJobOut($j) : null;
}

function wlJobOut(array $j): array
{
    return ['id' => (int) $j['id'], 'pageId' => (int) $j['page_id'], 'kind' => (string) $j['kind'], 'slug' => (string) $j['slug'],
        'address' => wlRouteLabel((string) $j['kind'], (string) $j['slug']), 'revision' => (int) $j['draft_revision'], 'summary' => (string) $j['summary'],
        'runAt' => (string) $j['run_at'], 'runAtLocal' => wlUtcToManila((string) $j['run_at']), 'state' => (string) $j['state'],
        'attempts' => (int) $j['attempts'], 'error' => (string) ($j['last_error'] ?? ''), 'author' => (string) ($j['author'] ?? ''), 'createdAt' => (string) ($j['created_at'] ?? '')];
}

/** page_id => pending job (for the page list). */
function wlScheduledMap(): array
{
    $out = [];
    try {
        foreach (wlDb()->query("SELECT id, page_id, kind, slug, draft_revision, summary, run_at, state, attempts, last_error, author, created_at FROM wl_jobs WHERE state IN ('pending','running') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $j) $out[(int) $j['page_id']] = wlJobOut($j);
    } catch (Throwable $e) {}
    return $out;
}

/**
 * Schedule the draft revision the admin reviewed. The candidate is frozen now: later draft edits do not change what is
 * published at that time (the editor offers "Update scheduled content" or "Cancel"). One pending job per page.
 */
function wlScheduleCreate(int $id, int $expectedRev, string $kind, string $slug, string $summary, string $runAtLocal): array
{
    $page = wlPage($id);
    if (!$page) throw new DomainException('Page not found.');
    if ($page['state'] === 'trash' || $page['state'] === 'archived') throw new DomainException('Restore this page before scheduling it.');
    if ((int) $page['revision'] !== $expectedRev) throw new WlConflict((int) $page['revision'], $page['doc']);
    $runAt = wlManilaToUtc($runAtLocal);
    if ($runAt === '') throw new DomainException('Choose the date and time to publish.');
    if (strtotime($runAt . ' UTC') < time() + 60) throw new DomainException('Choose a time at least a minute from now (Manila time).');
    if (strtotime($runAt . ' UTC') > time() + 366 * 86400) throw new DomainException('Schedule within the next 12 months.');
    [$ok, $slug, $why] = wlRouteCheck($kind, $slug, $id);
    if (!$ok) throw new DomainException($why);
    $blockers = array_values(array_filter(wlCheckDoc($page['doc']), static fn($i) => $i['level'] === 'blocker'));
    if ($blockers) throw new DomainException('Fix these first: ' . implode(' · ', array_map(static fn($i) => $i['message'], array_slice($blockers, 0, 4))));
    $db = wlDb();
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE wl_jobs SET state = 'replaced', updated_at = ? WHERE page_id = ? AND state = 'pending'")->execute([wlNow(), $id]);
        $db->prepare('INSERT INTO wl_jobs (page_id, kind, slug, draft_revision, document, summary, run_at, state, attempts, idem, author, created_at, updated_at) VALUES (?,?,?,?,?,?,?,\'pending\',0,?,?,?,?)')
            ->execute([$id, $kind, $slug, $expectedRev, wlJson($page['doc']), wlStr($summary, 255), $runAt, 'job-' . bin2hex(random_bytes(12)), wlActor(), wlNow(), wlNow()]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    wlJobsMark();
    wlAudit($id, 'schedule.create', wlRouteLabel($kind, $slug) . ' at ' . $runAtLocal . ' Manila (rev ' . $expectedRev . ')');
    return wlScheduled($id) ?? [];
}

/** Replace the frozen candidate with the current draft (same time, same address). */
function wlScheduleUpdate(int $id, int $expectedRev): array
{
    $job = wlScheduled($id);
    if (!$job || $job['state'] !== 'pending') throw new DomainException('Nothing is scheduled for this page any more.');
    return wlScheduleCreate($id, $expectedRev, $job['kind'], $job['slug'], $job['summary'], $job['runAtLocal']);
}

function wlScheduleCancel(int $id): void
{
    $u = wlDb()->prepare("UPDATE wl_jobs SET state = 'cancelled', updated_at = ? WHERE page_id = ? AND state = 'pending'");
    $u->execute([wlNow(), $id]);
    if (!$u->rowCount()) throw new DomainException('Nothing is scheduled for this page (it may have just been published).');
    wlJobsMark();
    wlAudit($id, 'schedule.cancel');
}

/** Remember the earliest due time, so public requests can skip the runner with one cheap read. */
function wlJobsMark(): void
{
    try {
        $next = (string) (wlDb()->query("SELECT MIN(run_at) FROM wl_jobs WHERE state IN ('pending','running')")->fetchColumn() ?: '');
        wlMetaSet('next_job_at', $next);
    } catch (Throwable $e) { error_log('Link Studio jobs mark: ' . $e->getMessage()); }
}

/**
 * Publish what is due. Each job is claimed with a 2-minute lease (two runners never publish the same job), published
 * through the normal path with the job's own idempotency key (a crash after commit cannot make a second version),
 * then marked done. A refused publication (address taken, page trashed, blockers) fails with its reason; a server
 * error is retried twice, two minutes apart.
 */
function wlRunScheduled(int $max = 5): array
{
    wlSchema();
    $db = wlDb();
    if ($db->inTransaction()) return [];
    $now = wlNow();
    $q = $db->prepare("SELECT id FROM wl_jobs WHERE (state = 'pending' AND run_at <= ?) OR (state = 'running' AND lease_until < ?) ORDER BY run_at LIMIT " . max(1, min(20, $max)));
    $q->execute([$now, $now]);
    $results = [];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $jid) {
        $claim = $db->prepare("UPDATE wl_jobs SET state = 'running', lease_until = ?, attempts = attempts + 1, updated_at = ? WHERE id = ? AND ((state = 'pending' AND run_at <= ?) OR (state = 'running' AND lease_until < ?))");
        $claim->execute([gmdate('Y-m-d H:i:s', time() + 120), $now, (int) $jid, $now, $now]);
        if ($claim->rowCount() !== 1) continue;
        $j = $db->query('SELECT * FROM wl_jobs WHERE id = ' . (int) $jid)->fetch(PDO::FETCH_ASSOC);
        if (!$j) continue;
        $GLOBALS['wl_actor'] = mb_substr(($j['author'] ?: 'admin') . ' (scheduled)', 0, 80);
        try {
            $doc = json_decode((string) $j['document'], true);
            if (!is_array($doc)) throw new DomainException('The scheduled content could not be read.');
            $r = wlPublishDoc((int) $j['page_id'], $doc, (int) $j['draft_revision'], (string) $j['kind'], (string) $j['slug'], (string) $j['summary'] ?: 'Scheduled publication', (string) $j['idem'], false);
            $db->prepare("UPDATE wl_jobs SET state = 'done', version_id = ?, lease_until = NULL, last_error = '', updated_at = ? WHERE id = ?")->execute([(int) $r['versionId'], wlNow(), (int) $jid]);
            wlAudit((int) $j['page_id'], 'schedule.done', 'v' . $r['version'] . ' → ' . wlRouteLabel((string) $j['kind'], (string) $j['slug']));
            $results[] = ['job' => (int) $jid, 'ok' => true, 'version' => (int) $r['version']];
        } catch (DomainException $e) {
            $db->prepare("UPDATE wl_jobs SET state = 'failed', lease_until = NULL, last_error = ?, updated_at = ? WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 255), wlNow(), (int) $jid]);
            wlAudit((int) $j['page_id'], 'schedule.failed', $e->getMessage());
            $results[] = ['job' => (int) $jid, 'ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $final = (int) $j['attempts'] >= 3;
            $db->prepare("UPDATE wl_jobs SET state = ?, run_at = IF(? = 'pending', ?, run_at), lease_until = NULL, last_error = ?, updated_at = ? WHERE id = ?")
                ->execute([$final ? 'failed' : 'pending', $final ? 'failed' : 'pending', gmdate('Y-m-d H:i:s', time() + 120), mb_substr('Server error: ' . $e->getMessage(), 0, 255), wlNow(), (int) $jid]);
            error_log('Link Studio scheduled job ' . $jid . ': ' . $e->getMessage());
            if ($final) wlAudit((int) $j['page_id'], 'schedule.failed', 'gave up after 3 attempts');
            $results[] = ['job' => (int) $jid, 'ok' => false, 'error' => 'retry'];
        } finally {
            unset($GLOBALS['wl_actor']);
        }
    }
    wlJobsMark();
    return $results;
}

/** Request-triggered fallback (public pages, dashboard): runs due jobs at most once per 50 s, and only when one is due. */
function wlMaybeRunScheduled(): void
{
    try {
        $next = wlMeta('next_job_at');
        if ($next === null || $next === '' || $next > wlNow()) return;
        if (time() - (int) (wlMeta('jobs_ran_at') ?? '0') < 50) return;
        wlMetaSet('jobs_ran_at', (string) time());
        wlRunScheduled(2);
    } catch (Throwable $e) { error_log('Link Studio jobs: ' . $e->getMessage()); }
}

/* ───────────────────────────── connection check ───────────────────────────── */

/**
 * Is apps.waizearn.com answering with THIS app? DNS → HTTPS (certificate verified) → the X-Waiz-Link-Studio marker every
 * Link Studio response carries. Cached 10 minutes; "Check now" forces it. A failure never affects a published page.
 */
function wlHostCheck(bool $force = false): array
{
    $cached = json_decode((string) (wlMeta('host_check') ?? ''), true);
    if (!$force && is_array($cached) && time() - (int) ($cached['ts'] ?? 0) < 600) return $cached;
    $host = WL_APPS_HOST;
    $out = ['host' => $host, 'ts' => time(), 'at' => gmdate('c'), 'dns' => false, 'ips' => [], 'https' => false, 'marker' => false, 'status' => 0, 'state' => 'error', 'detail' => ''];
    $ips = @gethostbynamel($host) ?: [];
    $out['ips'] = array_slice($ips, 0, 4);
    $out['dns'] = (bool) $ips;
    if (!$ips) {
        $out['state'] = 'dns';
        $out['detail'] = $host . ' has no DNS address yet. In hPanel › Domains, add the subdomain "apps" (document root: public_html/apps).';
    } elseif (!function_exists('curl_init')) {
        $out['state'] = 'unknown';
        $out['detail'] = 'DNS is set (' . implode(', ', $out['ips']) . '). This server cannot make HTTPS checks (no cURL).';
    } else {
        $ch = curl_init('https://' . $host . '/?wl_check=1');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'WaizLinkStudio-ConnectionCheck/1.0',
            CURLOPT_HTTPHEADER => ['Accept: text/html'], CURLOPT_MAXFILESIZE => 2_000_000]);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $out['status'] = $code;
        if ($resp === false || $code === 0) {
            // 60 = local CA bundle missing (common on a Windows dev copy): the certificate could not be judged here.
            $out['state'] = $errno === 60 || $errno === 77 ? 'unknown' : 'tls';
            $out['detail'] = $errno === 60 || $errno === 77
                ? 'DNS is set (' . implode(', ', $out['ips']) . '). This computer cannot verify certificates (no CA bundle), so HTTPS was not judged here — the live server can.'
                : 'DNS is set, but HTTPS did not answer (' . mb_substr($err, 0, 120) . '). Enable SSL for ' . $host . ' in hPanel › Security › SSL.';
        } else {
            $out['https'] = true;
            $head = substr((string) $resp, 0, $hsize ?: 4096);
            $out['marker'] = (bool) preg_match('/^x-waiz-link-studio:\s*\S+/mi', $head);
            if ($out['marker']) { $out['state'] = 'ready'; $out['detail'] = 'Ready — ' . $host . ' answers over HTTPS with Link Studio (HTTP ' . $code . ').'; }
            else { $out['state'] = 'marker'; $out['detail'] = 'HTTPS works (HTTP ' . $code . '), but ' . $host . ' is not serving Link Studio yet. Point the subdomain\'s document root to public_html/apps and upload the apps folder.'; }
        }
    }
    wlMetaSet('host_check', wlJson($out));
    return $out;
}

/* ───────────────────────────── sign-up forms and the inbox ───────────────────────────── */

/** Hosts a public form may be posted from (Origin/Referer). */
function wlFormHostOk(string $url): bool
{
    $h = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($h === '') return false;
    if (in_array($h, [WL_APPS_HOST, 'www.' . WL_APPS_HOST, WL_MAIN_HOST, 'www.' . WL_MAIN_HOST], true)) return true;
    return wlIsLocal() && in_array($h, ['localhost', '127.0.0.1', '[::1]'], true);
}

/** The signed form token rendered into live pages: proves the form came from a page we served (12 h). */
function wlFormToken(int $pageId, string $blockId): string
{
    return wlSign('f' . $pageId . '-' . $blockId, 43200);
}

/**
 * A visitor's sign-up. Returns [httpCode, ok, message]. Duplicates answer like a first sign-up (no email probing).
 * Spam: honeypot field, signed page token, Origin/Referer check, 5 per hour per visitor-day key, 2,000 per page per day.
 */
function wlLeadSubmit(array $in, string $ip): array
{
    $thanks = 'Thank you — you are on the list.';
    if (trim((string) ($in['website'] ?? '')) !== '') return [200, true, $thanks];        // honeypot: bots, silently dropped
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if (!($origin !== '' ? wlFormHostOk($origin) : ($ref !== '' && wlFormHostOk($ref)))) return [403, false, 'Please open the page and try again.'];
    $pageId = (int) ($in['p'] ?? 0);
    $block = (string) ($in['b'] ?? '');
    if ($pageId <= 0 || !preg_match('/^[a-z][a-z0-9]{2,23}$/', $block)) return [400, false, 'This form is not available.'];
    if (wlVerify((string) ($in['t'] ?? '')) !== 'f' . $pageId . '-' . $block) return [400, false, 'This form expired. Reload the page and try again.'];
    $q = wlDb()->prepare("SELECT p.active_version_id, v.document FROM wl_pages p JOIN wl_versions v ON v.id = p.active_version_id JOIN wl_routes r ON r.page_id = p.id
        WHERE p.id = ? AND p.state = 'published' LIMIT 1");
    $q->execute([$pageId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) return [404, false, 'This page is not available any more.'];
    $doc = json_decode((string) $row['document'], true);
    $form = null;
    // wlWalk gives the parent's id; the visibility rule needs the parent block itself (a hidden/timed collection hides its form).
    $cols = [];
    foreach (is_array($doc) ? ($doc['blocks'] ?? []) : [] as $top) if (($top['type'] ?? '') === 'collection') $cols[(string) $top['id']] = $top;
    foreach (is_array($doc) ? wlWalk($doc) : [] as [$b, $pid]) {
        if (($b['id'] ?? '') === $block && ($b['type'] ?? '') === 'signup' && wlVisibleNow($b, $pid !== null ? ($cols[(string) $pid] ?? null) : null)) { $form = $b; break; }
    }
    if (!$form) return [404, false, 'This form is closed.'];
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    if (strlen($email) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return [422, false, 'Enter a valid email address.'];
    $name = $form['askName'] ? wlStr($in['name'] ?? '', 80) : '';
    if ($form['consent'] !== '' && (string) ($in['consent'] ?? '') !== '1') return [422, false, 'Tick the consent box to continue.'];
    $dayKey = hash_hmac('sha1', $ip . '|' . gmdate('Y-m-d'), wlSecret());
    $db = wlDb();
    $c = $db->prepare('SELECT COUNT(*) FROM wl_leads WHERE day_key = ? AND created_at >= ?');
    $c->execute([$dayKey, gmdate('Y-m-d H:i:s', time() - 3600)]);
    if ((int) $c->fetchColumn() >= 5) return [429, false, 'Too many sign-ups from this connection. Try again in an hour.'];
    $c = $db->prepare('SELECT COUNT(*) FROM wl_leads WHERE page_id = ? AND created_at >= ?');
    $c->execute([$pageId, gmdate('Y-m-d H:i:s', time() - 86400)]);
    if ((int) $c->fetchColumn() >= 2000) return [429, false, 'Sign-ups are paused for a moment. Please try again later.'];
    $locale = wlEnum($doc['settings']['locale'] ?? 'en', ['en', 'fil'], 'en');
    $db->prepare('INSERT INTO wl_leads (page_id, version_id, block, email, name, consent_text, locale, day_key, created_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id = id')
        ->execute([$pageId, (int) $row['active_version_id'], $block, $email, $name, mb_substr($form['consent'], 0, 240), $locale, $dayKey, wlNow()]);
    return [200, true, $form['success'] ?: $thanks];
}

function wlInboxRetention(): int { return max(7, min(1095, (int) (wlMeta('inbox_retention') ?? '365') ?: 365)); }

/** Remove submissions older than the retention period (run when an admin opens the inbox). */
function wlInboxPurge(): int
{
    $d = wlDb()->prepare('DELETE FROM wl_leads WHERE created_at < ?');
    $d->execute([gmdate('Y-m-d H:i:s', time() - wlInboxRetention() * 86400)]);
    return $d->rowCount();
}

function wlInbox(int $pageId = 0, int $limit = 1000): array
{
    $sql = 'SELECT l.id, l.page_id, p.name AS page_name, l.block, l.email, l.name, l.consent_text, l.locale, l.created_at FROM wl_leads l LEFT JOIN wl_pages p ON p.id = l.page_id'
        . ($pageId ? ' WHERE l.page_id = ' . $pageId : '') . ' ORDER BY l.id DESC LIMIT ' . max(1, min(5000, $limit));
    $rows = wlDb()->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $forms = [];
    foreach ($rows as &$r) {
        $pid = (int) $r['page_id'];
        if (!isset($forms[$pid])) {
            $forms[$pid] = [];
            $p = wlPage($pid);
            if ($p) foreach (wlWalk($p['doc']) as [$b]) if ($b['type'] === 'signup') $forms[$pid][$b['id']] = $b['title'] !== '' ? $b['title'] : 'Sign-up form';
        }
        $r['form'] = $forms[$pid][$r['block']] ?? 'Sign-up form (removed)';
    }
    return $rows;
}

/** CSV text (formula-safe cells) for the given rows. */
function wlInboxCsv(array $rows): string
{
    $cell = static function (string $v): string {
        if ($v !== '' && strpbrk($v[0], '=+-@') !== false) $v = "'" . $v;
        return '"' . str_replace('"', '""', $v) . '"';
    };
    $out = "\xEF\xBB\xBF" . implode(',', array_map($cell, ['Date (UTC)', 'Email', 'Name', 'Page', 'Form', 'Consent text', 'Language'])) . "\r\n";
    foreach ($rows as $r) $out .= implode(',', array_map($cell, [(string) $r['created_at'], (string) $r['email'], (string) $r['name'], (string) ($r['page_name'] ?? ''), (string) $r['form'], (string) $r['consent_text'], (string) $r['locale']])) . "\r\n";
    return $out;
}

/* ───────────────────────────── export / import ───────────────────────────── */

/** "upload:…" files a document uses (the export's asset manifest). */
function wlUploadRefs(array $doc): array
{
    preg_match_all('/"(upload:[A-Za-z0-9._-]{3,120})"/', wlJson($doc), $m);
    return array_values(array_unique($m[1] ?? []));
}

/** A portable copy: content and design only — no address, versions, insights, sign-ups or secrets. */
function wlExportPayload(string $kind, string $name, string $desc, array $doc): array
{
    $doc = wlNormalizeDoc($doc);
    $assets = [];
    foreach (wlUploadRefs($doc) as $ref) $assets[] = ['ref' => $ref, 'url' => wlRefUrl($ref)];
    return ['format' => 'waiz-link-studio', 'kind' => $kind, 'schemaVersion' => WL_SCHEMA_VERSION, 'name' => $name, 'description' => $desc,
        'exportedAt' => gmdate('c'), 'document' => $doc, 'assets' => $assets];
}

/** Validate an export file. Returns [name, description, doc (fresh ids), report lines]. Never overwrites anything. */
function wlImportPayload(mixed $raw): array
{
    if (is_string($raw)) {
        if (strlen($raw) > WL_MAX_DOC_BYTES + 262144) throw new DomainException('That file is larger than 2 MB.');
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw) || ($raw['format'] ?? '') !== 'waiz-link-studio' || !is_array($raw['document'] ?? null)) throw new DomainException('That is not a Link Studio export (a .json file made with Export).');
    $sv = (int) ($raw['schemaVersion'] ?? $raw['document']['schemaVersion'] ?? 0);
    if ($sv > WL_SCHEMA_VERSION) throw new DomainException('This file comes from a newer Link Studio (schema ' . $sv . '). Update this site first.');
    $doc = wlFreshIds(wlNormalizeDoc($raw['document']));
    $report = [];
    $n = count(wlWalk($doc));
    $report[] = $n . ' block(s) imported with new ids.';
    $missing = 0;
    foreach (wlUploadRefs($doc) as $ref) if (!wlAssetExists(substr($ref, 7))) $missing++;
    if ($missing) $report[] = $missing . ' uploaded image(s)/file(s) are not on this server — replace them before publishing.';
    $issues = wlCheckDoc($doc);
    $bl = count(array_filter($issues, static fn($i) => $i['level'] === 'blocker'));
    if ($bl) $report[] = $bl . ' item(s) need attention before publishing (shown in Rules).';
    return [wlStr($raw['name'] ?? '', 120), wlStr($raw['description'] ?? '', 255), $doc, $report];
}

/**
 * Pasted links or CSV rows → a page document: one section per "collection" value (in first-seen order), one link card per
 * row. Invalid addresses stay as cards without a destination (the editor marks them "Set destination").
 */
function wlDocFromLinks(array $rows, string $title): array
{
    $cols = [];
    $order = [];
    $bad = 0;
    foreach (array_slice($rows, 0, WL_MAX_BLOCKS - 10) as $i => $r) {
        if (!is_array($r)) continue;
        $t = wlStr($r['title'] ?? '', 120);
        $u = wlUrl($r['url'] ?? '');
        if ($t === '' && $u === '') continue;
        if ($u === '' && trim((string) ($r['url'] ?? '')) !== '') $bad++;
        $col = wlStr($r['collection'] ?? '', 60) ?: 'Links';
        if (!isset($cols[$col])) { $cols[$col] = []; $order[] = $col; }
        $vis = strtolower(trim((string) ($r['visible'] ?? '')));
        $img = wlUrl($r['image'] ?? '');
        $cols[$col][] = ['n' => is_numeric($r['order'] ?? null) ? (float) $r['order'] : $i + 1, 'card' => ['type' => 'card', 'preset' => 'link',
            'hidden' => in_array($vis, ['0', 'no', 'false', 'hidden', 'off'], true),
            'content' => ['title' => $t !== '' ? $t : preg_replace('~^https?://(www\.)?~', '', $u), 'subtitle' => wlStr($r['description'] ?? '', 240), 'image' => str_starts_with($img, 'https://') ? $img : ''],
            'action' => ['type' => 'link', 'url' => $u]]];
    }
    if (!$cols) throw new DomainException('No links found. Use one link per line (Title, https://…) or a CSV with title and url columns.');
    $blocks = [];
    foreach ($order as $col) {
        $list = $cols[$col];
        usort($list, static fn($a, $b) => $a['n'] <=> $b['n']);
        $blocks[] = ['type' => 'collection', 'title' => $col, 'layout' => 'list', 'children' => array_column($list, 'card')];
    }
    return [['profile' => ['title' => $title !== '' ? $title : 'Imported links', 'bio' => ''], 'theme' => ['preset' => 'cinematic'],
        'header' => ['layout' => 'classic', 'logo' => 'brand:waiz'], 'blocks' => $blocks], $bad];
}
