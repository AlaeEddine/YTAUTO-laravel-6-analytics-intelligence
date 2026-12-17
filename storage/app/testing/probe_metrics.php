<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=App\Models\ChannelConnection::where('channel_code','fr')->first();
$client=app(App\Services\Google\YouTubeAnalyticsClient::class);
// Test traffic source
try {
  $r=$client->query($c,['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'insightTrafficSourceType','startDate'=>now()->subDays(30)->toDateString(),'endDate'=>now()->subDays(1)->toDateString(),'sort'=>'-views','maxResults'=>25]);
  echo "TRAFFIC_OK ".json_encode(['headers'=>$r['headers'],'rows'=>count($r['rows']),'sample'=>array_slice($r['rows'],0,2)],JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch(Throwable $e){ echo "TRAFFIC_ERR ".$e->getMessage().PHP_EOL; }
// Test geography
try {
  $r=$client->query($c,['metrics'=>'views,estimatedMinutesWatched,averageViewDuration,averageViewPercentage','dimensions'=>'country','startDate'=>now()->subDays(30)->toDateString(),'endDate'=>now()->subDays(1)->toDateString(),'sort'=>'-views','maxResults'=>25]);
  echo "GEO_OK ".json_encode(['headers'=>$r['headers'],'rows'=>count($r['rows']),'sample'=>array_slice($r['rows'],0,2)],JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch(Throwable $e){ echo "GEO_ERR ".$e->getMessage().PHP_EOL; }
// Test playback location
try {
  $r=$client->query($c,['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'insightPlaybackLocationType','startDate'=>now()->subDays(30)->toDateString(),'endDate'=>now()->subDays(1)->toDateString(),'sort'=>'-views','maxResults'=>25]);
  echo "PLAYBACK_OK ".json_encode(['headers'=>$r['headers'],'rows'=>count($r['rows']),'sample'=>array_slice($r['rows'],0,2)],JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch(Throwable $e){ echo "PLAYBACK_ERR ".$e->getMessage().PHP_EOL; }
