<?php
/**
 * ============================================================================
 *  WAIZ CUSTOM BACKGROUND AUDIO SYSTEM
 * ============================================================================
 * Users may upload ONE personal background-music file (mp3/ogg/wav/m4a). It
 * loops at 30% volume automatically when the app opens. A brand default track
 * (audio/ogg.ogg, admin-provided) plays for everyone who hasn't uploaded/chosen
 * their own or switched to Mute.
 *
 * Uploading a NEW file automatically deletes the user's previous one (only one
 * file is ever kept per user) — storage never grows unbounded. Admin can delete
 * any user's uploaded audio (e.g. inappropriate content) and that deletion
 * carries a one-time warning notice the user sees next time they open the app.
 */

function ensureAudioSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    if ($db->inTransaction()) return;
    $done = true;

    $db->exec("CREATE TABLE IF NOT EXISTS user_audio_uploads (
        user_id INT(11) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        original_name VARCHAR(160) DEFAULT NULL,
        title VARCHAR(120) DEFAULT NULL,
        size_bytes INT(11) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // 'default' | 'custom' | 'muted'. Persisted so the choice survives reloads
    // even before the uploaded-file row exists (e.g. user picks Mute first).
    ensureColumns($db, 'users', [
        'audio_pref' => "ALTER TABLE users ADD COLUMN audio_pref VARCHAR(10) NOT NULL DEFAULT 'default'",
        'audio_warning' => "ALTER TABLE users ADD COLUMN audio_warning TEXT DEFAULT NULL",
    ]);
}

function audioDefaultTrackUrl(): string {
    // Admin-provided brand default. Lives at the web ROOT (not app/uploads),
    // since it ships with the app rather than being user-generated content.
    //
    // IMPORTANT (iPhone): iOS Safari and Telegram's iOS WebView CANNOT decode
    // Ogg Vorbis, so an .ogg default is silent on every iPhone. We therefore
    // prefer an iPhone-compatible format when the operator provides one — just
    // drop audio/ogg.mp3 (or default.mp3 / audio/default.m4a …) next to the ogg
    // and it is served automatically, no code change needed. We fall back to the
    // ogg only as a last resort (fine for Android/desktop Chrome).
    // Was (basename(__DIR__) === 'app' ? parent : getcwd()) — the folder is
    // learnify/ now, so the check fell through to getcwd() and never found
    // audio/ogg.mp3: every iPhone got the silent .ogg.
    $root = waizWebRootDir();
    // Safari-friendly first (mp3/m4a/aac/wav), ogg last.
    $candidates = ['audio/ogg.mp3', 'audio/default.mp3', 'audio/ogg.m4a', 'audio/default.m4a',
                   'audio/ogg.aac', 'audio/ogg.wav', 'audio/ogg.ogg'];
    foreach ($candidates as $rel) {
        if (is_file($root . '/' . $rel)) {
            return waizAppPublicPath($rel);
        }
    }
    return waizAppPublicPath('audio/ogg.ogg');
}

function audioMaxBytes(): int {
    return 10 * 1024 * 1024; // 10MB — plenty for a compressed loop track
}

function audioAllowedMimes(): array {
    return [
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/ogg' => 'ogg',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/wave' => 'wav',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/m4a' => 'm4a',
    ];
}

// Save a new upload, deleting the user's previous one (if any) FIRST so
// exactly one file per user ever exists on disk.
function audioSaveUpload(int $userId, array $file, string $title = ''): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => 'Please log in first.'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'File too large (server limit).',
            UPLOAD_ERR_FORM_SIZE => 'File too large (form limit).',
            UPLOAD_ERR_PARTIAL => 'File only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file uploaded.',
        ];
        return ['ok' => false, 'msg' => $errors[$file['error'] ?? 0] ?? 'Upload error.'];
    }
    $mime = mime_content_type($file['tmp_name']);
    $allowed = audioAllowedMimes();
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'msg' => 'Invalid audio type. Allowed: MP3, OGG, WAV, M4A.'];
    }
    if ($file['size'] > audioMaxBytes()) {
        return ['ok' => false, 'msg' => 'File too large. Max ' . round(audioMaxBytes() / 1048576) . 'MB.'];
    }

    $db = getDB();
    ensureAudioSchema($db);
    audioDeleteCurrentFile($userId); // enforce "only one file ever" BEFORE saving the new one

    $ext = $allowed[$mime];
    $name = 'audio_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $publicDir = 'uploads/audio/';
    $filesystemDir = waizUploadFsPath($publicDir);   // web-root uploads/audio/, where it is served from
    if (!is_dir($filesystemDir)) mkdir($filesystemDir, 0775, true);
    $dest = rtrim($filesystemDir, "/\\") . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'msg' => 'Failed to save the audio file.'];
    }

    $title = trim($title) !== '' ? mb_substr(trim($title), 0, 120) : mb_substr((string) ($file['name'] ?? 'My Audio'), 0, 120);
    $db->prepare("
        INSERT INTO user_audio_uploads (user_id, file_path, original_name, title, size_bytes, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), original_name = VALUES(original_name),
            title = VALUES(title), size_bytes = VALUES(size_bytes), created_at = NOW()
    ")->execute([$userId, $publicDir . $name, mb_substr((string) ($file['name'] ?? ''), 0, 160), $title, (int) $file['size']]);
    $db->prepare("UPDATE users SET audio_pref = 'custom' WHERE id = ?")->execute([$userId]);

    return ['ok' => true, 'msg' => 'Audio uploaded!', 'state' => audioGetState($userId)];
}

