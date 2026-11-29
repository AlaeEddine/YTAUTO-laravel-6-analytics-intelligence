<?php

/** Presence/longueur uniquement : aucune valeur de secret n'est imprimee. */

require __DIR__.'/../../../../vendor/autoload.php';
$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$keys = [
    'YOUTUBE_ANALYTICS_FR_PROJECT_ID', 'YOUTUBE_ANALYTICS_FR_CLIENT_ID', 'YOUTUBE_ANALYTICS_FR_CLIENT_SECRET',
    'YOUTUBE_ANALYTICS_AR_PROJECT_ID', 'YOUTUBE_ANALYTICS_AR_CLIENT_ID', 'YOUTUBE_ANALYTICS_AR_CLIENT_SECRET',
];

$result = ['environment' => app()->environment(), 'env_file' => base_path('.env'), 'keys' => []];
foreach ($keys as $key) {
    $raw = env($key);
    $result['keys'][$key] = [
        'env_helper_non_empty' => ! empty($raw),
        'env_helper_length' => is_string($raw) ? strlen($raw) : 0,
        'getenv_non_empty' => ! empty(getenv($key)),
        'server_key_present' => array_key_exists($key, $_SERVER),
        'env_key_present' => array_key_exists($key, $_ENV),
        'config_non_empty' => ! empty(config('ytauto.google_projects.'.strtolower(str_contains($key, '_FR_') ? 'fr' : 'ar').'.'
            .(str_ends_with($key, 'PROJECT_ID') ? 'project_id' : (str_ends_with($key, 'CLIENT_ID') ? 'client_id' : 'client_secret')))),
    ];
}
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
