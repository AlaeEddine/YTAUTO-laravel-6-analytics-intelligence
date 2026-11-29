<?php
require 'D:\YTautomation\laravel-4-youtube-uploader/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-4-youtube-uploader/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['fr','ar'] as $c){
  $cfg=config('youtube.channels.'.$c);
  echo $c.'|pid='.(empty($cfg['google_project'])?'EMPTY':'SET'). '|cid='.(empty($cfg['client_id'])?'EMPTY':'SET'). '|sec='.(empty($cfg['client_secret'])?'EMPTY':'SET').PHP_EOL;
}
echo 'redirect='.config('youtube.redirect_uri').PHP_EOL;
