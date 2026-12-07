<?php

namespace App\Console\Commands;

use App\Actions\Organization\ProvisionOrganizationAction;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ProvisionOrganization extends Command
{
    protected $signature = 'innov:organization:create
        {name : Nom de l\'organisation}
        {admin-email : E-mail du premier administrateur}
        {admin-name : Nom du premier administrateur}
        {--slug= : Identifiant court (sinon déduit du nom)}';

    protected $description = 'Crée une organisation cliente et son premier administrateur';

    public function handle(ProvisionOrganizationAction $action): int
    {
        $password = Str::password(16, symbols: false);

        $result = $action->execute(
            name: $this->argument('name'),
            adminName: $this->argument('admin-name'),
            adminEmail: $this->argument('admin-email'),
            adminPassword: $password,
            slug: $this->option('slug'),
        );

        $this->info("Organisation créée : {$result['organization']->name} ({$result['organization']->slug})");
        $this->line("Administrateur : {$result['admin']->email}");
        $this->line("Mot de passe provisoire : {$password}");
        $this->warn('Transmettez ce mot de passe par un canal sûr et demandez sa modification.');

        return self::SUCCESS;
    }
}
