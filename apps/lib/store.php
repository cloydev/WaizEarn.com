<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — persistence: pages + drafts, immutable versions, templates, routes, assets, saved styles, stats.
 *
 * Rules that matter:
 *  · A page has ONE draft (wl_pages.document) guarded by a revision counter: a save names the revision it started from
 *    and fails with a conflict if someone else saved first — never a silent last-write-wins.
 *  · Publishing copies a validated, resolved snapshot into wl_versions (never edited again) inside one transaction that
 *    also claims the address. A retry with the same idempotency key returns the first result instead of a second version.
 *  · Templates are copied into pages with fresh ids: editing or deleting a template never changes a page.
 *  · Addresses: "apps" = apps.waizearn.com (one page), "path" = waizearn.com/<slug> (protected routes refused).
 */
require_once __DIR__ . '/seeds.php';

final class WlConflict extends RuntimeException
{
    public function __construct(public readonly int $revision, public readonly array $document) { parent::__construct('This page was saved somewhere else since you opened it.'); }
}

/* ───────────────────────────── install ───────────────────────────── */

/**
 * Idempotent. Seeds the three templates once (a deleted starter is never revived) and, on the very first run, creates
 * the main apps.waizearn.com page from Cinematic Hero and publishes it (the owner asked for the apps page itself).
 */
function wlInstall(bool $again = false): void
{
    static $done = false;
    if ($done && !$again) return;
    $done = true;
    wlSchema();
    if (wlMeta('seeded_templates') === null) {
        $db = wlDb();
        $ins = $db->prepare('INSERT IGNORE INTO wl_templates (seed_key, name, description, document, revision, state, created_at, updated_at) VALUES (?,?,?,?,1,?,?,?)');
        foreach (wlSeedTemplates() as $key => [$name, $desc, $doc]) $ins->execute([$key, $name, $desc, wlJson($doc), 'active', wlNow(), wlNow()]);
        wlMetaSet('seeded_templates', wlJson(['revision' => 3, 'at' => gmdate('c'), 'keys' => array_keys(wlSeedTemplates())]));
    }
    if (wlMeta('main_page') === null) {
        wlMetaSet('main_page', 'creating');
        try {
            $exists = wlDb()->query("SELECT page_id FROM wl_routes WHERE kind = 'apps' AND slug = ''")->fetchColumn();
            if (!$exists) {
                $doc = wlSeedTemplates()['cinematic-hero'][2];
                // Hide what nobody has supplied yet (Paldo, Facebook): the page goes live complete, and they appear in the
                // editor with "Set destination" for later.
                foreach ($doc['blocks'] as $bi => $col) foreach ($col['children'] ?? [] as $ki => $k) {
                    if (($k['action']['type'] ?? '') === 'link' && in_array($k['action']['dest'] ?? '', ['paldo', 'facebook'], true)) $doc['blocks'][$bi]['children'][$ki]['hidden'] = true;
                }
                $id = wlPageCreate('Waiz apps — main page', wlFreshIds($doc), 'cinematic-hero', 'Cinematic Hero');
                $page = wlPage($id);
                wlPublish($id, (int) $page['revision'], 'apps', '', 'First version (installed with Link Studio)', 'install-main-' . $id);
                wlMetaSet('main_page', (string) $id);
            } else wlMetaSet('main_page', (string) $exists);
        } catch (Throwable $e) {
            wlMetaSet('main_page', '');   // retried by an admin from Link Pages, never in a loop on public views
            error_log('Link Studio install: ' . $e->getMessage());
        }
    }
}

/* ───────────────────────────── pages ───────────────────────────── */

