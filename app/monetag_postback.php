<?php
// Legacy path kept alive: Monetag was configured with /app/monetag_postback.php
// before the mini app moved to /learnify/. Forwards to the real handler.
require __DIR__ . '/../learnify/monetag_postback.php';
