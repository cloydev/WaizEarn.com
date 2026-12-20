<?php
declare(strict_types=1);

/**
 * Payout QR codes (2026-10-22).
 *
 * In every app a player can be paid to a wallet QR (GCash, Maya, TON, PayPal…)
 * instead of typing the account. The image the app sends is checked to be a
 * real PNG / JPEG / WebP of a sane size, stored under uploads/payout-qr/ with
 * an unguessable name, and the payout request keeps that path — so the Redeem
 * dashboard shows the QR the player saved instead of account details.
 *
 * Only paths of the exact shape this file writes are ever trusted back, so a
 * value read from a database row can never point anywhere else on disk.
 */

const WAIZ_PAYOUT_QR_DIR = 'uploads/payout-qr';
const WAIZ_PAYOUT_QR_MAX_BYTES = 2500000;
/** The text an app stores where the account would be, so lists, receipts and old screens read sensibly. */
const WAIZ_PAYOUT_QR_LABEL = 'QR code';

function waizPayoutQrRoot(): string
{
    return dirname(__DIR__);
}

/** True for a path this module wrote (app prefix, 32 hex characters, image extension). */
function waizPayoutQrValidPath(?string $path): bool
{
    return is_string($path) && (bool) preg_match('#^uploads/payout-qr/[a-z]{2,12}-[a-f0-9]{32}\.(png|jpg|webp)$#D', $path);
}

function waizPayoutQrExists(?string $path): bool
{
    return waizPayoutQrValidPath($path) && is_file(waizPayoutQrRoot() . '/' . $path);
}

/**
 * Store a QR the app sent as a data URL ("data:image/png;base64,…").
 *
 * @return array{path:string,hash:string,width:int,height:int}
 * @throws DomainException with a message the player can act on
 */
function waizPayoutQrStore(string $app, string $dataUrl): array
{
    $app = strtolower(preg_replace('/[^a-z]/i', '', $app) ?? '');
    if ($app === '' || strlen($app) > 12) $app = 'app';
    if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#D', trim($dataUrl), $m)) {
        throw new DomainException('Choose a PNG, JPG or WebP image of your QR code.');
    }
    $bytes = base64_decode(str_replace(["\r", "\n"], '', $m[2]), true);
    if ($bytes === false || $bytes === '') throw new DomainException('That QR image could not be read. Choose it again.');
    if (strlen($bytes) > WAIZ_PAYOUT_QR_MAX_BYTES) throw new DomainException('That QR image is too large. Use a screenshot under 2.5 MB.');

    // The bytes decide what the file is, never the name or the data-URL label.
    $info = @getimagesizefromstring($bytes);
    $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'];
    if (defined('IMAGETYPE_WEBP')) $types[IMAGETYPE_WEBP] = 'webp';
    if (!$info || !isset($types[$info[2]])) throw new DomainException('That file is not a PNG, JPG or WebP image.');
    [$w, $h] = $info;
    if ($w < 80 || $h < 80) throw new DomainException('That image is too small to scan. Use a clear screenshot of the QR.');
    if ($w > 6000 || $h > 6000) throw new DomainException('That image is too large. Use a screenshot of the QR.');
    if (function_exists('finfo_buffer')) {
        $mime = (string) @finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $bytes);
        if ($mime !== '' && !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new DomainException('That file is not a PNG, JPG or WebP image.');
        }
    }

    $dir = waizPayoutQrRoot() . '/' . WAIZ_PAYOUT_QR_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('PAYOUT_QR_STORAGE_UNAVAILABLE');
    }
    // An empty index keeps the folder from being listed, like the other upload folders.
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');

    $name = $app . '-' . bin2hex(random_bytes(16)) . '.' . $types[$info[2]];
    if (@file_put_contents($dir . '/' . $name, $bytes, LOCK_EX) !== strlen($bytes)) {
        @unlink($dir . '/' . $name);
        throw new RuntimeException('PAYOUT_QR_WRITE_FAILED');
    }
    return ['path' => WAIZ_PAYOUT_QR_DIR . '/' . $name, 'hash' => hash('sha256', $bytes), 'width' => (int) $w, 'height' => (int) $h];
}

/**
 * The stand-in account value a QR wallet stores where the typed account would
 * be: unique per image, so the existing "this account already belongs to
 * another player" checks keep working for QR wallets too.
 */
function waizPayoutQrMarker(string $hash): string
{
    return 'QR-' . substr(preg_replace('/[^a-f0-9]/', '', strtolower($hash)) ?? '', 0, 20);
}

function waizPayoutQrIsMarker(?string $account): bool
{
    return is_string($account) && (bool) preg_match('/^QR-[a-f0-9]{8,64}$/D', trim($account));
}

/** Site-absolute URL ("/waiz/uploads/…" locally, "/uploads/…" live) — right from any page of any app. */
function waizPayoutQrPublicUrl(?string $path): string
{
    if (!waizPayoutQrExists($path)) return '';
    if (!function_exists('waizSiteRootUrl') && is_file(waizPayoutQrRoot() . '/waiz-locale.php')) require_once waizPayoutQrRoot() . '/waiz-locale.php';
    $root = function_exists('waizSiteRootUrl') ? rtrim((string) waizSiteRootUrl(), '/') : '';
    return $root . '/' . $path;
}

/** URL for an <img>, from a page that knows how far it sits below the web root ('' at the root, '../' one level down). */
function waizPayoutQrUrl(?string $path, string $toRoot = '../'): string
{
    return waizPayoutQrExists($path) ? $toRoot . $path : '';
}

/**
 * Add the QR path column to one app table, once. DDL commits an open transaction
 * implicitly, so this does nothing inside one — call it before beginTransaction().
 */
function waizPayoutQrEnsureColumn(PDO $db, string $table, string $column = 'payout_qr'): bool
{
    static $ready = [];
    if (!preg_match('/^[a-z0-9_]{1,64}$/D', $table) || !preg_match('/^[a-z0-9_]{1,64}$/D', $column)) return false;
    $key = spl_object_id($db) . ':' . $table . '.' . $column;
    if (isset($ready[$key])) return true;
    try {
        $q = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $q->execute([$table, $column]);
        if (!$q->fetchColumn()) {
            if ($db->inTransaction()) return false;
            $t = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $t->execute([$table]);
            if (!$t->fetchColumn()) return false;
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` VARCHAR(190) NULL");
        }
        return $ready[$key] = true;
    } catch (Throwable $e) {
        error_log('payout qr column ' . $table . '.' . $column . ': ' . $e->getMessage());
        return false;
    }
}

/** Remove a stored QR, only one this module wrote. Callers keep any file a payout request still points at. */
function waizPayoutQrDiscard(?string $path): void
{
    if (waizPayoutQrValidPath($path)) @unlink(waizPayoutQrRoot() . '/' . $path);
}
