<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo 'fr_cb='.route('l6.google.callback',['channelCode'=>'fr']).PHP_EOL;
echo 'ar_cb='.route('l6.google.callback',['channelCode'=>'ar']).PHP_EOL;
$svc=app(App\Services\Google\GoogleOAuthClient::class);
echo 'fr_redirect='.parse_url($svc->authorizeUrl('fr'), PHP_URL_QUERY).PHP_EOL;
