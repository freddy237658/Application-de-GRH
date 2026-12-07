<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Organization\ProvisionOrganizationAction;
use App\Enums\TokenPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\UserResource;
use App\Notifications\VerifyEmailAddress;
use App\Services\Auth\UserTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Inscription en libre-service : crée une organisation et son administrateur.
 * Fermée sauf si INNOVTECH l'ouvre (config innovpointage.self_registration).
 */
class RegistrationController extends Controller
{
    /** Options publiques utiles à l'écran de connexion. */
    public function config(): JsonResponse
    {
        return response()->json(['self_registration' => (bool) config('innovpointage.self_registration')]);
    }

    public function store(RegisterRequest $request, ProvisionOrganizationAction $provision, UserTokenService $tokens): JsonResponse
    {
        if (! config('innovpointage.self_registration')) {
            return response()->json([
                'message' => 'L\'inscription en ligne est fermée. Contactez INNOVTECH pour ouvrir votre espace.',
                'code' => 'registration_closed',
            ], 403);
        }

        $result = $provision->execute(
            name: $request->string('organization_name')->trim()->toString(),
            adminName: $request->string('name')->trim()->toString(),
            adminEmail: $request->string('email')->toString(),
            adminPassword: $request->string('password')->toString(),
            emailVerified: false,
            source: 'self_registration',
        );
        $admin = $result['admin'];

        $admin->notify(new VerifyEmailAddress($tokens->issue($admin, TokenPurpose::EmailVerification)));

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return response()->json([
            'user' => new UserResource($admin),
            'organization' => new OrganizationResource($result['organization']),
        ], 201);
    }
}
