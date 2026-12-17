<?php

namespace App\Jobs;

use App\Services\Autonomy\AutonomyOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunAutonomyOrchestrator implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;
    public int $uniqueFor = 300;

    public function __construct(public readonly string $trigger = 'scheduler')
    {
        $this->onQueue('l6-default');
    }

    public function uniqueId(): string
    {
        return 'l6:autonomy:orchestrator';
    }

    public function handle(AutonomyOrchestrator $orchestrator): void
    {
        $orchestrator->run($this->trigger);
    }
}
