<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$tables=['l4_uploads','l4_channels','l4_analytics_snapshots','narration_jobs','pipeline_runs','generated_scripts','job_offers'];
foreach($tables as $t){ try{ $c=\Illuminate\Support\Facades\DB::table($t)->count(); echo $t.":".$c.PHP_EOL; } catch(Throwable $e){ echo $t.":ERR:".substr($e->getMessage(),0,120).PHP_EOL; } }
