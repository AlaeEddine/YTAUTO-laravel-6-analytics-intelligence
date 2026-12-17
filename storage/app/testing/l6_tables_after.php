<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$tables=\Illuminate\Support\Facades\DB::select("SHOW TABLES LIKE 'l6_%'");
foreach($tables as $r){ $t=array_values((array)$r)[0]; echo $t.PHP_EOL; }
