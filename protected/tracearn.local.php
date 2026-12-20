<?php
// LOCAL DEVELOPMENT config for Tracearn. protected/ is denied by .htaccess.
return [
    'dsn'          => 'mysql:host=127.0.0.1;dbname=tracearn_db;charset=utf8mb4',
    'db_user'      => 'root',
    'db_pass'      => '',
    // @tracearn_bot (BotFather). Signs Mini App logins and powers the shared
    // bot tools: welcome card, commands, broadcast, share cards, DMs.
    'bot_token'    => '8863145853:AAGFV1hm14IhCIdV-gcakuKzFvy4Pbm5D5w',
    'bot_username' => 'tracearn_bot',
    'session_hours'=> 24,
];
