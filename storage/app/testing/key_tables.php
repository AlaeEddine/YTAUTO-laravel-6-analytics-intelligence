<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$tables = \Illuminate\Support\Facades\DB::select("SHOW TABLES");
$out=[];
foreach($tables as $row){ $t=array_values((array)$row)[0]; if(str_starts_with($t,'l5_') || str_starts_with($t,'l4_') || in_array($t,['narration_jobs','pipeline_runs','generated_scripts','job_offers','editorial_configs','llm_providers'])) $out[]=$t; }
sort($out); echo implode(PHP_EOL,$out);
