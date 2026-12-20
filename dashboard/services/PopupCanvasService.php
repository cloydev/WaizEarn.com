<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/popup-fx.php';

final class PopupCanvasService
{
    // Learnify retains its existing storage key so published designs are preserved.
    private const APPS = ['waizearn', 'hearnify', 'paldearn'];

    public static function all(): array
    {
        return ['waizearn' => self::get('waizearn'), 'hearnify' => self::get('hearnify'), 'paldearn'=>self::get('paldearn')];
    }

    public static function get(string $app): array
    {
        self::validateApp($app);
        if ($app === 'waizearn') return getAnnouncement() + ['available' => true];
        if ($app === 'paldearn') {
            require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
            return \PaldEarn\ProductService::announcement()+['available'=>true];
        }
        try {
            $db = getHearnifyDB();
            self::ensure($db);
            $row = $db->query('SELECT * FROM hf_popup_announcement WHERE id=1')->fetch(PDO::FETCH_ASSOC) ?: [];
            return [
                'available' => true,
                'enabled' => (int) ($row['enabled'] ?? 0) === 1,
                'title' => (string) ($row['title'] ?? ''),
                'layout_mobile' => waizSanitizeAnnouncementLayout($row['layout_mobile'] ?? []),
                'layout_desktop' => waizSanitizeAnnouncementLayout($row['layout_desktop'] ?? []),
                'fx' => waizSanitizePopupFx($row['fx'] ?? null),
                'updated_at' => $row['updated_at'] ?? null,
                'version' => !empty($row['updated_at']) ? (string) strtotime((string) $row['updated_at']) : '0',
            ];
        } catch (Throwable $e) {
            error_log('Popup canvas hearnify: ' . $e->getMessage());
            return ['available' => false, 'enabled' => false, 'title' => '', 'layout_mobile' => [], 'layout_desktop' => [], 'fx' => waizPopupFxDefaults(), 'version' => '0'];
        }
    }

    public static function save(string $app, array $input): array
    {
        self::validateApp($app);
        $enabled = !empty($input['enabled']);
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 160);
        $mobile = waizSanitizeAnnouncementLayout($input['layout_mobile'] ?? []);
        $desktop = waizSanitizeAnnouncementLayout($input['layout_desktop'] ?? []);
        // Popup Studio effects (2026-11-26): animations, modal effect, burst, close button — one set for both screens.
        $fx = waizSanitizePopupFx($input['fx'] ?? null);
        $fxJson = json_encode($fx, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($enabled && !$mobile && !$desktop) throw new DomainException('Add an element before enabling the popup.');
        if ($app === 'waizearn') return saveAnnouncement($enabled, $title, $mobile, $desktop, $fx);
        if ($app === 'paldearn') {
            require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
            waizPopupFxEnsureColumn(\PaldEarn\DB::get(), 'pe_announcement');
            \PaldEarn\DB::run('INSERT INTO pe_announcement(id,enabled,title,layout_mobile,layout_desktop,fx,updated_at) VALUES(1,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),title=VALUES(title),layout_mobile=VALUES(layout_mobile),layout_desktop=VALUES(layout_desktop),fx=VALUES(fx),updated_at=VALUES(updated_at)',[$enabled?1:0,$title,json_encode($mobile),json_encode($desktop),$fxJson]);
            return ['success'=>true,'message'=>'Pald Earn popup saved.']+self::get($app);
        }
        $db = getHearnifyDB();
        self::ensure($db);
        $db->prepare('INSERT INTO hf_popup_announcement(id,enabled,title,layout_mobile,layout_desktop,fx,updated_at)
            VALUES(1,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),title=VALUES(title),
            layout_mobile=VALUES(layout_mobile),layout_desktop=VALUES(layout_desktop),fx=VALUES(fx),updated_at=NOW()')
            ->execute([$enabled ? 1 : 0, $title, json_encode($mobile, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), json_encode($desktop, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $fxJson]);
        return ['success' => true, 'message' => 'Hearnify popup saved.'] + self::get($app);
    }

    private static function validateApp(string $app): void
    {
        if (!in_array($app, self::APPS, true)) throw new DomainException('Choose a supported popup application.');
    }

    private static function ensure(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS hf_popup_announcement(id TINYINT NOT NULL DEFAULT 1,enabled TINYINT(1) NOT NULL DEFAULT 0,title VARCHAR(160) NOT NULL DEFAULT '',layout_mobile LONGTEXT NULL,layout_desktop LONGTEXT NULL,updated_at DATETIME NULL,PRIMARY KEY(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("INSERT IGNORE INTO hf_popup_announcement(id,enabled,title,layout_mobile,layout_desktop,updated_at) VALUES(1,0,'','[]','[]',NOW())");
        waizPopupFxEnsureColumn($db, 'hf_popup_announcement');
    }
}
