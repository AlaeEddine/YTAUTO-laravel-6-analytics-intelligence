<?php

namespace App\Services\Autonomy;

use App\Jobs\AnalyzeVideoAssets;
use App\Jobs\ApplyApprovedStrategies;
use App\Jobs\EvaluateStrategies;
use App\Jobs\RunLearningCycle;
use App\Jobs\SyncAnalytics;
use App\Jobs\SyncReporting;
use App\Models\ChannelConnection;
use App\Models\Recommendation;
use App\Models\SystemRun;
use App\Models\VideoRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AutonomyOrchestrator
{
    public const LOCK_KEY = 'l6:autonomy:orchestrator';

    public function run(string $trigger = 'scheduler'): array
    {
        $lock = Cache::lock(self::LOCK_KEY, 300);
        if (! $lock->get()) {
            return ['status' => 'skipped', 'reason' => 'lock_active'];
        }

        app(SystemStateService::class)->markHeartbeat();
        $run = SystemRun::start('orchestrator', null, $trigger, ['trigger' => $trigger]);

        try {
            $result = $this->dispatchDueWork($trigger);
            $run->markCompleted($result);
            return ['status' => 'completed', 'run_id' => $run->id] + $result;
        } catch (\Throwable $e) {
            Log::error('[L6] Orchestrator failed', ['error' => $e->getMessage()]);
            $run->markFailed($e);
            return ['status' => 'failed', 'run_id' => $run->id, 'error' => $e->getMessage()];
        } finally {
            optional($lock)->release();
        }
    }

    private function dispatchDueWork(string $trigger): array
    {
        $dispatched = [];
        $skipped = [];
        $blocked = [];
        $now = now();

        foreach (['fr', 'ar'] as $channel) {
            $connection = ChannelConnection::where('channel_code', $channel)->first();
            if (! $connection || ! $connection->isConnected()) {
                $skipped[] = "analytics:{$channel}:not_connected";
                $skipped[] = "reporting:{$channel}:not_connected";
                continue;
            }

            $this->dispatchIfDue(
                key: "analytics:{$channel}",
                minutes: (int) config('ytauto.sync.snapshot_interval_minutes', 60),
                dispatch: fn () => SyncAnalytics::dispatch($channel, 3)->onQueue('l6-default'),
                dispatched: $dispatched,
                skipped: $skipped,
            );

            $this->dispatchIfDue(
                key: "reporting:{$channel}",
                minutes: (int) config('ytauto.sync.reporting_poll_minutes', 60),
                dispatch: fn () => SyncReporting::dispatch($channel, true)->onQueue('l6-default'),
                dispatched: $dispatched,
                skipped: $skipped,
            );
        }

        $this->dispatchIfDue(
            key: 'asset_analysis',
            minutes: (int) config('ytauto.sync.asset_analysis_interval_minutes', 180),
            dispatch: function () use (&$skipped) {
                $pending = $this->videosPendingAssetAnalysis();
                if ($pending <= 0) {
                    $skipped[] = 'asset_analysis:no_eligible_videos';
                    return false;
                }
                AnalyzeVideoAssets::dispatch(null, 10)->onQueue('l6-cpu');
                return ['pending' => $pending];
            },
            dispatched: $dispatched,
            skipped: $skipped,
        );

        $this->dispatchIfDue(
            key: 'learning',
            minutes: (int) config('ytauto.sync.learning_interval_minutes', 360),
            dispatch: fn () => RunLearningCycle::dispatch()->onQueue('l6-default'),
            dispatched: $dispatched,
            skipped: $skipped,
        );

        $this->dispatchIfDue(
            key: 'strategy_eval',
            minutes: (int) config('ytauto.sync.strategy_eval_interval_minutes', 360),
            dispatch: function () use (&$skipped) {
                $eligible = Recommendation::where('status', 'applied')
                    ->whereNotNull('applied_at')
                    ->where('applied_at', '<', now()->subDays(7))
                    ->whereNull('evaluation')
                    ->count();
                if ($eligible <= 0) {
                    $skipped[] = 'strategy_eval:no_eligible_recommendations';
                    return false;
                }
                EvaluateStrategies::dispatch()->onQueue('l6-default');
                return ['eligible' => $eligible];
            },
            dispatched: $dispatched,
            skipped: $skipped,
        );

        $this->dispatchIfDue(
            key: 'strategy_apply',
            minutes: (int) config('ytauto.sync.strategy_apply_interval_minutes', 360),
            dispatch: function () use (&$skipped, &$blocked) {
                $guard = $this->autoApplyGuard();
                if ($guard['blocked']) {
                    $blocked[] = 'strategy_apply:'.$guard['reason'];
                    $this->recordGuardRun('strategy_apply', 'blocked', $guard['reason'], $guard);
                    return false;
                }
                $eligible = $guard['eligible'];
                if ($eligible <= 0) {
                    $skipped[] = 'strategy_apply:no_eligible_recommendations';
                    return false;
                }
                ApplyApprovedStrategies::dispatch()->onQueue('l6-default');
                return ['eligible' => $eligible];
            },
            dispatched: $dispatched,
            skipped: $skipped,
        );

        $this->dispatchIfDue(
            key: 'export_l2',
            minutes: (int) config('ytauto.sync.export_poll_minutes', 30),
            dispatch: function () use (&$skipped) {
                $exportable = Recommendation::whereIn('status', ['approved', 'applied'])->count();
                $meta = ['exportable_recommendations' => $exportable, 'mode' => 'l2_pull_contract'];
                $this->recordGuardRun('export_l2', $exportable > 0 ? 'completed' : 'skipped',
                    $exportable > 0 ? null : 'No exportable recommendations', $meta);
                return $meta;
            },
            dispatched: $dispatched,
            skipped: $skipped,
        );

        return [
            'trigger' => $trigger,
            'dispatched' => $dispatched,
            'skipped' => $skipped,
            'blocked' => $blocked,
            'at' => $now->toIso8601String(),
        ];
    }

    private function dispatchIfDue(string $key, int $minutes, callable $dispatch, array &$dispatched, array &$skipped): void
    {
        if (! $this->isDue($key, $minutes)) {
            $skipped[] = "{$key}:not_due";
            return;
        }

        $result = $dispatch();
        if ($result === false) {
            return;
        }

        $this->markDispatched($key);
        $dispatched[] = $key;
        if (is_array($result)) {
            Cache::put("l6:autonomy:last_meta:{$key}", $result, 7 * 24 * 3600);
        }
    }

    private function videosPendingAssetAnalysis(): int
    {
        return VideoRow::query()
            ->whereNotNull('youtube_video_id')
            ->where(function ($q) {
                $q->whereDoesntHave('thumbnailAnalysis')
                    ->orWhereDoesntHave('videoAnalysis')
                    ->orWhereDoesntHave('mobileQuality');
            })
            ->count();
    }

    private function autoApplyGuard(): array
    {
        if (! config('ytauto.features.enabled')) {
            return ['blocked' => true, 'reason' => 'l6_disabled', 'eligible' => 0];
        }
        if (! config('ytauto.features.auto_apply')) {
            return ['blocked' => true, 'reason' => 'auto_apply_disabled', 'eligible' => 0];
        }
        $cutoff = now()->subDays((int) config('ytauto.features.shadow_mode_days', 14));
        $eligible = Recommendation::where('status', 'approved')
            ->whereNotNull('approved_at')
            ->where('approved_at', '<=', $cutoff)
            ->count();

        return ['blocked' => false, 'reason' => null, 'eligible' => $eligible, 'shadow_cutoff' => $cutoff->toIso8601String()];
    }

    private function recordGuardRun(string $component, string $status, ?string $message, array $meta = []): void
    {
        try {
            $run = SystemRun::start($component, null, 'orchestrator', $meta);
            if ($status === 'blocked') {
                $run->markBlocked($message ?? 'blocked', $meta);
            } elseif ($status === 'skipped') {
                $run->markSkipped($message ?? 'skipped', $meta);
            } else {
                $run->markCompleted($meta);
            }
        } catch (\Throwable $e) {
            Log::warning('[L6] Unable to record guard run', ['component' => $component, 'error' => $e->getMessage()]);
        }
    }

    private function isDue(string $key, int $minutes): bool
    {
        $last = Cache::get("l6:autonomy:last:{$key}");
        if (! $last) {
            return true;
        }
        try {
            return now()->diffInMinutes(Carbon::parse($last)) >= max(1, $minutes);
        } catch (\Throwable) {
            return true;
        }
    }

    private function markDispatched(string $key): void
    {
        Cache::put("l6:autonomy:last:{$key}", now()->toIso8601String(), 7 * 24 * 3600);
    }
}
