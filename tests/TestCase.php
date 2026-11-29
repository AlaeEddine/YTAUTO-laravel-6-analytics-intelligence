<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;

abstract class TestCase extends FoundationTestCase
{
    /**
     * IMPORTANT (master prompt §Phase 6) : les tests ne doivent JAMAIS
     * lancer de migration destructive ni toucher aux donnees L1-L4.
     * Ces tests n'utilisent pas de base : uniquement la logique pure.
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        return $app;
    }
}
