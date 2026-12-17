<?php
require 'D:\YTautomation\laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'D:\YTautomation\laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(\App\Models\ChannelConnection::all() as $r){
  echo json_encode([
    'channel_code'=>$r->channel_code,
    'status'=>$r->status,
    'youtube_channel_id'=>$r->youtube_channel_id,
    'scopes_granted'=>$r->scopes_granted,
    'has_access'=>$r->getAccessToken()!==null,
    'has_refresh'=>$r->getRefreshToken()!==null,
    'expires_at'=>optional($r->token_expires_at)->toIso8601String(),
  ], JSON_UNESCAPED_SLASHES).PHP_EOL;
}