function wlPage(int $id): ?array
{
    $q = wlDb()->prepare('SELECT * FROM wl_pages WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    $r['doc'] = wlNormalizeDoc(json_decode((string) $r['document'], true));
    unset($r['document']);
    return $r;
}

function wlPageCreate(string $name, array $doc, string $templateKey = '', string $templateName = ''): int
{
    $doc = wlNormalizeDoc($doc);
    $json = wlJson($doc);
    if (strlen($json) > WL_MAX_DOC_BYTES) throw new DomainException('This page is larger than 2 MB. Remove some blocks.');
    wlDb()->prepare('INSERT INTO wl_pages (name, template_key, template_name, state, revision, document, created_by, updated_by, created_at, updated_at) VALUES (?,?,?,?,1,?,?,?,?,?)')
        ->execute([wlStr($name, 120) ?: 'Untitled page', $templateKey, $templateName, 'draft', $json, wlActor(), wlActor(), wlNow(), wlNow()]);
    $id = (int) wlDb()->lastInsertId();
    wlAudit($id, 'page.create', $templateName !== '' ? "from $templateName" : 'blank');
    return $id;
}

/**
 * Save the draft only if nobody saved since $expected. Returns the new revision and the canonical document (what the
 * server stored after normalizing — the editor adopts it).
 */
function wlPageSave(int $id, mixed $doc, int $expected, ?string $name = null): array
{
    $doc = wlNormalizeDoc($doc);
    $json = wlJson($doc);
    if (strlen($json) > WL_MAX_DOC_BYTES) throw new DomainException('This page is larger than 2 MB. Remove some blocks.');
    $db = wlDb();
    $sql = 'UPDATE wl_pages SET document = ?, revision = revision + 1, updated_by = ?, updated_at = ?' . ($name !== null ? ', name = ?' : '') . " WHERE id = ? AND revision = ? AND state <> 'trash'";
    $args = [$json, wlActor(), wlNow()];
    if ($name !== null) $args[] = wlStr($name, 120) ?: 'Untitled page';
    array_push($args, $id, $expected);
    $u = $db->prepare($sql);
    $u->execute($args);
    if ($u->rowCount() === 0) {
        $cur = wlPage($id);
        if (!$cur) throw new DomainException('This page no longer exists.');
        if ($cur['state'] === 'trash') throw new DomainException('This page is in the trash. Restore it to edit.');
        throw new WlConflict((int) $cur['revision'], $cur['doc']);
    }
    return ['revision' => $expected + 1, 'document' => $doc];
}

function wlPageList(): array
{
    $rows = wlDb()->query('SELECT p.id, p.name, p.template_name, p.state, p.revision, p.published_revision, p.active_version_id, p.updated_at, p.published_at, p.trashed_at, p.updated_by,
            p.document, r.kind, r.slug, v.version_no
        FROM wl_pages p LEFT JOIN wl_routes r ON r.page_id = p.id LEFT JOIN wl_versions v ON v.id = p.active_version_id
        ORDER BY (p.state = \'trash\'), p.updated_at DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $jobs = wlScheduledMap();
    foreach ($rows as &$r) {
        $r['address'] = $r['kind'] ? wlRouteLabel((string) $r['kind'], (string) $r['slug']) : '';
        $r['url'] = $r['kind'] ? wlRouteUrl((string) $r['kind'], (string) $r['slug']) : '';
        $r['liveUrl'] = $r['kind'] ? wlRouteUrl((string) $r['kind'], (string) $r['slug'], true) : '';
        $r['changes'] = $r['active_version_id'] && (int) $r['revision'] !== (int) $r['published_revision'];
        // What the manager shows next to the internal name: the public title, the look, the logo.
        $d = json_decode((string) $r['document'], true);
        $r['title'] = is_array($d) ? (string) ($d['profile']['title'] ?? '') : '';
        $r['preset'] = is_array($d) ? (string) ($d['theme']['preset'] ?? '') : '';
        $logo = is_array($d) ? (string) ($d['header']['logo'] ?? '') : '';
        $r['logo'] = $logo !== '' ? wlRefUrl($logo) : '';
        $r['scheduled'] = $jobs[(int) $r['id']] ?? null;
        unset($r['document']);
    }
    return $rows;
}

function wlPageDuplicate(int $id): int
{
    $p = wlPage($id);
    if (!$p) throw new DomainException('Page not found.');
    return wlPageCreate('Copy of ' . $p['name'], wlFreshIds($p['doc']), (string) $p['template_key'], (string) $p['template_name']);
}

function wlPageState(int $id, string $state): void
{
    $p = wlPage($id);
    if (!$p) throw new DomainException('Page not found.');
    if ($state === 'trash' || $state === 'archived') {
        if ($p['active_version_id'] && wlRouteOf($id)) throw new DomainException('Unpublish this page first — its address is live.');
        wlDb()->prepare('UPDATE wl_pages SET state = ?, trashed_at = ? WHERE id = ?')->execute([$state, $state === 'trash' ? wlNow() : null, $id]);
    } elseif ($state === 'restore') {
        wlDb()->prepare("UPDATE wl_pages SET state = IF(active_version_id IS NULL, 'draft', 'unpublished'), trashed_at = NULL WHERE id = ?")->execute([$id]);
    } else throw new DomainException('Unknown state.');
    wlAudit($id, 'page.' . $state);
}

/** Permanent delete (trash only, 30-day rule is advisory): versions and stats go with it. */
function wlPageDelete(int $id): void
{
    $p = wlPage($id);
    if (!$p || $p['state'] !== 'trash') throw new DomainException('Only a page in the trash can be deleted permanently.');
    $db = wlDb();
    $db->beginTransaction();
    try {
        foreach (['DELETE FROM wl_versions WHERE page_id = ?', 'DELETE FROM wl_routes WHERE page_id = ?', 'DELETE FROM wl_stats WHERE page_id = ?', 'DELETE FROM wl_jobs WHERE page_id = ?',
            'DELETE FROM wl_leads WHERE page_id = ?', 'DELETE FROM wl_pages WHERE id = ?'] as $sql) $db->prepare($sql)->execute([$id]);
        $db->prepare('DELETE FROM wl_meta WHERE k = ?')->execute(['route_pref:' . $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    wlAudit($id, 'page.delete', $p['name']);
}

/* ───────────────────────────── routes ───────────────────────────── */

/** Slugs a link page may never take: the site's own routes, files, folders, apps, portals and legacy Linktree pages. */
function wlReservedSlugs(): array
{
    $list = ['about', 'accessibility', 'account-tools', 'apps', 'cookies', 'help', 'how-it-works', 'payments', 'privacy', 'reviews', 'status', 'terms',
        'admin', 'administrator', 'dashboard', 'api', 'auth', 'login', 'logout', 'register', 'signup', 'signin', 'assets', 'uploads', 'images', 'audio',
        'favicon-io', 'app', 'learnify', 'hearnify', 'paldearn', 'promoters', 'tracearn', 'linktree', 'subdomain', 'shared', 'includes', 'protected',
        'storage', 'tools', 'waiz', 'well-known', 'robots', 'sitemap', 'index', 'www', 'mail', 'cpanel', 'webmail', 'ftp', 'wp-admin', 'wp-login',
        'agent', 'share', 'share-launch', 'review', 'get-code', 'exam', 'legal', 'contact', 'support', 'manifest', 'llms', 'favicon', 'cdn', 'static'];
    if (defined('WAIZ_ADMIN_URL_KEY')) $list[] = strtolower((string) WAIZ_ADMIN_URL_KEY);
    if (defined('WAIZ_AGENT_URL_KEY')) $list[] = strtolower((string) WAIZ_AGENT_URL_KEY);
    foreach (@scandir(WL_SITE_DIR) ?: [] as $e) {
        if ($e === '.' || $e === '..') continue;
        $list[] = strtolower((string) preg_replace('/\.[a-z0-9]+$/i', '', $e));
    }
    try {
        foreach (wlDb()->query('SELECT slug FROM linktree_pages')->fetchAll(PDO::FETCH_COLUMN) ?: [] as $s) $list[] = strtolower((string) $s);
    } catch (Throwable $e) {}
    return array_values(array_unique(array_filter($list)));
}

/** Can $pageId use this address? [ok, normalized slug, reason]. Advisory in the editor; re-checked inside publish. */
function wlRouteCheck(string $kind, string $slug, int $pageId): array
{
    if ($kind === 'apps') {
        $q = wlDb()->prepare("SELECT r.page_id, p.name FROM wl_routes r JOIN wl_pages p ON p.id = r.page_id WHERE r.kind = 'apps' AND r.slug = ''");
        $q->execute();
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if ($r && (int) $r['page_id'] !== $pageId) return [false, '', '“' . $r['name'] . '” is live on ' . WL_APPS_HOST . '. Unpublish it first (or publish this page to a path).'];
        return [true, '', 'Available'];
    }
    if ($kind !== 'path') return [false, '', 'Choose an address.'];
    $raw = (string) $slug;
    if ($raw !== strtolower($raw) || !preg_match('/^[a-z0-9](?:[a-z0-9-]{1,62}[a-z0-9])$/', $raw) || str_contains($raw, '--')) {
        return [false, '', 'Use 3–64 lowercase letters, digits and single hyphens (no spaces, dots or slashes).'];
    }
    if (in_array($raw, wlReservedSlugs(), true) || str_starts_with($raw, 'free50pesos') || preg_match('/^(admin|agent)\d+$/', $raw)) return [false, $raw, 'This path is reserved by the site. Choose another one.'];
    $q = wlDb()->prepare("SELECT r.page_id, p.name FROM wl_routes r JOIN wl_pages p ON p.id = r.page_id WHERE r.kind = 'path' AND r.slug = ?");
    $q->execute([$raw]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if ($r && (int) $r['page_id'] !== $pageId) return [false, $raw, 'Already used by “' . $r['name'] . '”.'];
    return [true, $raw, 'Available'];
}

function wlRouteOf(int $pageId): ?array
{
    $q = wlDb()->prepare('SELECT kind, slug FROM wl_routes WHERE page_id = ? LIMIT 1');
    $q->execute([$pageId]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/* ───────────────────────────── publication ───────────────────────────── */

/**
 * Publish the draft revision the admin reviewed. Validates (blockers stop it), snapshots, and atomically writes the
 * version + address + active pointer. Same $idem twice → the first result, not a second version.
 */
function wlPublish(int $id, int $expectedRev, string $kind, string $slug, string $summary, string $idem): array
{
    $page = wlPage($id);
    if (!$page) throw new DomainException('Page not found.');
    $out = wlPublishDoc($id, $page['doc'], $expectedRev, $kind, $slug, $summary, $idem, true);
    // A manual publication supersedes any publication still waiting for its time (prompt §13).
    if (!$out['repeated']) {
        $u = wlDb()->prepare("UPDATE wl_jobs SET state = 'superseded', updated_at = ? WHERE page_id = ? AND state = 'pending'");
        $u->execute([wlNow(), $id]);
        if ($u->rowCount()) wlAudit($id, 'schedule.superseded', 'by manual v' . $out['version']);
    }
    return $out;
}

/**
 * The one publication path (manual and scheduled). $doc is the draft content being published (the current draft, or the
 * frozen candidate of a scheduled job). With $checkRev the page's draft revision must still be $draftRev.
 */
function wlPublishDoc(int $id, array $doc, int $draftRev, string $kind, string $slug, string $summary, string $idem, bool $checkRev): array
{
    if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $idem)) throw new DomainException('Missing publish key. Reload and try again.');
    $db = wlDb();
    $q = $db->prepare('SELECT v.id, v.version_no FROM wl_versions v WHERE v.idem = ?');
    $q->execute([$idem]);
    if ($prev = $q->fetch(PDO::FETCH_ASSOC)) return ['version' => (int) $prev['version_no'], 'versionId' => (int) $prev['id'], 'repeated' => true] + wlRouteResult($id);
    $page = wlPage($id);
    if (!$page) throw new DomainException('Page not found.');
    if ($page['state'] === 'trash' || $page['state'] === 'archived') throw new DomainException('Restore this page before publishing it.');
    if ($checkRev && (int) $page['revision'] !== $draftRev) throw new WlConflict((int) $page['revision'], $page['doc']);
    [$ok, $slug, $why] = wlRouteCheck($kind, $slug, $id);
    if (!$ok) throw new DomainException($why);
    $doc = wlNormalizeDoc($doc);
    $catalog = wlCatalog();
    $blockers = array_values(array_filter(wlCheckDoc($doc, $catalog), static fn($i) => $i['level'] === 'blocker'));
    if ($blockers) throw new DomainException('Fix these first: ' . implode(' · ', array_map(static fn($i) => $i['message'], array_slice($blockers, 0, 4))));
    $snap = wlSnapshot($doc, $catalog);
    $json = wlJson($snap);
    $expectedRev = $draftRev;
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT revision FROM wl_pages WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $nowRev = (int) $lock->fetchColumn();
        if ($checkRev && $nowRev !== $expectedRev) throw new WlConflict((int) $page['revision'], $page['doc']);
        $no = (int) $db->query('SELECT COALESCE(MAX(version_no), 0) + 1 FROM wl_versions WHERE page_id = ' . $id)->fetchColumn();
        $db->prepare('INSERT INTO wl_versions (page_id, version_no, document, draft_revision, hash, summary, author, idem, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $no, $json, $expectedRev, sha1($json), wlStr($summary, 255), wlActor(), $idem, wlNow()]);
        $vid = (int) $db->lastInsertId();
        // One address per page: a changed address releases the old one in the same transaction.
        $db->prepare('DELETE FROM wl_routes WHERE page_id = ? AND NOT (kind = ? AND slug = ?)')->execute([$id, $kind, $slug]);
        $db->prepare('INSERT INTO wl_routes (kind, slug, page_id, created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE page_id = IF(page_id = VALUES(page_id), page_id, page_id)')
            ->execute([$kind, $slug, $id, wlNow()]);
        $owner = $db->prepare('SELECT page_id FROM wl_routes WHERE kind = ? AND slug = ?');
        $owner->execute([$kind, $slug]);
        if ((int) $owner->fetchColumn() !== $id) throw new DomainException('Another page took this address a moment ago. Choose another one.');
        $db->prepare("UPDATE wl_pages SET state = 'published', active_version_id = ?, published_revision = ?, published_at = ? WHERE id = ?")->execute([$vid, $expectedRev, wlNow(), $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    wlAudit($id, 'page.publish', "v$no → " . wlRouteLabel($kind, $slug));
    return ['version' => $no, 'versionId' => $vid, 'repeated' => false] + wlRouteResult($id);
}

function wlRouteResult(int $id): array
{
    $r = wlRouteOf($id);
    return $r ? ['address' => wlRouteLabel($r['kind'], $r['slug']), 'url' => wlRouteUrl($r['kind'], $r['slug']), 'liveUrl' => wlRouteUrl($r['kind'], $r['slug'], true)] : ['address' => '', 'url' => '', 'liveUrl' => ''];
}

/** Take the page off its address (the address then answers "not found"; versions are kept). */
function wlUnpublish(int $id): void
{
    $db = wlDb();
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM wl_routes WHERE page_id = ?')->execute([$id]);
        $db->prepare("UPDATE wl_pages SET state = 'unpublished' WHERE id = ? AND state = 'published'")->execute([$id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    wlAudit($id, 'page.unpublish');
}

function wlVersions(int $id): array
{
    $q = wlDb()->prepare('SELECT id, version_no, summary, author, created_at, hash, draft_revision FROM wl_versions WHERE page_id = ? ORDER BY version_no DESC LIMIT 60');
    $q->execute([$id]);
    return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function wlVersionDoc(int $pageId, int $versionId): ?array
{
    $q = wlDb()->prepare('SELECT document FROM wl_versions WHERE id = ? AND page_id = ?');
    $q->execute([$versionId, $pageId]);
    $j = $q->fetchColumn();
    return $j === false ? null : json_decode((string) $j, true);
}

/** Restore = a NEW draft revision copied from an old version (history is never rewritten). Routes are not touched. */
function wlRestoreVersion(int $id, int $versionId, int $expected): array
{
    $doc = wlVersionDoc($id, $versionId);
    if (!$doc) throw new DomainException('That version does not exist.');
    unset($doc['snapshotAt']);
    $out = wlPageSave($id, $doc, $expected);
    wlAudit($id, 'page.restore', 'from version id ' . $versionId);
    return $out;
}

/** The live document for an address: [doc, pageId, versionId, versionNo] or null. */
function wlLive(string $kind, string $slug): ?array
{
    try {
        $q = wlDb()->prepare("SELECT p.id, p.active_version_id, v.version_no, v.document FROM wl_routes r
            JOIN wl_pages p ON p.id = r.page_id AND p.state = 'published' JOIN wl_versions v ON v.id = p.active_version_id
            WHERE r.kind = ? AND r.slug = ? LIMIT 1");
        $q->execute([$kind, $slug]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Before the first install the tables do not exist yet: an unknown address is simply "not found".
        if (!str_contains($e->getMessage(), '42S02')) error_log('Link Studio live: ' . $e->getMessage());
        return null;
    }
    if (!$r) return null;
    $doc = json_decode((string) $r['document'], true);
    return is_array($doc) ? [$doc, (int) $r['id'], (int) $r['active_version_id'], (int) $r['version_no']] : null;
}

/* ───────────────────────────── templates ───────────────────────────── */

function wlTemplates(bool $trash = false): array
{
    $rows = wlDb()->query('SELECT id, seed_key, name, description, revision, state, updated_at, document FROM wl_templates WHERE state = ' . ($trash ? "'trash'" : "'active'") . ' ORDER BY seed_key IS NULL, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$r) { $d = json_decode((string) $r['document'], true); $r['preset'] = (string) ($d['theme']['preset'] ?? ''); unset($r['document']); }
    return $rows;
}

function wlTemplate(int $id): ?array
{
    $q = wlDb()->prepare('SELECT * FROM wl_templates WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    $r['doc'] = wlNormalizeDoc(json_decode((string) $r['document'], true));
    unset($r['document']);
    return $r;
}

function wlTemplateSave(?int $id, string $name, string $desc, array $doc, ?int $expected = null): array
{
    $doc = wlNormalizeDoc($doc);
    $json = wlJson($doc);
    if ($id === null) {
        wlDb()->prepare("INSERT INTO wl_templates (seed_key, name, description, document, revision, state, created_at, updated_at) VALUES (NULL,?,?,?,1,'active',?,?)")
            ->execute([wlStr($name, 120) ?: 'New template', wlStr($desc, 255), $json, wlNow(), wlNow()]);
        $nid = (int) wlDb()->lastInsertId();
        wlAudit(null, 'template.create', $name);
        return ['id' => $nid, 'revision' => 1, 'document' => $doc];
    }
    $u = wlDb()->prepare('UPDATE wl_templates SET name = ?, description = ?, document = ?, revision = revision + 1, updated_at = ? WHERE id = ?' . ($expected !== null ? ' AND revision = ?' : ''));
    $args = [wlStr($name, 120) ?: 'Template', wlStr($desc, 255), $json, wlNow(), $id];
    if ($expected !== null) $args[] = $expected;
    $u->execute($args);
    if ($u->rowCount() === 0) {
        $t = wlTemplate($id);
        if (!$t) throw new DomainException('Template not found.');
        throw new WlConflict((int) $t['revision'], $t['doc']);
    }
    return ['id' => $id, 'revision' => ($expected ?? 0) + 1, 'document' => $doc];
}

function wlTemplateState(int $id, string $state): void
{
    if (!in_array($state, ['active', 'trash'], true)) throw new DomainException('Unknown state.');
    wlDb()->prepare('UPDATE wl_templates SET state = ?, trashed_at = ? WHERE id = ?')->execute([$state, $state === 'trash' ? wlNow() : null, $id]);
    wlAudit(null, 'template.' . ($state === 'trash' ? 'trash' : 'restore'), (string) $id);
}

/** Which starters are missing or in the trash (what "Restore starter templates" would bring back, without overwriting). */
function wlStarterStatus(): array
{
    $have = [];
    foreach (wlDb()->query('SELECT seed_key, state, id FROM wl_templates WHERE seed_key IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $have[$r['seed_key']] = $r;
    $out = [];
    foreach (wlSeedTemplates() as $key => [$name]) $out[] = ['key' => $key, 'name' => $name, 'state' => $have[$key]['state'] ?? 'missing', 'id' => (int) ($have[$key]['id'] ?? 0)];
    return $out;
}

function wlRestoreStarters(): int
{
    $n = 0;
    foreach (wlStarterStatus() as $s) {
        if ($s['state'] === 'trash') { wlTemplateState($s['id'], 'active'); $n++; }
        elseif ($s['state'] === 'missing') {
            [$name, $desc, $doc] = wlSeedTemplates()[$s['key']];
            wlDb()->prepare("INSERT IGNORE INTO wl_templates (seed_key, name, description, document, revision, state, created_at, updated_at) VALUES (?,?,?,?,1,'active',?,?)")
                ->execute([$s['key'], $name, $desc, wlJson($doc), wlNow(), wlNow()]);
            $n++;
        }
    }
    if ($n) wlAudit(null, 'template.restore-starters', (string) $n);
    return $n;
}

/* ───────────────────────────── assets ───────────────────────────── */

function wlAssets(): array
{
    return wlDb()->query("SELECT id, path, name, mime, bytes, width, height, alt, kind, created_at FROM wl_assets WHERE state = 'active' ORDER BY id DESC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Store an uploaded image (re-encoded to WebP when GD is available, ≤ 1600 px, metadata dropped) or a PDF for downloads.
 * The content is inspected; the browser's name/type are never trusted. Files land in uploads/link-studio/ (no PHP runs there).
 */
function wlAssetUpload(array $f, string $alt = ''): array
{
    if ((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) throw new DomainException('The upload did not arrive. Try again.');
    $tmp = (string) $f['tmp_name'];
    $size = (int) filesize($tmp);
    if ($size <= 0 || $size > 10 * 1048576) throw new DomainException('Files can be up to 10 MB.');
    $dir = WL_SITE_DIR . '/uploads/link-studio';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('uploads/link-studio could not be created.');
    $name = wlStr(pathinfo((string) ($f['name'] ?? 'file'), PATHINFO_FILENAME), 100) ?: 'file';
    $head = (string) file_get_contents($tmp, false, null, 0, 8);
    if (str_starts_with($head, '%PDF-')) {
        $file = 'ls-' . bin2hex(random_bytes(8)) . '.pdf';
        if (!move_uploaded_file($tmp, "$dir/$file")) throw new RuntimeException('The file could not be saved.');
        wlDb()->prepare("INSERT INTO wl_assets (path, name, mime, bytes, width, height, alt, kind, state, created_at) VALUES (?,?,?,?,0,0,?,'file','active',?)")
            ->execute([$file, $name, 'application/pdf', $size, wlStr($alt, 200), wlNow()]);
        return ['ref' => "upload:$file", 'kind' => 'file', 'bytes' => $size, 'name' => $name];
    }
    $info = @getimagesize($tmp);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) throw new DomainException('Use a JPG, PNG, WebP or GIF image (or a PDF for downloads).');
    [$w, $h] = $info;
    if ($w * $h > 24000000) throw new DomainException('Images can be up to 24 megapixels.');
    $file = 'ls-' . bin2hex(random_bytes(8));
    $mime = (string) $info['mime'];
    if (function_exists('imagewebp') && $info[2] !== IMAGETYPE_GIF) {
        $src = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp), IMAGETYPE_PNG => @imagecreatefrompng($tmp), default => @imagecreatefromwebp($tmp) };
        if (!$src) throw new DomainException('That image could not be read.');
        $k = min(1, 1600 / max($w, $h));
        $nw = max(1, (int) round($w * $k)); $nh = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $file .= '.webp';
        if (!imagewebp($dst, "$dir/$file", 84)) throw new RuntimeException('The image could not be saved.');
        [$w, $h, $mime] = [$nw, $nh, 'image/webp'];
    } else {
        $file .= image_type_to_extension($info[2], true) === '.jpeg' ? '.jpg' : image_type_to_extension($info[2], true);
        if (!move_uploaded_file($tmp, "$dir/$file")) throw new RuntimeException('The image could not be saved.');
    }
    $bytes = (int) filesize("$dir/$file");
    wlDb()->prepare("INSERT INTO wl_assets (path, name, mime, bytes, width, height, alt, kind, state, created_at) VALUES (?,?,?,?,?,?,?,'image','active',?)")
        ->execute([$file, $name, $mime, $bytes, $w, $h, wlStr($alt, 200), wlNow()]);
    return ['ref' => "upload:$file", 'kind' => 'image', 'bytes' => $bytes, 'width' => $w, 'height' => $h, 'name' => $name];
}

/** Pages/versions/templates that still reference an upload (an asset in use is never archived). */
function wlAssetUsage(string $file): array
{
    $needle = 'upload:' . $file;
    $out = [];
    foreach ([['wl_pages', 'id, name', 'document', 'draft'], ['wl_versions', 'page_id AS id, CONCAT(\'version \', version_no) AS name', 'document', 'published'], ['wl_templates', 'id, name', 'document', 'template']] as [$t, $cols, $col, $kind]) {
        $q = wlDb()->prepare("SELECT $cols FROM $t WHERE LOCATE(?, $col) > 0 LIMIT 20");
        $q->execute([$needle]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $out[] = ['kind' => $kind, 'id' => (int) $r['id'], 'name' => (string) $r['name']];
    }
    return $out;
}

function wlAssetArchive(int $id): void
{
    $q = wlDb()->prepare('SELECT path FROM wl_assets WHERE id = ?');
    $q->execute([$id]);
    $file = (string) $q->fetchColumn();
    if ($file === '') throw new DomainException('File not found.');
    $use = wlAssetUsage($file);
    if ($use) throw new DomainException('Still used by: ' . implode(', ', array_unique(array_map(static fn($u) => $u['name'] . ' (' . $u['kind'] . ')', $use))) . '.');
    wlDb()->prepare("UPDATE wl_assets SET state = 'archived' WHERE id = ?")->execute([$id]);
}

/* ───────────────────────────── saved styles (themes / card styles) ───────────────────────────── */

function wlStyles(string $kind): array
{
    $q = wlDb()->prepare("SELECT id, name, tokens, updated_at FROM wl_styles WHERE kind = ? AND state = 'active' ORDER BY updated_at DESC");
    $q->execute([$kind]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$r) $r['tokens'] = json_decode((string) $r['tokens'], true) ?: [];
    return $rows;
}

/** A theme keeps theme/wallpaper/header/motion only; a card style keeps appearance only (never content or actions). */
function wlStyleSave(string $kind, string $name, array $tokens, ?int $id = null): int
{
    if ($kind === 'theme') {
        $d = wlNormalizeDoc(['theme' => $tokens['theme'] ?? [], 'wallpaper' => $tokens['wallpaper'] ?? [], 'header' => $tokens['header'] ?? [], 'motion' => $tokens['motion'] ?? []]);
        $header = $d['header']; unset($header['logo'], $header['logoAlt']);
        $clean = ['theme' => $d['theme'], 'wallpaper' => $d['wallpaper'], 'header' => $header, 'motion' => $d['motion']];
    } elseif ($kind === 'card') {
        $seen = [];
        $c = wlNormalizeCard(['appearance' => $tokens['appearance'] ?? []], 'style', false, ['start' => '', 'end' => ''], $seen);
        $clean = ['appearance' => $c['appearance']];
    } elseif ($kind === 'section') {
        // A reusable section: one block (usually a collection with its cards), stored as a blueprint and always
        // inserted as an independent copy with fresh ids.
        $blocks = wlNormalizeDoc(['blocks' => [is_array($tokens['block'] ?? null) ? $tokens['block'] : []]])['blocks'];
        if (!$blocks) throw new DomainException('Choose a block or section to save.');
        $clean = ['block' => $blocks[0]];
    } else throw new DomainException('Unknown style kind.');
    if ($id) {
        wlDb()->prepare("UPDATE wl_styles SET name = ?, tokens = ?, updated_at = ? WHERE id = ? AND kind = ?")->execute([wlStr($name, 120) ?: 'Style', wlJson($clean), wlNow(), $id, $kind]);
        return $id;
    }
    wlDb()->prepare("INSERT INTO wl_styles (kind, name, tokens, state, created_at, updated_at) VALUES (?,?,?,'active',?,?)")->execute([$kind, wlStr($name, 120) ?: 'Style', wlJson($clean), wlNow(), wlNow()]);
    return (int) wlDb()->lastInsertId();
}

/* ───────────────────────────── stats ───────────────────────────── */

const WL_STAT_KINDS = ['view', 'click', 'reveal', 'picker', 'details', 'media', 'copy', 'download', 'jump', 'share', 'view_change'];

function wlStatHit(int $pageId, string $kind, string $block = '', string $item = ''): void
{
    if (!in_array($kind, WL_STAT_KINDS, true)) return;
    wlDb()->prepare('INSERT INTO wl_stats (page_id, day, kind, block, item, n) VALUES (?,?,?,?,?,1) ON DUPLICATE KEY UPDATE n = n + 1')
        ->execute([$pageId, (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d'), $kind, mb_substr($block, 0, 24), mb_substr($item, 0, 40)]);
}

/** Totals for a page over N days: per kind, per day (views/clicks), top blocks/items by clicks. */
function wlStats(int $pageId, int $days): array
{
    $from = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->modify('-' . max(1, $days - 1) . ' days')->format('Y-m-d');
    $db = wlDb();
    $q = $db->prepare('SELECT kind, SUM(n) n FROM wl_stats WHERE page_id = ? AND day >= ? GROUP BY kind');
    $q->execute([$pageId, $from]);
    $totals = array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    $q = $db->prepare("SELECT day, SUM(IF(kind = 'view', n, 0)) views, SUM(IF(kind = 'click', n, 0)) clicks FROM wl_stats WHERE page_id = ? AND day >= ? GROUP BY day ORDER BY day");
    $q->execute([$pageId, $from]);
    $series = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $q = $db->prepare("SELECT block, item, SUM(n) n FROM wl_stats WHERE page_id = ? AND day >= ? AND kind = 'click' GROUP BY block, item ORDER BY n DESC LIMIT 12");
    $q->execute([$pageId, $from]);
    return ['totals' => $totals, 'series' => $series, 'top' => $q->fetchAll(PDO::FETCH_ASSOC) ?: [], 'from' => $from, 'days' => $days];
}

require_once __DIR__ . '/workflow.php';
