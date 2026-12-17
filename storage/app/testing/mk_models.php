<?php
// create model files quickly
$base='D:\\YTautomation\\laravel-6-analytics-intelligence\\app\\Models\\';
$models=[
'TrafficSourceMetric.php'=>"<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass TrafficSourceMetric extends Model\n{\n    protected \$table = 'l6_traffic_source_metrics';\n    protected \$guarded = [];\n    protected function casts(): array { return ['captured_on' => 'date', 'raw' => 'array']; }\n}\n",
'PlaybackLocationMetric.php'=>"<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass PlaybackLocationMetric extends Model\n{\n    protected \$table = 'l6_playback_location_metrics';\n    protected \$guarded = [];\n    protected function casts(): array { return ['captured_on' => 'date', 'raw' => 'array']; }\n}\n",
'GeographyMetric.php'=>"<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass GeographyMetric extends Model\n{\n    protected \$table = 'l6_geography_metrics';\n    protected \$guarded = [];\n    protected function casts(): array { return ['window_start' => 'date', 'window_end' => 'date', 'raw' => 'array']; }\n}\n",
];
foreach($models as $f=>$c){ file_put_contents($base.$f,$c); echo "ok:$f\n"; }
