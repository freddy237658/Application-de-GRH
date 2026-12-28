<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceEventType;
use App\Models\WorkSession;

/** État de présence connu d'un employé et actions proposées au kiosque (§4.2, mode hybride). */
final readonly class PresenceState
{
    /** @param list<AttendanceEventType> $allowed */
    public function __construct(
        public string $state,
        public ?AttendanceEventType $proposed,
        public array $allowed,
        public ?WorkSession $session,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'proposed' => $this->proposed?->value,
            'allowed' => array_map(fn (AttendanceEventType $t) => $t->value, $this->allowed),
            'opened_at' => $this->session?->opened_at?->toIso8601String(),
            'closed_at' => $this->session?->closed_at?->toIso8601String(),
        ];
    }
}
