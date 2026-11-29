<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Base de test EXCLUSIVEMENT en memoire (`:memory:`), avec les migrations L6.
 * Aucune connexion a `joboffers` n'est utilisee : aucun test ne peut lire
 * ou ecrire L1-L5, meme par accident.
 */
trait CreatesL6InMemoryDatabase
{
    /** A appeler APRES parent::setUp() dans le test qui utilise le trait. */
    protected function createL6Database(): void
    {
        config()->set('database.default', 'testing');
        config()->set('database.connections.testing.database', ':memory:');

        Artisan::call('migrate', [
            '--path' => 'database/migrations/l6',
            '--force' => true,
        ]);
    }
}
