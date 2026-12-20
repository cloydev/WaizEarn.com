<?php
declare(strict_types=1);

final class WaizEngagementService
{
    public static function snapshot(): array
    {
        $db = getDB();
        ensureNotifPostsSchema($db);
        $posts = $db->query('SELECT id,title,description,image,active,created_at,updated_at FROM notif_posts ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return [
            'posts' => array_map([self::class, 'normalizePost'], $posts),
            'hero' => getHeroObjectStyle(),
            'shapes' => waizHeroObjectShapes(),
        ];
    }

    public static function savePost(array $input, ?array $file): array
    {
        $db = getDB();
        ensureNotifPostsSchema($db);
        $id = max(0, (int) ($input['id'] ?? 0));
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 120);
        $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 2000);
        $active = !array_key_exists('active', $input) || !empty($input['active']);
        if ($title === '') throw new DomainException('Enter a notification title.');

        $existing = null;
        if ($id > 0) {
            $stmt = $db->prepare('SELECT * FROM notif_posts WHERE id=? LIMIT 1');
            $stmt->execute([$id]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$existing) throw new DomainException('Notification post not found.');
        }

        $image = (string) ($existing['image'] ?? '');
        $oldImage = $image;
        if ($file && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = saveUploadedImage($file, 'uploads/notifposts/', 'notif');
            if (empty($upload['ok'])) throw new DomainException((string) ($upload['msg'] ?? 'The image upload failed.'));
            $image = (string) $upload['path'];
        }
        if ($image === '') throw new DomainException('Choose an image for the notification card.');

        if ($id > 0) {
            $db->prepare('UPDATE notif_posts SET title=?,description=?,image=?,active=? WHERE id=?')->execute([$title, $description, $image, $active ? 1 : 0, $id]);
        } else {
            $db->prepare('INSERT INTO notif_posts(title,description,image,active,created_at) VALUES(?,?,?,?,NOW())')->execute([$title, $description, $image, $active ? 1 : 0]);
            $id = (int) $db->lastInsertId();
        }
        if ($oldImage !== '' && $oldImage !== $image) self::removeManagedImage($oldImage);
        self::audit($existing ? 'notification_post_updated' : 'notification_post_published', 'notif_posts', (string) $id, $title);
        return ['success' => true, 'message' => $existing ? 'Notification post updated.' : 'Notification post published. The bell dot is now active for users.', 'post' => self::findPost($db, $id)];
    }

    public static function togglePost(int $id, bool $active): array
    {
        if ($id < 1) throw new DomainException('Choose a valid notification post.');
        $db = getDB();
        ensureNotifPostsSchema($db);
        $stmt = $db->prepare('UPDATE notif_posts SET active=? WHERE id=?');
        $stmt->execute([$active ? 1 : 0, $id]);
        if ($stmt->rowCount() < 1 && !self::findPost($db, $id)) throw new DomainException('Notification post not found.');
        self::audit('notification_post_visibility', 'notif_posts', (string) $id, $active ? 'Shown' : 'Hidden');
        return ['success' => true, 'message' => $active ? 'Notification is visible.' : 'Notification is hidden.'];
    }

    public static function deletePost(int $id): array
    {
        if ($id < 1) throw new DomainException('Choose a valid notification post.');
        $db = getDB();
        ensureNotifPostsSchema($db);
        $stmt = $db->prepare('SELECT image,title FROM notif_posts WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$post) throw new DomainException('Notification post not found.');
        $db->prepare('DELETE FROM notif_posts WHERE id=?')->execute([$id]);
        self::removeManagedImage((string) ($post['image'] ?? ''));
        self::audit('notification_post_deleted', 'notif_posts', (string) $id, (string) ($post['title'] ?? ''));
        return ['success' => true, 'message' => 'Notification post deleted.'];
    }

    public static function saveHero(array $input): array
    {
        $style = waizSanitizeHeroObjectStyle([
            'enabled' => $input['enabled'] ?? 0,
            'shape' => $input['shape'] ?? '',
            'color_core' => $input['color_core'] ?? '',
            'color_accent' => $input['color_accent'] ?? '',
            'color_particles' => $input['color_particles'] ?? '',
            'wireframe' => $input['wireframe'] ?? 0,
            'particles' => $input['particles'] ?? 0,
            'ring' => $input['ring'] ?? 0,
            'logo' => $input['logo'] ?? 0,
        ]);
        if (!saveRewardSetting('hero_object', $style)) throw new RuntimeException('The object design could not be saved.');
        self::audit('home_object_saved', 'waiz_reward_settings', 'hero_object', json_encode($style, JSON_UNESCAPED_SLASHES));
        return ['success' => true, 'message' => 'Home object published to Learnify.', 'style' => $style];
    }

    private static function findPost(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare('SELECT id,title,description,image,active,created_at,updated_at FROM notif_posts WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::normalizePost($row) : null;
    }

    private static function normalizePost(array $row): array
    {
        $image = trim((string) ($row['image'] ?? ''));
        $url = $image !== '' && !preg_match('~^(?:https?:)?//|^/~i', $image) ? '/' . ltrim($image, '/') : $image;
        return ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'description' => (string) ($row['description'] ?? ''), 'image' => $image, 'image_url' => $url, 'active' => (int) ($row['active'] ?? 0) === 1, 'created_at' => (string) ($row['created_at'] ?? ''), 'updated_at' => $row['updated_at'] ?? null];
    }

    private static function removeManagedImage(string $image): void
    {
        $relative = ltrim($image, '/');
        if (!preg_match('~^uploads/notifposts/[A-Za-z0-9._-]+$~', $relative)) return;
        $file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (is_file($file)) @unlink($file);
    }

    private static function audit(string $action, string $entity, string $id, string $detail): void
    {
        if (!function_exists('logDashboardActivity')) return;
        try { logDashboardActivity($action, $entity, $id, $detail); } catch (Throwable) {}
    }
}
