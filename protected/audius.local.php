<?php
/**
 * Audius developer app for Hearnify — SECRET. Server-only: protected/ is refused
 * over the web by .htaccess. Never copy these values into code, pages, logs or
 * chat. The bearer token can be rotated in Audius → Settings → Manage Your Apps.
 *
 * Redirect URIs registered on that app (only "Log in with Audius" uses them;
 * playing music and paying listening rewards need the key alone):
 *   https://waizearn.com/dashboard/api/hearnify/audius-callback.php
 *   http://localhost/waiz/dashboard/api/hearnify/audius-callback.php
 */
return [
    'api_key'      => '0xb706ef04d4d1ab3c1536ca95d9b3547b3e019a35',
    'bearer_token' => 'TGps0PHmgAD6c-MO3gk0PTxaZB012DIpFOB8DwXJcEo=',
    'app_name'     => 'Hearnify',
];
