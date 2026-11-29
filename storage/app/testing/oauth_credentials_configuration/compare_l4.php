<?php
require 'D:\YTautomation\laravel-4-youtube-uploader/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-4-youtube-uploader/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cfg=config('youtube.channels');
$files=[
 'l4_ar'=>'D:\YTautomation\dreamjobyoutube-client_secret_211246968173-pbrjt1j67nrua0ubmvoe3viubndvknjd.apps.googleusercontent.com.json',
 'l4_fr'=>'D:\YTautomation\dreamjobyoutubefr-client_secret_341254527846-fg61u5mco3861lrjrcp0e4tf4otvnk1q.apps.googleusercontent.com.json',
];
foreach($files as $k=>$f){ $j=json_decode(file_get_contents($f),true)['web']; $files[$k]=$j; }
foreach(['fr','ar'] as $ch){
  $expected=$cfg[$ch];
  foreach($files as $label=>$j){
    $cidMatch = hash_equals((string)$expected['client_id'], (string)$j['client_id']);
    $secMatch = hash_equals((string)$expected['client_secret'], (string)$j['client_secret']);
    $pidMatch = hash_equals((string)$expected['google_project'], (string)$j['project_id']);
    if($cidMatch||$secMatch||$pidMatch){
      echo $ch.' matches '.$label.' cid='.($cidMatch?'1':'0').' sec='.($secMatch?'1':'0').' pid='.($pidMatch?'1':'0').PHP_EOL;
    }
  }
}
