<?php /* Weekly-exam cross-page notice. The old device-clock popup is replaced by
   the shared, server-synced, join-aware pinned countdown banner (no auto-redirect).
   Included by quiz.php / get_code.php / get_brainpass.php (paths relative to app/). */ ?>
<script src="assets/js/waiz-exam-banner.js?v=<?= urlencode((string) (@filemtime(__DIR__ . '/../assets/js/waiz-exam-banner.js') ?: time())) ?>" defer></script>
