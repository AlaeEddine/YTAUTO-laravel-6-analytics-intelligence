<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo config('app.url').PHP_EOL;
echo env('APP_URL').PHP_EOL;
