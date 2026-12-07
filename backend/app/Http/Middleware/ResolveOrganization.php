<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fixe l'organisation courante à partir du compte connecté.
 * Refuse les comptes désactivés ou à l'adresse non confirmée, les organisations suspendues
 * et les opérateurs plateforme sur l'espace d'une organisation.
 */
class ResolveOrganization
{
    public function __construct(private readonly CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user || ! $user->isActive()) {
            return response()->json(['message' => 'Compte inactif.', 'code' => 'account_disabled'], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Confirmez votre adresse e-mail pour continuer.', 'code' => 'email_unverified'], 403);
        }

        $organization = $user->organization;
        if ($user->isPlatformOperator() || ! $organization) {
            return response()->json(['message' => 'Accès réservé aux comptes d\'une organisation.', 'code' => 'organization_required'], 403);
        }
        if (! $organization->isActive()) {
            return response()->json(['message' => 'Organisation suspendue.', 'code' => 'organization_suspended'], 403);
        }

        $this->current->set($organization);

        return $next($request);
    }
}
