<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Connexion de l'administration d'une organisation par session Sanctum (cookie HttpOnly + CSRF).
 * Les opérateurs INNOVTECH ont leur propre point d'entrée (Platform\SessionController) :
 * ici, leurs identifiants sont refusés comme des identifiants incorrects.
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
            && $user->isActive()
            && ! $user->isPlatformOperator()
            && $user->organization?->isActive();

        if (! $valid) {
            DB::table('failed_attempts')->insert([
                'organization_id' => $user?->organization_id,
                'kind' => 'login',
                'fingerprint' => hash('sha256', $email.'|'.$request->ip()),
                'reason' => 'invalid_credentials',
                'occurred_at' => now(),
            ]);

            return response()->json([
                'message' => 'E-mail ou mot de passe incorrect.',
                'code' => 'invalid_credentials',
            ], 422);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('auth.login', $user, actor: $user);

        return $this->profile($user);
    }

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Compte désactivé pendant la session : on la ferme.
        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            return response()->json(['message' => 'Compte inactif.', 'code' => 'account_disabled'], 401);
        }

        return $this->profile($user);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->audit->log('auth.logout', $user, actor: $user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Déconnecté.']);
    }

    private function profile(User $user): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($user),
            'organization' => $user->organization ? new OrganizationResource($user->organization) : null,
        ]);
    }
}
