<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$svc=app(App\Services\Learning\RecommendationService::class);
try {
  $data=$svc->exportStrategies(null,null);
  echo json_encode(['ok'=>true,'count'=>count($data),'contract'=>App\Services\Learning\RecommendationService::CONTRACT_VERSION],JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch(Throwable $e){ echo json_encode(['ok'=>false,'err'=>$e->getMessage()],JSON_UNESCAPED_SLASHES).PHP_EOL; }
