<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\TokenPurpose;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\UserTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Activation d'un compte invité : la personne choisit son mot de passe et se retrouve connectée. */
class InvitationController extends Controller
{
    public function __construct(
        private readonly UserTokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /** Informations affichées sur la page d'activation. */
    public function show(string $token): JsonResponse
    {
        $found = strlen($token) === 64 ? $this->tokens->find($token, TokenPurpose::Invitation) : null;
        $user = $found?->user;

        if (! $user || $user->status !== UserStatus::Invited) {
            return $this->invalid();
        }

        return response()->json([
            'name' => $user->name,
            'email' => $user->email,
            'role_label' => $user->role->label(),
            'organization' => $user->organization?->name,
        ]);
    }

    public function accept(AcceptInvitationRequest $request): JsonResponse
    {
        $user = $this->tokens->consume($request->string('token')->toString(), TokenPurpose::Invitation, function (User $user) use ($request) {
            if ($user->status !== UserStatus::Invited) {
                return null;
            }

            $user->forceFill([
                'name' => $request->filled('name') ? $request->string('name')->trim()->toString() : $user->name,
                'password' => $request->string('password')->toString(),
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
                'password_changed_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            $this->audit->log('user.invitation_accepted', $user, actor: $user, organizationId: $user->organization_id);

            return $user;
        });

        if (! $user || ! $user->organization?->isActive()) {
            return $this->invalid();
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'user' => new UserResource($user),
            'organization' => new OrganizationResource($user->organization),
        ]);
    }

    private function invalid(): JsonResponse
    {
        return response()->json([
            'message' => 'Invitation invalide, expirée ou déjà utilisée. Demandez à votre administrateur de vous la renvoyer.',
            'code' => 'invalid_invitation',
        ], 404);
    }
}
