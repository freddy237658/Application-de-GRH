<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Connexion de l'espace INNOVTECH (superadministrateur), distincte de celle des organisations.
 * Seuls les opérateurs plateforme passent ; tout autre compte reçoit la même erreur
 * qu'un mot de passe faux, pour ne pas révéler quelles adresses existent.
 */
class SessionController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(LoginRequest $request): JsonResponse
    {
        $email = mb_strtolower($request->string('email')->toString());

        /** @var User|null $user */
        $user = User::withoutGlobalScopes()->whereRaw('lower(email) = ?', [$email])->first();

        $valid = $user !== null
            && Hash::check($request->string('password')->toString(), $user->getAuthPassword())
            && $user->isPlatformOperator()
            && $user->isActive();

        if (! $valid) {
            DB::table('failed_attempts')->insert([
                'organization_id' => null,
                'kind' => 'login',
                'fingerprint' => hash('sha256', 'platform|'.$email.'|'.$request->ip()),
                'reason' => 'invalid_credentials',
                'occurred_at' => now(),
            ]);

            return response()->json(['message' => 'E-mail ou mot de passe incorrect.', 'code' => 'invalid_credentials'], 422);
        }

        // Pas d'option « rester connecté » sur l'espace plateforme.
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('platform.login', $user, actor: $user);

        return response()->json(['user' => new UserResource($user)]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => new UserResource($request->user())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->audit->log('platform.logout', $user, actor: $user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Déconnecté.']);
    }
}
