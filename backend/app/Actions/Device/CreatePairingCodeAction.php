<?php

namespace App\Actions\Device;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\DevicePairingCode;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Code de jumelage d'un kiosque : 8 caractères faciles à lire (ni 0/O, ni 1/I/L), à usage unique,
 * valable 5 minutes. Seule son empreinte est gardée ; un nouveau code annule le précédent.
 */
class CreatePairingCodeAction
{
    private const ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{code: string, expires_at: Carbon} */
    public function execute(Device $device, User $actor): array
    {
        if ($device->status === DeviceStatus::Revoked) {
            throw ValidationException::withMessages(['device' => 'Ce kiosque est révoqué. Créez un nouveau kiosque.']);
        }

        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $expiresAt = now()->addMinutes((int) config('innovpointage.pairing_code_ttl_minutes'));

        DB::transaction(function () use ($device, $actor, $code, $expiresAt) {
            // Un seul code en attente par kiosque : l'ancien est consommé (annulé).
            DevicePairingCode::query()->where('device_id', $device->id)->whereNull('used_at')->update(['used_at' => now()]);
            DevicePairingCode::create([
                'device_id' => $device->id,
                'code_hash' => self::hash($code),
                'expires_at' => $expiresAt,
                'created_by' => $actor->id,
            ]);
        });

        $this->audit->log('device.pairing_code_created', $device, after: ['expires_at' => $expiresAt->toIso8601String()], actor: $actor);

        return ['code' => substr($code, 0, 4).'-'.substr($code, 4), 'expires_at' => $expiresAt];
    }

    /** Saisie tolérante : minuscules, tiret ou espaces acceptés. */
    public static function normalize(string $input): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }
}
