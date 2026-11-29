<?php
foreach(['fr','ar'] as $code){
  $f=$code==='fr'
    ? 'D:\YTautomation\dreamjobyoutubefranalytics-client_secret_792293518090-71lkpagqj02str24naafcb3u1c6i5ued.apps.googleusercontent.com.json'
    : 'D:\YTautomation\dreamjobyoutubeanalytics-client_secret_330991256620-cbnohe7lbgqf6806m8gcrfplck22j606.apps.googleusercontent.com.json';
  $j=json_decode(file_get_contents($f),true);
  $w=$j['web']??[];
  foreach(['project_id','client_id','client_secret'] as $k){
    $v=(string)($w[$k]??'');
    echo strtoupper($code)." $k len=".strlen($v)." present=".($v!==''?'1':'0').PHP_EOL;
  }
}
