<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$rows=\App\Models\ChannelConnection::all();
foreach($rows as $r){
  $a=$r->toArray();
  $out=[
    'channel_code'=>$a['channel_code']??null,
    'google_project_id'=>$a['google_project_id']??null,
    'youtube_channel_id'=>$a['youtube_channel_id']??null,
    'status'=>$a['status']??null,
    'scopes_granted'=>$a['scopes_granted']??null,
    'token_expires_at'=>$a['token_expires_at']??null,
    'token_error'=>$a['token_error']??null,
    'has_access'=>!empty($a['access_token']),
    'has_refresh'=>!empty($a['refresh_token']),
    'updated_at'=>$a['updated_at']??null,
  ];
  echo json_encode($out, JSON_UNESCAPED_SLASHES).PHP_EOL;
}
