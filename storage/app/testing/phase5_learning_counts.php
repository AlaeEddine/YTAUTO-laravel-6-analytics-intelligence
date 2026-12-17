<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo "recs=".DB::table('l6_recommendations')->count().PHP_EOL;
echo "obs=".DB::table('l6_learning_observations')->count().PHP_EOL;
echo "experiments=".DB::table('l6_experiments')->count().PHP_EOL;
echo "strategy_feedback=".DB::table('l6_strategy_feedback')->count().PHP_EOL;
echo "action_audits=".DB::table('l6_action_audits')->count().PHP_EOL;
