<?php

namespace App\Http\Middleware;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Support\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authentifie un kiosque par « Authorization: Device <jeton> » et fixe son organisation.
 * Ce jeton n'ouvre que les routes /api/v1/kiosk ; une session admin n'y est jamais acceptée.
 */
class AuthenticateDevice
{
    public function __construct(private readonly CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('Authorization');
        if (! preg_match('/^Device\s+([A-Za-z0-9]{64})$/', $header, $m)) {
            return response()->json(['message' => 'Kiosque non jumelé.', 'code' => 'device_unauthenticated'], 401);
        }

        $device = Device::withoutGlobalScopes()->with('organization')->where('token_hash', hash('sha256', $m[1]))->first();

        if (! $device || $device->status !== DeviceStatus::Active) {
            return response()->json(['message' => 'Ce kiosque a été révoqué ou re-jumelé ailleurs.', 'code' => 'device_revoked'], 401);
        }
        if (! $device->organization->isActive()) {
            return response()->json(['message' => 'Organisation suspendue.', 'code' => 'organization_suspended'], 403);
        }

        $this->current->set($device->organization);
        $request->attributes->set('device', $device);

        return $next($request);
    }
}
