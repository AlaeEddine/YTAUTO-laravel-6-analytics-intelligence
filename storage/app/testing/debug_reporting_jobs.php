<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
  $c=\App\Models\ChannelConnection::where('channel_code','fr')->first();
  $reach=app(\App\Services\Analytics\ReachImportService::class);
  $res=$reach->ensureReportingJobs($c);
  echo "res=".json_encode($res).PHP_EOL;
  echo "count=".\App\Models\ReportingJob::count().PHP_EOL;
  foreach(\App\Models\ReportingJob::all() as $r){ echo json_encode($r->toArray(),JSON_UNESCAPED_SLASHES).PHP_EOL; }
} catch(Throwable $e){ echo "ERR:".$e->getMessage().PHP_EOL; echo $e->getTraceAsString(); }
