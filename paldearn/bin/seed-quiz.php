<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/bootstrap.php';
\PaldEarn\QuizCatalog::seed(\PaldEarn\DB::get());
