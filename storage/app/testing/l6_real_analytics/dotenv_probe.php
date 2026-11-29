<?php

/** Diagnostic sans valeur : combien de caracteres le parseur Dotenv voit-il ? */

require __DIR__.'/../../../../vendor/autoload.php';

$root = dirname(__DIR__, 4);
$parsed = Dotenv\Dotenv::createArrayBacked($root)->load();
$keys = [
    'APP_NAME', 'DB_DATABASE',
    'YOUTUBE_ANALYTICS_FR_PROJECT_ID', 'YOUTUBE_ANALYTICS_FR_CLIENT_ID', 'YOUTUBE_ANALYTICS_FR_CLIENT_SECRET',
    'YOUTUBE_ANALYTICS_AR_PROJECT_ID', 'YOUTUBE_ANALYTICS_AR_CLIENT_ID', 'YOUTUBE_ANALYTICS_AR_CLIENT_SECRET',
];
foreach ($keys as $key) {
    $value = $parsed[$key] ?? null;
    printf("%-42s present=%s length=%d\n", $key, array_key_exists($key, $parsed) ? 'YES' : 'NO', is_string($value) ? strlen($value) : 0);
}
