<?php

namespace App\Services\Autonomy;

use App\Models\ChannelConnection;
use App\Models\QuotaUsage;
use App\Models\Recommendation;
use App\Models\ReportingJob;
use App\Models\SystemRun;
use App\Models\VideoRow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SystemStateService
{
    public function snapshot(): array
    {
        $now = now();
        $runs = SystemRun::query()->orderByDesc('id')->limit(50)->get();

        $latest = fn (string $component, ?string $channel = null) => SystemRun::query()
            ->where('component', $component)
            ->when($channel !== null, fn ($q) => $q->where('channel_code', $channel))
            ->orderByDesc('id')->first();

        $channels = [];
        foreach (['fr', 'ar'] as $code) {
            $conn = ChannelConnection::where('channel_code', $code)->first();
            $channels[$code] = [
                'connected' => (bool) $conn?->isConnected(),
                'status' => $conn?->status ?? 'missing',
                'last_sync_at' => $conn?->last_sync_at?->toIso8601String(),
                'quota_used_today' => (int) QuotaUsage::where('channel_code', $code)->where('usage_date', $now->toDateString())->sum('units_used'),
            ];
        }

        $queue = [];
        try {
            $queue['pending'] = (int) DB::table('l6_jobs')->count();
            $queue['reserved'] = (int) DB::table('l6_jobs')->whereNotNull('reserved_at')->count();
            $queue['failed'] = (int) DB::table('l6_failed_jobs')->count();
            $queue['oldest_available_at'] = DB::table('l6_jobs')->min('available_at');
        } catch (\Throwable $e) {
            $queue['error'] = $e->getMessage();
        }

        $isHealthy = $this->isHealthy($queue);

        return [
            'generated_at' => $now->toIso8601String(),
            'healthy' => $isHealthy,
            'autonomy' => [
                'scheduler_heartbeat' => Cache::get('l6:scheduler:heartbeat'),
                'orchestrator_last' => $this->runSummary($latest('orchestrator')),
                'analytics_last_fr' => $this->runSummary($latest('analytics_sync', 'fr')),
                'analytics_last_ar' => $this->runSummary($latest('analytics_sync', 'ar')),
                'reporting_last_fr' => $this->runSummary($latest('reporting_sync', 'fr')),
                'reporting_last_ar' => $this->runSummary($latest('reporting_sync', 'ar')),
                'learning_last' => $this->runSummary($latest('learning_cycle')),
                'asset_analysis_last' => $this->runSummary($latest('asset_analysis')),
                'strategy_eval_last' => $this->runSummary($latest('strategy_eval')),
                'strategy_apply_last' => $this->runSummary($latest('strategy_apply')),
                'export_last' => $this->runSummary($latest('export_l2')),
            ],
            'channels' => $channels,
            'queue' => $queue,
            'counts' => [
                'videos' => VideoRow::count(),
                'recommendations' => Recommendation::count(),
                'recommendations_exportable' => Recommendation::whereIn('status', ['approved', 'applied'])->count(),
                'reporting_jobs' => ReportingJob::count(),
            ],
            'recent_runs' => $runs->take(20)->map(fn ($r) => [
                'id' => $r->id,
                'component' => $r->component,
                'channel' => $r->channel_code,
                'trigger' => $r->trigger,
                'status' => $r->status,
                'started_at' => $r->started_at?->toIso8601String(),
                'finished_at' => $r->finished_at?->toIso8601String(),
                'duration_ms' => $r->duration_ms,
                'error' => $r->error_message,
            ])->all(),
        ];
    }

    public function markHeartbeat(): void
    {
        Cache::put('l6:scheduler:heartbeat', now()->toIso8601String(), 3600);
    }

    private function runSummary(?SystemRun $run): ?array
    {
        if ($run === null) {
            return null;
        }
        return [
            'status' => $run->status,
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'next_due_at' => $run->next_due_at?->toIso8601String(),
            'error_message' => $run->error_message,
            'meta' => $run->meta,
        ];
    }

    private function isHealthy(array $queue): bool
    {
        $heartbeat = Cache::get('l6:scheduler:heartbeat');
        if (! $heartbeat) {
            return false;
        }
        try {
            $ageMinutes = now()->diffInMinutes(\Illuminate\Support\Carbon::parse($heartbeat));
        } catch (\Throwable) {
            return false;
        }
        // unhealthy if scheduler stale or queue has pending but nothing reserved for long while failed grows? simple conservative check
        $pending = (int) ($queue['pending'] ?? 0);
        $reserved = (int) ($queue['reserved'] ?? 0);
        $failed = (int) ($queue['failed'] ?? 0);
        if ($ageMinutes > 10) {
            return false;
        }
        if ($failed > 0 && $pending > 0 && $reserved === 0) {
            return false;
        }
        return true;
    }
}
