<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$rows=\Illuminate\Support\Facades\DB::table('l6_analytics_snapshots as s')
  ->join('l6_videos as v','v.id','=','s.video_id')
  ->where('s.views','>',0)
  ->select('v.channel_code','v.youtube_video_id','s.captured_on','s.views','s.engaged_views','s.average_view_duration_seconds','s.average_view_percentage','s.estimated_minutes_watched','s.likes','s.comments','s.subscribers_gained')
  ->orderByDesc('s.views')->limit(15)->get();
foreach($rows as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
echo "---retention---\n";
$rc=\Illuminate\Support\Facades\DB::table('l6_retention_points')->count();
echo "count=$rc\n";
echo "---device---\n";
foreach(\Illuminate\Support\Facades\DB::table('l6_device_metrics')->select('channel_code','captured_on','device_type','views')->orderByDesc('captured_on')->limit(8)->get() as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
