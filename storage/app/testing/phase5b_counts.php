<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_traffic_source_metrics','l6_playback_location_metrics','l6_geography_metrics','l6_analytics_snapshots','l6_device_metrics'] as $t){ echo $t.':'.DB::table($t)->count().PHP_EOL; }
echo "---traffic---\n"; foreach(DB::table('l6_traffic_source_metrics')->orderByDesc('captured_on')->limit(5)->get() as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
echo "---playback---\n"; foreach(DB::table('l6_playback_location_metrics')->orderByDesc('captured_on')->limit(5)->get() as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
echo "---geo---\n"; foreach(DB::table('l6_geography_metrics')->limit(5)->get() as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
