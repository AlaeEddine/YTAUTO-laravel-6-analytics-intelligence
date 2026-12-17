<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo "L6_ENABLED=".json_encode(config('ytauto.features.enabled')).PHP_EOL;
echo "AUTO_APPLY=".json_encode(config('ytauto.features.auto_apply')).PHP_EOL;
echo "SHADOW_DAYS=".json_encode(config('ytauto.features.shadow_mode_days')).PHP_EOL;
echo "EXPORT_SECRET_SET=".(config('ytauto.integration.export_secret')!==''?'yes':'no').PHP_EOL;
echo "FEEDBACK_ENABLED=".json_encode(config('ytauto.integration.feedback.enabled')).PHP_EOL;
echo "FEEDBACK_SECRET_SET=".(config('ytauto.integration.feedback.secret')!==''?'yes':'no').PHP_EOL;
echo "FEEDBACK_REQUIRE_SIG=".json_encode(config('ytauto.integration.feedback.require_signature')).PHP_EOL;
