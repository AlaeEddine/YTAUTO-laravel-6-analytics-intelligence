<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo "snapshots=".\Illuminate\Support\Facades\DB::table('l6_analytics_snapshots')->count().PHP_EOL;
echo "api_events=".\Illuminate\Support\Facades\DB::table('l6_api_events')->count().PHP_EOL;
echo "quota=".\Illuminate\Support\Facades\DB::table('l6_quota_usage')->sum('units_used').PHP_EOL;
