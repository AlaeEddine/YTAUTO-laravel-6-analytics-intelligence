<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_videos','l6_analytics_snapshots','l6_retention_points','l6_device_metrics','l6_api_events','l6_quota_usage'] as $t){ 
  try{ echo $t.':'.\Illuminate\Support\Facades\DB::table($t)->count().PHP_EOL; } catch(Throwable $e){ echo $t.':ERR:'.substr($e->getMessage(),0,80).PHP_EOL; }
}
echo "---videos---\n";
foreach(\Illuminate\Support\Facades\DB::table('l6_videos')->select('id','channel_code','language','youtube_video_id','published_at')->orderBy('id')->limit(5)->get() as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
echo "---snapshots---\n";
foreach(\Illuminate\Support\Facades\DB::table('l6_analytics_snapshots')->select('id','video_id','captured_on','views','average_view_percentage','raw')->orderByDesc('id')->limit(3)->get() as $r){ $raw=json_decode($r->raw??'{}',true); $r->raw_meta=['source'=>$raw['source']??null,'observed_at'=>$raw['observed_at']??null,'metrics_available'=>$raw['metrics_available']??null,'metrics_unavailable'=>$raw['metrics_unavailable']??null]; unset($r->raw); echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
echo "---api_errors---\n";
foreach(\Illuminate\Support\Facades\DB::table('l6_api_events')->where('http_status','>=',400)->orWhereNull('http_status')->orderByDesc('id')->limit(10)->get(['id','scope','event','http_status','created_at']) as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
