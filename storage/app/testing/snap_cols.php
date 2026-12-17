<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(\Illuminate\Support\Facades\DB::select("SHOW COLUMNS FROM l6_analytics_snapshots") as $c){ echo $c->Field.":".$c->Type.":".($c->Null).":".($c->Default??'NULL').PHP_EOL; }
