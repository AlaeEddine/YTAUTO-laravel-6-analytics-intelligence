<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
foreach(['fr','ar'] as $ch){
  $req=Illuminate\Http\Request::create("http://127.0.0.1:8765/google/$ch/callback","GET");
  $res=$kernel->handle($req);
  echo $ch.' '.$res->getStatusCode().' '.$res->headers->get('Location').PHP_EOL;
}
