<?php

namespace App\Services\Pin;

use App\Models\Device;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;

/**
 * Pointage de secours par matricule + code PIN (badge oublié ou perdu).
 *
 * - Le code (4 chiffres) est tiré au hasard par le serveur et montré une seule fois aux RH ; seule son empreinte est gardée.
 * - 5 erreurs de suite bloquent le code 15 minutes.
 * - Un code juste donne un « ticket » signé, lié au kiosque et à l'employé, valable quelques minutes :
 *   le pointage lui-même n'envoie jamais le code.
 */
class PinService
{
    public const LENGTH = 4;

    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 15;

    /** Un pointage peut partir jusqu'à 5 minutes après la saisie du code (photo, choix, coupure réseau). */
    public const TICKET_SECONDS = 300;

    /** Codes trop faciles à deviner, jamais attribués. */
    private const WEAK = ['0000', '1111', '2222', '3333', '4444', '5555', '6666', '7777', '8888', '9999', '1234', '4321', '0123', '9876', '1212', '2580'];

    public function assign(Employee $employee): string
    {
        do {
            $pin = str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
        } while (in_array($pin, self::WEAK, true));

        $employee->forceFill([
            'pin_hash' => Hash::make($pin),
            'pin_set_at' => now(),
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ])->save();

        return $pin;
    }

    public function remove(Employee $employee): void
    {
        $employee->forceFill(['pin_hash' => null, 'pin_set_at' => null, 'pin_failed_attempts' => 0, 'pin_locked_until' => null])->save();
    }

    /** @return 'ok'|'locked'|'wrong_pin'|'no_pin' */
    public function check(Employee $employee, string $pin): string
    {
        if ($employee->pin_hash === null) {
            return 'no_pin';
        }
        if ($employee->pin_locked_until?->isFuture()) {
            return 'locked';
        }
        if (Hash::check($pin, $employee->pin_hash)) {
            $employee->forceFill(['pin_failed_attempts' => 0, 'pin_locked_until' => null])->save();

            return 'ok';
        }

        $failures = $employee->pin_failed_attempts + 1;
        $locked = $failures >= self::MAX_ATTEMPTS;
        $employee->forceFill([
            'pin_failed_attempts' => $locked ? 0 : $failures,
            'pin_locked_until' => $locked ? now()->addMinutes(self::LOCK_MINUTES) : null,
        ])->save();

        return $locked ? 'locked' : 'wrong_pin';
    }

    public function ticket(Employee $employee, Device $device): string
    {
        $payload = $this->encode(json_encode(['e' => $employee->public_id, 'd' => $device->public_id, 't' => now()->getTimestamp()], JSON_THROW_ON_ERROR));

        return $payload.'.'.$this->sign($payload);
    }

    /** Employé du ticket s'il est authentique, émis pour ce kiosque, et si le pointage tombe dans sa fenêtre. */
    public function employeeFromTicket(string $ticket, Device $device, CarbonImmutable $occurredAt): ?Employee
    {
        [$payload, $signature] = array_pad(explode('.', $ticket, 2), 2, '');
        if ($payload === '' || ! hash_equals($this->sign($payload), $signature)) {
            return null;
        }
        /** @var array{e?: string, d?: string, t?: int}|null $data */
        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);
        if (! is_array($data) || ($data['d'] ?? null) !== $device->public_id || ! isset($data['e'], $data['t'])) {
            return null;
        }
        $issued = CarbonImmutable::createFromTimestamp($data['t']);
        if ($occurredAt->lt($issued->subMinute()) || $occurredAt->gt($issued->addSeconds(self::TICKET_SECONDS))) {
            return null;
        }

        return Employee::withoutGlobalScopes()->where('organization_id', $device->organization_id)->where('public_id', $data['e'])->first();
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function sign(string $payload): string
    {
        return $this->encode(hash_hmac('sha256', 'pin-ticket|'.$payload, (string) config('app.key'), true));
    }
}
