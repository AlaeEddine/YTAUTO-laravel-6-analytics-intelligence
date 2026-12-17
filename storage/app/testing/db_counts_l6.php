<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_videos','l6_analytics_snapshots','l6_recommendations','l6_experiments','l6_reporting_reports','l6_strategy_feedback','l6_action_audits','l6_channel_connections','l6_video_analyses'] as $t){ try{ echo $t.':'.\Illuminate\Support\Facades\DB::table($t)->count().PHP_EOL;}catch(Throwable $e){ echo $t.':ERR:'.substr($e->getMessage(),0,80).PHP_EOL;} }
