<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$rows=DB::table('l6_videos')->select('id','channel_code','youtube_video_id','published_at')->get();
echo "videos=".$rows->count().PHP_EOL;
foreach($rows->take(3) as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
