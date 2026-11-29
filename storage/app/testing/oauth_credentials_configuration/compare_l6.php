<?php
$files=[
 'l6_fr'=>'D:\YTautomation\dreamjobyoutubefranalytics-client_secret_792293518090-71lkpagqj02str24naafcb3u1c6i5ued.apps.googleusercontent.com.json',
 'l6_ar'=>'D:\YTautomation\dreamjobyoutubeanalytics-client_secret_330991256620-cbnohe7lbgqf6806m8gcrfplck22j606.apps.googleusercontent.com.json',
];
foreach($files as $k=>$f){ $files[$k]=json_decode(file_get_contents($f),true)['web']; }
$env=file('D:\YTautomation\laravel-6-analytics-intelligence\.env', FILE_IGNORE_NEW_LINES);
$map=[]; foreach($env as $l){ if(strpos($l,'YOUTUBE_ANALYTICS_')===0){ [$k,$v]=array_pad(explode('=',$l,2),2,''); $map[$k]=$v; }}
foreach(['FR','AR'] as $ch){
  $cid=$map["YOUTUBE_ANALYTICS_{$ch}_CLIENT_ID"]??''; $sec=$map["YOUTUBE_ANALYTICS_{$ch}_CLIENT_SECRET"]??''; $pid=$map["YOUTUBE_ANALYTICS_{$ch}_PROJECT_ID"]??'';
  foreach($files as $label=>$j){
    $cidMatch=hash_equals($cid,(string)$j['client_id']); $secMatch=hash_equals($sec,(string)$j['client_secret']); $pidMatch=hash_equals($pid,(string)$j['project_id']);
    if($cidMatch||$secMatch||$pidMatch) echo $ch.' matches '.$label.' cid='.($cidMatch?'1':'0').' sec='.($secMatch?'1':'0').' pid='.($pidMatch?'1':'0').PHP_EOL;
  }
}
