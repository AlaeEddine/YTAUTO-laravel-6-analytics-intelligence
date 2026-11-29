<?php
$envFile='D:\YTautomation\laravel-6-analytics-intelligence\.env';
foreach(file($envFile, FILE_IGNORE_NEW_LINES) as $line){
  if(strpos($line,'YOUTUBE_ANALYTICS_')===0 || strpos($line,'APP_URL=')===0){
    [$k,$v]=array_pad(explode('=',$line,2),2,'');
    echo $k.'='.(trim($v)===''?'EMPTY':'SET('.strlen($v).')').PHP_EOL;
  }
}
