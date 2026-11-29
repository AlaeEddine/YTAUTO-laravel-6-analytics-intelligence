<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
config()->set('database.default','testing');
config()->set('database.connections.testing.database',':memory:');
Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/l6','--force'=>true]);
Illuminate\Support\Facades\Schema::create('l4_channels', function ($table) {
    $table->id(); $table->string('code'); $table->string('youtube_channel_id')->nullable(); $table->boolean('is_active')->default(true);
});
DB::table('l4_channels')->insert([
 ['id'=>1,'code'=>'fr','youtube_channel_id'=>'UC_FR_REAL','is_active'=>1],
 ['id'=>2,'code'=>'ar','youtube_channel_id'=>'UC_AR_REAL','is_active'=>1],
]);
config()->set('app.url','http://l6.test');
config()->set('ytauto.oauth.scope','https://www.googleapis.com/auth/yt-analytics.readonly');
config()->set('ytauto.oauth.token_url','https://oauth2.googleapis.com/token');
config()->set('ytauto.youtube.analytics_reports','https://youtubeanalytics.googleapis.com/v2/reports');
foreach(['fr','ar'] as $code){ config()->set("ytauto.google_projects.$code.project_id","proj-$code"); config()->set("ytauto.google_projects.$code.client_id","client-$code"); config()->set("ytauto.google_projects.$code.client_secret","secret-$code"); }
$oauth=app(App\Services\Google\GoogleOAuthClient::class);
foreach(['fr','ar'] as $code){
 Cache::put('l6_oauth_state_'.$code,'state-'.$code,now()->addMinutes(10));
 Http::fake([
  'oauth2.googleapis.com/token'=>Http::response(['access_token'=>'access-'.$code,'refresh_token'=>'refresh-'.$code,'expires_in'=>3600,'scope'=>'https://www.googleapis.com/auth/yt-analytics.readonly'],200),
  'youtubeanalytics.googleapis.com/*'=>Http::response(['columnHeaders'=>[['name'=>'day'],['name'=>'views']],'rows'=>[]],200),
 ]);
 $oauth->handleCallback($code,'code-'.$code,'state-'.$code);
 Http::assertSent(function($r) use ($code){ if(str_contains($r->url(),'oauth2.googleapis.com/token')){ echo "sent:$code:".$r['refresh_token']??''."\n"; return true;} return false; });
}
