<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo route('l6.google.callback',['channelCode'=>'fr']).PHP_EOL;
echo route('l6.google.callback',['channelCode'=>'ar']).PHP_EOL;
