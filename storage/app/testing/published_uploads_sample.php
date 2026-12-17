<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$ups=\Illuminate\Support\Facades\DB::table('l4_uploads')->whereIn('status',['published'])->whereNotNull('youtube_video_id')->select('id','channel_id','language','youtube_video_id','published_at')->orderBy('id')->get();
echo "count=".$ups->count().PHP_EOL;
foreach($ups->take(5) as $u){ echo json_encode($u, JSON_UNESCAPED_SLASHES).PHP_EOL; }
