<?php
$path='D:\YTautomation\laravel-6-analytics-intelligence\.env';
$lines=file($path, FILE_IGNORE_NEW_LINES);
$map=[];
foreach(['fr','ar'] as $code){
  $f=$code==='fr'
    ? 'D:\YTautomation\dreamjobyoutubefranalytics-client_secret_792293518090-71lkpagqj02str24naafcb3u1c6i5ued.apps.googleusercontent.com.json'
    : 'D:\YTautomation\dreamjobyoutubeanalytics-client_secret_330991256620-cbnohe7lbgqf6806m8gcrfplck22j606.apps.googleusercontent.com.json';
  $j=json_decode(file_get_contents($f),true);
  $w=$j['web'];
  $prefix=strtoupper($code);
  $map["YOUTUBE_ANALYTICS_{$prefix}_PROJECT_ID"]=(string)$w['project_id'];
  $map["YOUTUBE_ANALYTICS_{$prefix}_CLIENT_ID"]=(string)$w['client_id'];
  $map["YOUTUBE_ANALYTICS_{$prefix}_CLIENT_SECRET"]=(string)$w['client_secret'];
}
$out=[];
$seen=[];
foreach($lines as $line){
  if(preg_match('/^([A-Z0-9_]+)=/', $line, $m) && array_key_exists($m[1], $map)){
    $out[]=$m[1].'='.$map[$m[1]];
    $seen[$m[1]]=true;
  } else {
    $out[]=$line;
  }
}
foreach($map as $k=>$v){ if(empty($seen[$k])) $out[]=$k.'='.$v; }
file_put_contents($path, implode(PHP_EOL,$out).PHP_EOL);
echo "updated\n";
