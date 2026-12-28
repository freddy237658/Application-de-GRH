<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceEventType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** Pointage tel que déclaré par le kiosque (heure de l'appareil, séquence locale, photo éventuelle). */
final readonly class AttendanceInput
{
    public function __construct(
        public string $eventUuid,
        public AttendanceEventType $type,
        public string $selectionMode,
        public CarbonImmutable $occurredAt,
        public int $deviceSequence,
        public bool $wasOffline = false,
        public bool $registryStale = false,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?float $gpsAccuracy = null,
        public ?CarbonImmutable $gpsCapturedAt = null,
        public ?UploadedFile $photo = null,
        /** Hors ligne : décalage de l'horloge de la tablette mesuré au dernier contact avec le serveur (secondes). */
        public ?int $clockOffsetSeconds = null,
        public ?int $syncBatchId = null,
        /** qr (badge), pin (matricule + code, sans badge) ou nfc. */
        public string $identificationMethod = 'qr',
    ) {}
}
