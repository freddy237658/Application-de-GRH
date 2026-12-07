<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\TokenPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\VerifyEmailAddress;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\UserTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Compte de la personne connectée.
 * Les autres sessions sont fermées par AuthenticateSession (Sanctum) dès que le mot de passe change.
 */
class ProfileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function update(UpdateProfileRequest $request, UserTokenService $tokens): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $before = ['name' => $user->name, 'email' => $user->email];

        $user->name = $request->string('name')->trim()->toString();
        $emailChanged = $request->string('email')->toString() !== $user->email;
        if ($emailChanged) {
            $user->email = $request->string('email')->toString();
            $user->email_verified_at = null;
        }
        $user->save();

        $this->audit->log('account.profile_updated', $user, before: $before, after: ['name' => $user->name, 'email' => $user->email], actor: $user);

        if ($emailChanged) {
            $user->notify(new VerifyEmailAddress($tokens->issue($user, TokenPurpose::EmailVerification)));
        }

        return response()->json([
            'message' => $emailChanged
                ? "Profil enregistré. Confirmez votre nouvelle adresse avec le lien envoyé à {$user->email}."
                : 'Profil enregistré.',
            'user' => new UserResource($user),
        ]);
    }

    public function password(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill([
            'password' => $request->string('password')->toString(),
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        $this->audit->log('account.password_changed', $user, actor: $user);

        return response()->json(['message' => 'Mot de passe modifié. Vos autres appareils ont été déconnectés.']);
    }

    public function logoutOtherDevices(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']], [
            'password.current_password' => 'Mot de passe incorrect.',
        ]);

        Auth::guard('web')->logoutOtherDevices($request->string('password')->toString());

        /** @var User $user */
        $user = $request->user();
        $this->audit->log('account.other_sessions_closed', $user, actor: $user);

        return response()->json(['message' => 'Vos autres appareils ont été déconnectés.']);
    }
}
