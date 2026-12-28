<?php

namespace App\Actions\Device;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\DevicePairingCode;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La tablette échange un code de jumelage valide contre son jeton d'appareil.
 * Le jeton (64 caractères) n'est rendu qu'une fois ; la base n'en garde que l'empreinte.
 * Re-jumeler un kiosque remplace son jeton : l'ancienne tablette perd l'accès.
 */
class PairDeviceAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{device: Device, token: string}|null */
    public function execute(string $code, ?string $appVersion): ?array
    {
        return DB::transaction(function () use ($code, $appVersion) {
            $pairing = DevicePairingCode::withoutGlobalScopes()
                ->where('code_hash', CreatePairingCodeAction::hash($code))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $pairing) {
                return null;
            }
            $pairing->forceFill(['used_at' => now()])->save();

            $device = $pairing->device;
            if ($device->status === DeviceStatus::Revoked || ! $device->organization->isActive()) {
                return null;
            }

            $token = Str::random(64);
            $device->forceFill([
                'token_hash' => hash('sha256', $token),
                'status' => DeviceStatus::Active,
                'paired_at' => now(),
                'last_seen_at' => now(),
                'app_version' => $appVersion,
            ])->save();

            $this->audit->log('device.paired', $device, after: ['name' => $device->name, 'app_version' => $appVersion], organizationId: $device->organization_id);

            return ['device' => $device, 'token' => $token];
        });
    }
}
