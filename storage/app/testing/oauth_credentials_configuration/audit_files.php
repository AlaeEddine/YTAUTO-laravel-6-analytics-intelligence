<?php
$files = [
  'D:\YTautomation\dreamjobyoutube-client_secret_211246968173-pbrjt1j67nrua0ubmvoe3viubndvknjd.apps.googleusercontent.com.json',
  'D:\YTautomation\dreamjobyoutubefr-client_secret_341254527846-fg61u5mco3861lrjrcp0e4tf4otvnk1q.apps.googleusercontent.com.json',
  'D:\YTautomation\dreamjobyoutubeanalytics-client_secret_330991256620-cbnohe7lbgqf6806m8gcrfplck22j606.apps.googleusercontent.com.json',
  'D:\YTautomation\dreamjobyoutubefranalytics-client_secret_792293518090-71lkpagqj02str24naafcb3u1c6i5ued.apps.googleusercontent.com.json',
];
$out=[];
foreach($files as $f){
  $r=['file'=>basename($f),'exists'=>file_exists($f)];
  if(!$r['exists']){ $out[]=$r; continue; }
  $raw=file_get_contents($f);
  $json=json_decode($raw,true);
  $r['json_valid']=json_last_error()===JSON_ERROR_NONE && is_array($json);
  $r['top_level_keys']=is_array($json)?array_keys($json):[];
  $web=$json['web']??null;
  $r['has_web']=is_array($web);
  if(is_array($web)){
    $r['client_id_present']=!empty($web['client_id']);
    $r['client_secret_present']=!empty($web['client_secret']);
    $r['project_id_present']=!empty($web['project_id']);
    $r['auth_uri']=$web['auth_uri']??'';
    $r['token_uri']=$web['token_uri']??'';
    $r['redirect_uris']=$web['redirect_uris']??[];
    $r['javascript_origins']=$web['javascript_origins']??[];
    $r['client_id_number_prefix']=preg_replace('/-.*/','', (string)($web['client_id']??''));
    $r['project_id_sha12']=empty($web['project_id'])?'':substr(hash('sha256',(string)$web['project_id']),0,12);
  }
  $out[]=$r;
}
file_put_contents('D:\YTautomation\laravel-6-analytics-intelligence\storage\app\testing\oauth_credentials_configuration\oauth_files_audit_sanitized.json', json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo "ok\n";
