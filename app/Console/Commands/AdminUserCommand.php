<?php

namespace App\Console\Commands;

use App\Models\L6User;
use Illuminate\Console\Command;

class AdminUserCommand extends Command
{
    protected $signature = 'l6:admin:user {--email= : email de l\'utilisateur} {--name= : nom affiche} {--password= : mot de passe (sinon genere et affiche)}';

    protected $description = 'Cree ou met a jour l\'utilisateur du dashboard L6';

    public function handle(): int
    {
        $email = $this->option('email') ?? $this->ask('Email de l\'utilisateur L6');
        $name = $this->option('name') ?? $this->ask('Nom affiche', 'Operateur L6');
        $password = $this->option('password') ?? $this->secret('Mot de passe (vide = genere automatiquement)') ?: \Illuminate\Support\Str::random(16);

        $user = L6User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => $password]
        );

        $this->info("Utilisateur L6 enregistre : {$user->email}");
        if (! $this->option('password')) {
            $this->warn("Mot de passe genere : {$password} (conservez-le, il n'est pas re-affichable).");
        }

        return self::SUCCESS;
    }
}
