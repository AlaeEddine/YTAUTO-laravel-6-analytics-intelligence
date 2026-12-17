<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=App\Models\ChannelConnection::where('channel_code','fr')->first();
$client=app(App\Services\Google\YouTubeAnalyticsClient::class);
$start=now()->subDays(30)->toDateString(); $end=now()->subDays(1)->toDateString();
$tests=[
 'traffic_day'=>['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'day,insightTrafficSourceType','sort'=>'day,-views','maxResults'=>200],
 'geo_day'=>['metrics'=>'views,estimatedMinutesWatched,averageViewDuration,averageViewPercentage','dimensions'=>'day,country','sort'=>'day,-views','maxResults'=>200],
 'playback_day'=>['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'day,insightPlaybackLocationType','sort'=>'day,-views','maxResults'=>200],
 'geo_country'=>['metrics'=>'views,estimatedMinutesWatched,averageViewDuration,averageViewPercentage,subscribersGained','dimensions'=>'country','sort'=>'-views','maxResults'=>200],
];
foreach($tests as $k=>$q){ try{ $r=$client->query($c,$q+['startDate'=>$start,'endDate'=>$end]); echo $k."_OK rows=".count($r['rows'])." headers=".json_encode($r['headers'])."\n"; } catch(Throwable $e){ echo $k."_ERR ".substr($e->getMessage(),0,200)."\n"; } }
