<?php
require 'laravel-6-analytics-intelligence/vendor/autoload.php';
$app=require 'laravel-6-analytics-intelligence/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=App\Models\ChannelConnection::where('channel_code','fr')->first();
$client=app(App\Services\Google\YouTubeAnalyticsClient::class);
$start=now()->subDays(30)->toDateString(); $end=now()->subDays(1)->toDateString();
$vid=DB::table('l6_videos')->where('channel_code','fr')->whereNotNull('youtube_video_id')->value('youtube_video_id');
$tests=[
 'traffic_video'=>['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'insightTrafficSourceType','filters'=>'video=='.$vid,'sort'=>'-views','maxResults'=>25],
 'playback_video'=>['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'insightPlaybackLocationType','filters'=>'video=='.$vid,'sort'=>'-views','maxResults'=>25],
 'geo_video'=>['metrics'=>'views,estimatedMinutesWatched,averageViewDuration,averageViewPercentage','dimensions'=>'country','filters'=>'video=='.$vid,'sort'=>'-views','maxResults'=>25],
 'device_day_channel'=>['metrics'=>'views,estimatedMinutesWatched','dimensions'=>'day,deviceType','sort'=>'day','maxResults'=>200],
];
foreach($tests as $k=>$q){ try{ $r=$client->query($c,$q+['startDate'=>$start,'endDate'=>$end]); echo $k."_OK rows=".count($r['rows'])." headers=".json_encode($r['headers'])." sample=".json_encode(array_slice($r['rows'],0,1))."\n"; } catch(Throwable $e){ echo $k."_ERR ".substr($e->getMessage(),0,180)."\n"; } }
