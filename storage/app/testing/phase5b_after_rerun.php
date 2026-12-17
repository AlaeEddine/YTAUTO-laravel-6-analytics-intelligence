<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_traffic_source_metrics','l6_playback_location_metrics','l6_geography_metrics','l6_analytics_snapshots'] as $t){ echo $t.':'.DB::table($t)->count().PHP_EOL; }
echo "quota=".DB::table('l6_quota_usage')->sum('units_used').PHP_EOL;
echo "api_events=".DB::table('l6_api_events')->count().PHP_EOL;
