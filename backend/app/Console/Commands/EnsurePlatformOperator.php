<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crée le superadministrateur au démarrage du conteneur à partir de ADMIN_EMAIL, ADMIN_PASSWORD,
 * ADMIN_FIRST_NAME et ADMIN_NAME. Ne fait rien si le compte existe déjà : un mot de passe changé
 * dans l'application n'est jamais écrasé au redéploiement.
 */
class EnsurePlatformOperator extends Command
{
    protected $signature = 'innov:operator:ensure';

    protected $description = 'Crée le superadministrateur décrit par les variables ADMIN_* s\'il n\'existe pas encore';

    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) getenv('ADMIN_EMAIL')));
        if ($email === '') {
            $this->line('ADMIN_EMAIL absent : aucun superadministrateur créé automatiquement.');

            return self::SUCCESS;
        }

        $existing = User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [$email])->first();
        if ($existing !== null) {
            if ($existing->role !== UserRole::PlatformOperator) {
                $this->warn("{$email} existe déjà mais n'est pas superadministrateur : rien n'est modifié.");
            } else {
                $this->line("Superadministrateur {$email} déjà présent.");
            }

            return self::SUCCESS;
        }

        $password = (string) getenv('ADMIN_PASSWORD');
        $name = trim(trim((string) getenv('ADMIN_FIRST_NAME')).' '.trim((string) getenv('ADMIN_NAME')));

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => ['required', 'email'], 'password' => ['required', Password::defaults()]],
        );
        if ($validator->fails()) {
            $this->error('Superadministrateur non créé : '.implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }

        $user = new User([
            'organization_id' => null,
            'name' => $name !== '' ? $name : $email,
            'email' => $email,
            'password' => $password,
            'role' => UserRole::PlatformOperator,
        ]);
        $user->email_verified_at = now();
        $user->password_changed_at = now();
        $user->save();

        $audit->log('platform.operator_created', $user, after: ['email' => $email, 'source' => 'environment'], actor: null, organizationId: null);

        $this->info("Superadministrateur créé : {$email}. Connexion sur /innovtech/connexion.");

        return self::SUCCESS;
    }
}
