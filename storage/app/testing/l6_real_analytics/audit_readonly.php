<?php

/**
 * Diagnostic LECTURE SEULE pour la phase 3.
 * N'imprime aucun secret : seules des metadonnees structurelles sont selectionnees.
 */

require __DIR__.'/../../../../vendor/autoload.php';

$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$out = [];
$out['database'] = DB::connection()->getDatabaseName();
$out['timestamp'] = now()->toIso8601String();

$out['google_projects_presence'] = [];
foreach (['fr', 'ar'] as $code) {
    $conf = config('ytauto.google_projects.'.$code);
    $out['google_projects_presence'][$code] = [
        'project_id' => $conf['project_id'] ?: null,
        'client_id_set' => ! empty($conf['client_id']),
        'client_secret_set' => ! empty($conf['client_secret']),
        'channel_code' => $conf['channel_code'],
    ];
}

if (Schema::hasTable('l4_channels')) {
    $out['l4_channels'] = DB::table('l4_channels')
        ->select('id', 'code', 'label', 'youtube_channel_id', 'is_active')
        ->orderBy('code')->get()->all();
} else {
    $out['l4_channels'] = 'TABLE_ABSENTE';
}

if (Schema::hasTable('l4_uploads')) {
    $out['l4_uploads_by_channel_status'] = DB::table('l4_uploads')
        ->select('channel_id', 'status', DB::raw('COUNT(*) AS total'))
        ->groupBy('channel_id', 'status')->orderBy('channel_id')->get()->all();
} else {
    $out['l4_uploads_by_channel_status'] = 'TABLE_ABSENTE';
}

if (Schema::hasTable('l6_channel_connections')) {
    $out['l6_connections'] = DB::table('l6_channel_connections')
        ->select('channel_code', 'google_project_id', 'youtube_channel_id', 'status',
            'scopes_granted', 'token_expires_at', 'authorized_at', 'last_sync_at')
        ->orderBy('channel_code')->get()->all();
}

$counts = [];
foreach ([
    'l6_videos', 'l6_analytics_snapshots', 'l6_retention_points', 'l6_device_metrics',
    'l6_reach_metrics', 'l6_reporting_jobs', 'l6_reporting_reports', 'l6_quota_usage',
    'l6_api_events', 'l6_recommendations', 'l6_recommendation_evaluations', 'l6_experiments',
    'l2_l6_recommendations', 'l2_l6_recommendation_usages', 'l2_l6_recommendation_events',
] as $table) {
    $counts[$table] = Schema::hasTable($table) ? DB::table($table)->count() : 'TABLE_ABSENTE';
}
$out['counts'] = $counts;

$out['flags'] = [
    'L6_ENABLED' => config('ytauto.features.enabled'),
    'L6_AUTO_APPLY' => config('ytauto.features.auto_apply'),
    'L6_FEEDBACK_ENABLED' => config('ytauto.feedback.enabled'),
];

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;
