<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_learning_observations','l6_recommendations','l6_video_analyses','l6_video_scores'] as $t){ echo $t.':'.DB::table($t)->count().PHP_EOL; }
foreach(DB::table('l6_learning_observations')->orderByDesc('id')->limit(10)->get() as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
