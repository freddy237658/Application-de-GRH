<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\TokenPurpose;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\VerifyEmailAddress;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\UserTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function __construct(
        private readonly UserTokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /** Confirme l'adresse à partir du lien reçu (connecté ou non). */
    public function verify(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'size:64']]);

        $user = $this->tokens->consume($request->string('token')->toString(), TokenPurpose::EmailVerification, function (User $user) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->audit->log('auth.email_verified', $user, after: ['email' => $user->email], actor: $user, organizationId: $user->organization_id);

            return $user;
        });

        if (! $user) {
            return response()->json([
                'message' => 'Lien de confirmation invalide ou expiré. Connectez-vous pour en recevoir un nouveau.',
                'code' => 'invalid_verification_token',
            ], 422);
        }

        return response()->json(['message' => 'Adresse e-mail confirmée.']);
    }

    public function resend(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Votre adresse est déjà confirmée.']);
        }

        $user->notify(new VerifyEmailAddress($this->tokens->issue($user, TokenPurpose::EmailVerification)));

        return response()->json(['message' => "Un nouveau lien a été envoyé à {$user->email}."]);
    }
}
