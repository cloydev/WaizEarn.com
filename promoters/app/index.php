<?php
declare(strict_types=1);
/**
 * Waiz Earn Promoters — the member Mini App (rebuilt 2026-11-19). The page, its policy and boot data come from
 * promoters/src/Api.php (Shell); the screens are promoters/ui/app.js and every member action goes through ../api/.
 */
require dirname(__DIR__) . '/bootstrap.php';
\Waiz\Promoters\App\Schema::ensure();
\Waiz\Promoters\App\Shell::render('../api/index.php');
