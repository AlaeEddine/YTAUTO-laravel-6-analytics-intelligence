<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PHASE 6.2 TEST FIXTURE ONLY.
 * Controlled, idempotent job used to prove queue reservation/retry/recovery.
 * No external API calls, no business side effects outside its own cache key.
 */
class RecoveryProofJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;
    public int $retryAfter = 20;

    public function __construct(
        public readonly string $proofId,
        public readonly int $sleepSeconds = 45,
    ) {
        $this->onQueue('l6-default');
    }

    public function handle(): void
    {
        $key = 'l6:recovery_proof:'.$this->proofId;
        $state = Cache::get($key, []);
        $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
        $state['status'] = 'running';
        $state['worker_pid'] = getmypid();
        $state['started_at'] = now()->toIso8601String();
        $state['job_id'] = $this->job?->getJobId();
        $state['job_uuid'] = $this->job?->uuid();
        $state['attempts_from_laravel'] = $this->attempts();
        Cache::put($key, $state, 3600);

        Log::info('RecoveryProofJob started', ['proof_id' => $this->proofId, 'state' => $state]);

        // Controlled interruption window. Worker kill during this sleep simulates crash.
        sleep(max(1, $this->sleepSeconds));

        // Idempotent business effect: only mark completed once.
        $state = Cache::get($key, $state);
        if (empty($state['completed_at'])) {
            $state['completed_at'] = now()->toIso8601String();
            $state['completed_by_pid'] = getmypid();
            $state['completed_job_uuid'] = $this->job?->uuid();
            $state['completed_attempts'] = $this->attempts();
            $state['business_effect_count'] = (int) ($state['business_effect_count'] ?? 0) + 1;
        }
        $state['status'] = 'completed';
        Cache::put($key, $state, 3600);

        Log::info('RecoveryProofJob completed', ['proof_id' => $this->proofId, 'state' => $state]);
    }

    public function failed(\Throwable $e): void
    {
        $key = 'l6:recovery_proof:'.$this->proofId;
        $state = Cache::get($key, []);
        $state['status'] = 'failed';
        $state['failed_at'] = now()->toIso8601String();
        $state['error'] = $e->getMessage();
        Cache::put($key, $state, 3600);
    }
}
