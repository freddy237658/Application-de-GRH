<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Site\DemoRequestRequest;
use App\Models\User;
use App\Notifications\DemoRequested;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/** Demande de démonstration envoyée depuis le site vitrine : un e-mail à INNOVTECH, rien en base. */
class DemoRequestController extends Controller
{
    public function __invoke(DemoRequestRequest $request): JsonResponse
    {
        // Robot : même réponse qu'une vraie demande, mais rien n'est envoyé.
        if ($request->filled('website')) {
            return response()->json(['message' => 'Demande envoyée.'], 201);
        }

        $recipients = $this->recipients();
        if ($recipients === []) {
            Log::error('Demande de démonstration refusée : aucun destinataire (INNOV_CONTACT_EMAIL ou superadministrateur actif).');

            return response()->json(['message' => 'La demande n\'a pas pu être envoyée.', 'code' => 'contact_unavailable'], 503);
        }

        $details = $request->safe()->except('website');
        foreach ($recipients as $email) {
            Notification::route('mail', $email)->notify(new DemoRequested($details));
        }

        return response()->json(['message' => 'Demande envoyée.'], 201);
    }

    /** @return list<string> */
    private function recipients(): array
    {
        $configured = config('innovpointage.contact_email');
        if (is_string($configured) && $configured !== '') {
            return [$configured];
        }

        return array_values(User::query()
            ->where('role', UserRole::PlatformOperator)
            ->where('status', UserStatus::Active)
            ->pluck('email')
            ->all());
    }
}
