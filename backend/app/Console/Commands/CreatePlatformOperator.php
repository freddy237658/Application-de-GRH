<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreatePlatformOperator extends Command
{
    protected $signature = 'innov:operator:create
        {email : E-mail de l\'opérateur INNOVTECH}
        {name : Nom affiché}';

    protected $description = 'Crée un compte superadministrateur INNOVTECH (opérateur plateforme)';

    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse e-mail invalide.');

            return self::FAILURE;
        }
        if (User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->error('Un compte existe déjà avec cette adresse.');

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        $user = new User([
            'organization_id' => null,
            'name' => trim((string) $this->argument('name')),
            'email' => $email,
            'password' => $password,
            'role' => UserRole::PlatformOperator,
        ]);
        $user->email_verified_at = now();
        $user->password_changed_at = now();
        $user->save();

        $audit->log('platform.operator_created', $user, after: ['email' => $email], actor: null, organizationId: null);

        $this->info("Opérateur INNOVTECH créé : {$email}");
        $this->line("Mot de passe provisoire : {$password}");
        $this->warn('Connexion sur /innovtech/connexion. Changez ce mot de passe dès la première connexion.');

        return self::SUCCESS;
    }
}
