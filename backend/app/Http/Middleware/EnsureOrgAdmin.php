<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Réserve une route aux administrateurs de l'organisation (pas aux comptes RH). */
class EnsureOrgAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user?->isOrgAdmin()) {
            return response()->json(['message' => 'Action réservée aux administrateurs.', 'code' => 'admin_required'], 403);
        }

        return $next($request);
    }
}
