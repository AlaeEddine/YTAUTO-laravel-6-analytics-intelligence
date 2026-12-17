<?php

namespace App\Console\Commands;

use App\Services\Autonomy\SystemStateService;
use Illuminate\Console\Command;

class AutonomyStatusCommand extends Command
{
    protected $signature = 'l6:autonomy:status';
    protected $description = 'Display L6 autonomy/scheduler/queue/run status.';

    public function handle(SystemStateService $state): int
    {
        $snapshot = $state->snapshot();
        $this->line(json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return self::SUCCESS;
    }
}
