<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['l6_action_audits','l6_strategy_feedback'] as $t){ echo $t.':'.(\Illuminate\Support\Facades\Schema::hasTable($t)?'yes':'no').PHP_EOL; }
$rows=\Illuminate\Support\Facades\DB::table('l6_migrations')->where('migration','like','2026_11_29_0200%')->orWhere('migration','like','2026_11_29_0300%')->get();
echo $rows->toJson(JSON_UNESCAPED_SLASHES).PHP_EOL;
