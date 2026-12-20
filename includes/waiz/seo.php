<?php
declare(strict_types=1);

/** Public search metadata. Never derive production URLs from proxy/Host headers. */
function waizSearchUrl(string $path = ''): string
{
    return 'https://waizearn.com/' . waizCleanPath(ltrim($path, '/'));
}

/**
 * Public pages answer at clean addresses (2026-11-14): about.php → about, apps.php?app=x → apps?app=x and
 * index.php → the bare home page. The root .htaccess maps them back to the files and sends old .php links on.
 */
function waizCleanPath(string $path): string
{
    return (string) preg_replace_callback(
        '~^(index|about|accessibility|apps|cookies|help|how-it-works|payments|privacy|reviews|status|terms)\.php(?=$|[?#])~',
        static fn(array $m): string => $m[1] === 'index' ? '' : $m[1],
        $path
    );
}

function waizSearchHeaders(bool $index = true): void
{
    $index = $index && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
        && (http_response_code() === false || http_response_code() === 200);
    header('X-Robots-Tag: ' . ($index
        ? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'
        : 'noindex, follow'), true);
}

/** Curated public descriptions; availability and launch links come from the registry. */
function waizSearchCatalog(): array
{
    return [
        'learnify' => [
            'summary' => 'Answer quizzes and complete learning activities with Learnify, a Waiz Earn app on Telegram.',
            'category' => 'EducationalApplication',
            'intro' => 'Learnify brings quizzes and learning activities into Telegram. Choose an available activity, answer questions and track your progress inside the app.',
            'features' => ['Answer quiz questions and explore learning activities.', 'Complete available missions and check your progress.', 'Review the rewards and requirements shown inside Learnify.'],
        ],
        'hearnify' => [
            'summary' => 'Discover Hearnify, the Waiz Earn music app on Telegram. Listen to music and complete supported listening activities.',
            'category' => 'EntertainmentApplication',
            'intro' => 'Hearnify is the music and listening app in the Waiz Earn ecosystem. Open it in Telegram to explore music and take part in the listening activities currently available.',
            'features' => ['Explore music inside the Telegram app.', 'Take part in supported listening activities.', 'Check your listening progress and available rewards in Hearnify.'],
        ],
        'paldearn' => [
            'summary' => 'Explore PaldEarn by Waiz Earn: games and missions on Telegram. Check current availability and open the official app.',
            'category' => 'GameApplication',
            'intro' => 'PaldEarn is the games and missions app in the Waiz Earn ecosystem. Play available games, work through missions and follow your progress within Telegram.',
            'features' => ['Play the games currently available in PaldEarn.', 'Complete missions and follow your progress.', 'Read the requirements for each available reward inside the app.'],
        ],
        'tracearn' => [
            'summary' => 'Explore Tracearn by Waiz Earn: route challenges and activities on Telegram.',
            'category' => 'GameApplication',
            'intro' => 'Tracearn brings route challenges to the Waiz Earn ecosystem. Open the app in Telegram to explore the available routes and activities.',
            'features' => ['Explore available route challenges.', 'Complete activities and track your progress.', 'Check the current reward requirements inside Tracearn.'],
        ],
    ];
}

/** Keep unpublished apps out of search; temporary maintenance keeps its information page. */
function waizSearchApps(array $apps): array
{
    $catalog = waizSearchCatalog();
    return array_values(array_filter($apps, static fn(array $app): bool =>
        isset($catalog[$app['slug'] ?? '']) && in_array($app['status'] ?? '', ['active', 'maintenance'], true)
    ));
}

function waizSearchAppPath(string $slug): string
{
    return 'apps?app=' . rawurlencode($slug);
}

function waizSearchJson(array $data): string
{
    return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PRETTY_PRINT);
}