function audioDeleteCurrentFile(int $userId): void {
    $db = getDB();
    ensureAudioSchema($db);
    $st = $db->prepare("SELECT file_path FROM user_audio_uploads WHERE user_id = ?");
    $st->execute([$userId]);
    $path = (string) ($st->fetchColumn() ?: '');
    if ($path !== '') {
        deleteUploadedFileIfExists($path);   // web root, plus the learnify/uploads/ spot older files landed in
    }
    $db->prepare("DELETE FROM user_audio_uploads WHERE user_id = ?")->execute([$userId]);
}

function audioUserRemove(int $userId): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => 'Please log in first.'];
    audioDeleteCurrentFile($userId);
    $db = getDB();
    ensureAudioSchema($db);
    // Falls back to the default track once their custom upload is gone.
    $db->prepare("UPDATE users SET audio_pref = 'default' WHERE id = ? AND audio_pref = 'custom'")->execute([$userId]);
    return ['ok' => true, 'msg' => 'Audio removed.', 'state' => audioGetState($userId)];
}

function audioSetPreference(int $userId, string $pref): array {
    $pref = in_array($pref, ['default', 'custom', 'muted'], true) ? $pref : 'default';
    $db = getDB();
    ensureAudioSchema($db);
    if ($pref === 'custom') {
        $st = $db->prepare("SELECT 1 FROM user_audio_uploads WHERE user_id = ?");
        $st->execute([$userId]);
        if (!$st->fetchColumn()) {
            return ['ok' => false, 'msg' => 'Upload an audio file first.'];
        }
    }
    $db->prepare("UPDATE users SET audio_pref = ? WHERE id = ?")->execute([$pref, $userId]);
    return ['ok' => true, 'state' => audioGetState($userId)];
}

function audioGetState(int $userId): array {
    $out = [
        'ok' => true,
        'pref' => 'default',
        'default_url' => audioDefaultTrackUrl(),
        'custom_url' => null,
        'custom_title' => null,
        'warning' => null,
    ];
    if ($userId <= 0) return $out;
    $db = getDB();
    ensureAudioSchema($db);
    $u = $db->prepare("SELECT audio_pref, audio_warning FROM users WHERE id = ?");
    $u->execute([$userId]);
    $row = $u->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $out['pref'] = in_array($row['audio_pref'], ['default', 'custom', 'muted'], true) ? $row['audio_pref'] : 'default';
        if (!empty($row['audio_warning'])) {
            $out['warning'] = (string) $row['audio_warning'];
            // One-time: clear it once delivered, so it never repeats.
            $db->prepare("UPDATE users SET audio_warning = NULL WHERE id = ?")->execute([$userId]);
        }
    }
    $st = $db->prepare("SELECT file_path, title FROM user_audio_uploads WHERE user_id = ?");
    $st->execute([$userId]);
    $custom = $st->fetch(PDO::FETCH_ASSOC);
    if ($custom) {
        $out['custom_url'] = waizAppPublicPath((string) $custom['file_path']);
        $out['custom_title'] = (string) ($custom['title'] ?? 'My Audio');
    } elseif ($out['pref'] === 'custom') {
        $out['pref'] = 'default'; // self-heal: file gone (e.g. admin-deleted) but pref stuck
    }
    return $out;
}

// ===== ADMIN MODERATION (called from the root dashboard.php, same DB) =====
function adminListUserAudioUploads(): array {
    $db = getDB();
    ensureAudioSchema($db);
    $rows = $db->query("
        SELECT a.user_id, a.file_path, a.original_name, a.title, a.size_bytes, a.created_at, u.username, u.user_code
        FROM user_audio_uploads a
        JOIN users u ON u.id = a.user_id
        ORDER BY a.created_at DESC
        LIMIT 200
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$r) {
        $r['url'] = waizAppPublicPath((string) $r['file_path']);
        $r['size_kb'] = round(((int) $r['size_bytes']) / 1024, 1);
    }
    unset($r);
    return $rows;
}

function adminDeleteUserAudio(int $userId, string $warningMessage = ''): array {
    if ($userId <= 0) return ['success' => false, 'message' => 'Invalid user.'];
    audioDeleteCurrentFile($userId);
    $db = getDB();
    ensureAudioSchema($db);
    $warningMessage = trim($warningMessage);
    $db->prepare("UPDATE users SET audio_pref = 'default', audio_warning = ? WHERE id = ? AND audio_pref = 'custom'")
       ->execute([$warningMessage !== '' ? mb_substr($warningMessage, 0, 500) : 'Your uploaded audio was removed by an admin for violating our content guidelines.', $userId]);
    return ['success' => true, 'message' => 'Audio removed and the user was notified.'];
}
