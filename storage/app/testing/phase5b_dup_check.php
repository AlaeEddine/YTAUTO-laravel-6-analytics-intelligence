<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo "traffic by channel\n";
foreach(DB::select("select channel_code,count(*) c, count(distinct concat(channel_code,'|',captured_on,'|',traffic_source_type)) d from l6_traffic_source_metrics group by channel_code") as $r){ echo json_encode($r).PHP_EOL; }
echo "playback by channel\n";
foreach(DB::select("select channel_code,count(*) c, count(distinct concat(channel_code,'|',captured_on,'|',playback_location_type)) d from l6_playback_location_metrics group by channel_code") as $r){ echo json_encode($r).PHP_EOL; }
echo "dup traffic sample\n";
foreach(DB::select("select channel_code,captured_on,traffic_source_type,count(*) c from l6_traffic_source_metrics group by 1,2,3 having c>1 limit 5") as $r){ echo json_encode($r).PHP_EOL; }
