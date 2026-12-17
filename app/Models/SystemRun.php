<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SystemRun extends Model
{
    protected $table = 'l6_system_runs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'scheduled_for' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'next_due_at' => 'datetime',
        ];
    }

    public static function start(string $component, ?string $channelCode = null, string $trigger = 'scheduler', array $meta = []): self
    {
        return self::create([
            'run_uuid' => (string) Str::uuid(),
            'component' => $component,
            'channel_code' => $channelCode,
            'trigger' => $trigger,
            'status' => 'running',
            'attempt' => 1,
            'started_at' => now(),
            'meta' => $meta,
        ]);
    }

    public function markCompleted(array $meta = []): void
    {
        $this->forceFill([
            'status' => 'completed',
            'finished_at' => now(),
            'duration_ms' => $this->started_at ? (int) $this->started_at->diffInMilliseconds(now()) : null,
            'meta' => array_merge($this->meta ?? [], $meta),
            'error_code' => null,
            'error_message' => null,
        ])->save();
    }

    public function markFailed(\Throwable $e, array $meta = []): void
    {
        $this->forceFill([
            'status' => 'failed',
            'finished_at' => now(),
            'duration_ms' => $this->started_at ? (int) $this->started_at->diffInMilliseconds(now()) : null,
            'error_code' => substr(class_basename($e), 0, 64),
            'error_message' => substr($e->getMessage(), 0, 5000),
            'meta' => array_merge($this->meta ?? [], $meta),
        ])->save();
    }

    public function markBlocked(string $reason, array $meta = []): void
    {
        $this->forceFill([
            'status' => 'blocked',
            'finished_at' => now(),
            'duration_ms' => $this->started_at ? (int) $this->started_at->diffInMilliseconds(now()) : null,
            'error_code' => 'blocked',
            'error_message' => substr($reason, 0, 5000),
            'meta' => array_merge($this->meta ?? [], $meta),
        ])->save();
    }

    public function markSkipped(string $reason, array $meta = []): void
    {
        $this->forceFill([
            'status' => 'skipped',
            'finished_at' => now(),
            'duration_ms' => $this->started_at ? (int) $this->started_at->diffInMilliseconds(now()) : null,
            'error_code' => 'skipped',
            'error_message' => substr($reason, 0, 5000),
            'meta' => array_merge($this->meta ?? [], $meta),
        ])->save();
    }
}
