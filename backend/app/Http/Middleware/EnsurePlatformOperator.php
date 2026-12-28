<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve l'espace plateforme (/api/v1/platform) aux opérateurs INNOVTECH actifs.
 * Aucune organisation courante n'est fixée : chaque requête filtre explicitement par organisation.
 */
class EnsurePlatformOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user || ! $user->isActive()) {
            return response()->json(['message' => 'Compte inactif.', 'code' => 'account_disabled'], 403);
        }
        if (! $user->isPlatformOperator()) {
            return response()->json(['message' => 'Espace réservé à l\'équipe INNOVTECH.', 'code' => 'platform_only'], 403);
        }

        return $next($request);
    }
}
