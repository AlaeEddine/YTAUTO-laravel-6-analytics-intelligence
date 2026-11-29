<?php

namespace Tests\Feature;

use App\Models\AnalyticsSnapshot;
use App\Models\ChannelConnection;
use App\Models\VideoRow;
use App\Services\Analytics\SnapshotSyncService;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesL6InMemoryDatabase;
use Tests\TestCase;

/**
 * Persistance REALISTE des metriques Analytics sur une base isolee (:memory:).
 * Aucun appel reseel, aucune table L1-L5 reelle : les tables L4 sont simulees.
 */
class RealAnalyticsPersistenceTest extends TestCase
{
    use CreatesL6InMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createL6Database();

        Schema::create('l4_channels', function ($table) {
            $table->id();
            $table->string('code');
            $table->string('label')->nullable();
            $table->string('youtube_channel_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('l4_uploads', function ($table) {
            $table->id();
            $table->unsignedBigInteger('channel_id');
            $table->string('narration_job_id')->nullable();
            $table->string('language')->nullable();
            $table->string('title')->nullable();
            $table->string('youtube_video_id')->nullable();
            $table->string('thumbnail_path_l3')->nullable();
            $table->string('published_at')->nullable();
            $table->string('status');
        });
    }

    private function channel(): ChannelConnection
    {
        $connection = ChannelConnection::create([
            'channel_code' => 'fr',
            'google_project_id' => 'analytics-fr-test',
            'youtube_channel_id' => 'UC-test-fr',
            'status' => 'connected',
            'scopes_granted' => ['https://www.googleapis.com/auth/yt-analytics.readonly'],
            'token_expires_at' => now()->addHour(),
        ]);
        $connection->setAccessToken('test-access-token-never-printed');
        $connection->save();

        return $connection;
    }

    private function upload(string $publishedAt = '2026-10-01 20:00:00'): void
    {
        \DB::table('l4_channels')->insert([
            'id' => 1, 'code' => 'fr', 'label' => 'FR', 'youtube_channel_id' => 'UC-test-fr', 'is_active' => 1,
        ]);
        \DB::table('l4_uploads')->insert([
            'id' => 1, 'channel_id' => 1, 'narration_job_id' => null, 'language' => 'fr',
            'title' => 'Offre Laravel', 'youtube_video_id' => 'video-abc',
            'thumbnail_path_l3' => null, 'published_at' => $publishedAt, 'status' => 'published',
        ]);
    }

    /**
     * @param array<int,array{day:string,views:int,likes:int}> $days
     */
    private function fakeReports(array $days): void
    {
        Http::swap(new HttpFactory());
        $sequence = Http::sequence();

        foreach ($days as $entry) {
            // 1) videoMetrics : deux metriques seulement, les autres sont ABSENTES.
            $sequence->push([
                'kind' => 'youtubeAnalytics#resultTable',
                'columnHeaders' => [
                    ['name' => 'day'], ['name' => 'views'], ['name' => 'likes'],
                ],
                'rows' => [[$entry['day'], $entry['views'], $entry['likes']]],
            ], 200);

            // 2) courbe de retention (aucun point dans ce scenario).
            $sequence->push([
                'kind' => 'youtubeAnalytics#resultTable',
                'columnHeaders' => [
                    ['name' => 'elapsedVideoTimeRatio'], ['name' => 'audienceWatchRatio'],
                ],
                'rows' => [],
            ], 200);

            // 3) rapport par appareil (aucune ligne dans ce scenario).
            $sequence->push([
                'kind' => 'youtubeAnalytics#resultTable',
                'columnHeaders' => [
                    ['name' => 'day'], ['name' => 'deviceType'], ['name' => 'views'],
                ],
                'rows' => [],
            ], 200);
        }

        Http::fake(['*' => $sequence]);
    }

    public function test_metriques_disponibles_sont_persistees_et_absentes_restent_nulles(): void
    {
        $this->upload('2026-10-01T20:00:00+01:00');
        $this->fakeReports([['day' => '2026-11-20', 'views' => 123, 'likes' => 7]]);

        $stats = app(SnapshotSyncService::class)->syncChannel($this->channel(), 3);

        $this->assertSame(1, $stats['snapshots']);
        $snapshot = AnalyticsSnapshot::firstOrFail();
        $this->assertSame(123, (int) $snapshot->views);
        $this->assertSame(7, (int) $snapshot->likes);

        // Aucune metrique indisponible n'est remplacee par zero.
        $this->assertNull($snapshot->comments);
        $this->assertNull($snapshot->shares);
        $this->assertNull($snapshot->subscribers_gained);

        $raw = $snapshot->raw;
        $this->assertSame('youtube_analytics.reports/v2', $raw['source']);
        $this->assertSame('fr', $raw['channel_code']);
        $this->assertSame('video-abc', $raw['youtube_video_id']);
        $this->assertSame(['views', 'likes'], $raw['metrics_available']);
        $this->assertContains('comments', $raw['metrics_unavailable']);
        $this->assertContains('averageViewPercentage', $raw['metrics_unavailable']);
        $this->assertSame('2026-11-20', $snapshot->captured_on->toDateString());

        $video = VideoRow::firstOrFail();
        $this->assertSame('fr', $video->channel_code);
        $this->assertSame('fr', $video->language);
        $this->assertSame('video-abc', $video->youtube_video_id);
        $this->assertSame('2026-10-01T20:00:00+01:00', $video->published_at->toIso8601String());
    }

    public function test_collectes_repetees_ne_creent_pas_de_doublons_et_preservent_l_historique(): void
    {
        $this->upload();
        $this->fakeReports([
            ['day' => '2026-11-20', 'views' => 110, 'likes' => 5],
            ['day' => '2026-11-21', 'views' => 150, 'likes' => 6],
            // Rejeu d'un rapport plus ancien : ne doit pas ecraser 110.
            ['day' => '2026-11-20', 'views' => 100, 'likes' => 4],
        ]);

        $sync = app(SnapshotSyncService::class);
        $connection = $this->channel();
        $runs = [
            $sync->syncChannel($connection, 3),
            $sync->syncChannel($connection, 3),
            $sync->syncChannel($connection, 3),
        ];

        $this->assertSame(2, AnalyticsSnapshot::count(), 'un seul snapshot par (video, jour) : '.json_encode($runs));
        $first = AnalyticsSnapshot::whereDate('captured_on', '2026-11-20')->firstOrFail();
        $this->assertSame(110, (int) $first->views, 'le rapport rejoue le plus ancien ne remplace pas le plus recent');
        $this->assertSame(150, (int) AnalyticsSnapshot::whereDate('captured_on', '2026-11-21')->value('views'));
        $this->assertSame('youtube_analytics.reports/v2', $first->raw['source']);
        $this->assertNotEmpty($first->raw['observed_at']);
        $this->assertNotEmpty($first->raw['timezone']);
        $this->assertArrayHasKey('start', $first->raw['observation_window']);
        $this->assertArrayHasKey('end', $first->raw['observation_window']);
    }

    public function test_sans_connexion_active_aucune_ecriture_ni_appel_reseau(): void
    {
        $this->upload();
        $connection = ChannelConnection::create([
            'channel_code' => 'ar', 'status' => 'expired', 'google_project_id' => 'analytics-ar-test',
        ]);
        Http::swap(new HttpFactory());
        Http::fake();

        $this->assertSame(0, app(SnapshotSyncService::class)->syncChannel($connection, 3)['snapshots']);
        $this->assertSame(0, AnalyticsSnapshot::count());
        Http::assertNothingSent();
    }
}
