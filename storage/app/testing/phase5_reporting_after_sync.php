<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_reporting_jobs','l6_reporting_reports','l6_reach_metrics'] as $t){ echo $t.':'.\Illuminate\Support\Facades\DB::table($t)->count().PHP_EOL; }
foreach(\Illuminate\Support\Facades\DB::table('l6_reporting_jobs')->get(['channel_code','report_type_id','external_job_id','last_checked_at']) as $r){ echo json_encode($r,JSON_UNESCAPED_SLASHES).PHP_EOL; }
