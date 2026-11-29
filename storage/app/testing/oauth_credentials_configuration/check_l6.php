<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['fr','ar'] as $c){
  $p=config('ytauto.google_projects.'.$c);
  echo $c.'|pid='.(empty($p['project_id'])?'EMPTY':'SET'). '|cid='.(empty($p['client_id'])?'EMPTY':'SET'). '|sec='.(empty($p['client_secret'])?'EMPTY':'SET'). '|cb='.route('l6.google.callback',['channelCode'=>$c]).PHP_EOL;
}
