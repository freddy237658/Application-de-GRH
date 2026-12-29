<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceEventType;
use App\Enums\SessionState;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceAnomaly;
use App\Models\AttendanceLog;
use App\Models\AttendancePhoto;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\WorkSession;
use App\Services\Schedule\ScheduleResolver;
use App\Services\Zone\ZoneCheck;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Applique les règles de pointage (cahier des charges §4.4 et §5) et enregistre l'événement brut.
 *
 * - Idempotence : un même event_uuid renvoie le résultat existant, sans doublon.
 * - Les transitions impossibles sont refusées (AttendanceRefused) et rien n'est écrit.
 * - Les cas exceptionnels acceptés (départ sans arrivée, hors horaire, photo manquante,
 *   horloge suspecte) créent une anomalie pour revue RH.
 * - Les totaux de la session sont recalculés à partir des événements bruts.
 */
class AttendanceRecorder
{
    /** Une session ouverte depuis plus longtemps n'est plus considérée comme « en cours ». */
    public const MAX_OPEN_SESSION_HOURS = 20;

    /** Un départ jusqu'à ce délai après la fin d'un horaire de nuit reste rattaché à la veille. */
    private const NIGHT_DEPARTURE_GRACE_HOURS = 6;

    public function __construct(private readonly ScheduleResolver $schedules) {}

    /**
     * @return array{status: 'accepted'|'duplicate', log: AttendanceLog}
     */
    public function record(Device $device, EmployeeBadge|Employee $who, AttendanceInput $input): array
    {
        if ($existing = $this->existing($device, $input->eventUuid)) {
            return ['status' => 'duplicate', 'log' => $existing];
        }

        $storedPath = null;

        try {
            return DB::transaction(function () use ($device, $who, $input, &$storedPath) {
                // Badge QR, ou employé identifié par matricule + code PIN (pas de badge).
                $badge = $who instanceof EmployeeBadge ? $who : null;
                $employee = $who instanceof EmployeeBadge ? $who->employee : $who;

                // Un seul pointage à la fois par employé : les règles lisent puis écrivent la session.
                DB::select('select pg_advisory_xact_lock(43, ?)', [$employee->id]);

                if ($existing = $this->existing($device, $input->eventUuid)) {
                    return ['status' => 'duplicate', 'log' => $existing];
                }
                if (AttendanceLog::withoutGlobalScopes()->where('device_id', $device->id)->where('device_sequence', $input->deviceSequence)->exists()) {
                    throw new AttendanceRefused('sequence_reused', 'Numéro de séquence déjà utilisé par ce kiosque.', status: 409);
                }

                /** @var Organization $organization */
                $organization = Organization::query()->findOrFail($device->organization_id);
                /** @var OrganizationSettings $settings */
                $settings = OrganizationSettings::withoutGlobalScopes()->where('organization_id', $organization->id)->firstOrFail();

                $anomalies = [];
                $zone = ZoneCheck::evaluate($device, $settings, $input->latitude, $input->longitude, $input->gpsAccuracy);
                try {
                    // Point de sauvegarde : un refus hors ligne annule la transition, puis l'événement est conservé en conflit.
                    [$session, $captureStatus] = DB::transaction(function () use ($employee, $input, $organization, $settings, $zone, &$anomalies) {
                        $this->checkZone($zone, $settings, $input, $anomalies);
                        $session = $this->applyTransition($employee, $input, $organization, $settings, $anomalies);

                        return [$session, $this->captureStatus($input, $settings, $anomalies)];
                    });
                } catch (AttendanceRefused $refused) {
                    if (! $input->wasOffline) {
                        throw $refused;
                    }

                    return $this->storeConflict($device, $who, $input, $organization, $refused->reason, $refused->getMessage(), $storedPath);
                }

                $skew = $this->skew($input);
                if ($skew !== null && abs($skew) > $settings->clock_skew_threshold_seconds) {
                    $anomalies[] = ['suspicious_clock', 'medium', ['skew_seconds' => $skew]];
                }

                $gps = $settings->gps_enabled && $input->latitude !== null && $input->longitude !== null;

                $log = new AttendanceLog;
                $log->forceFill([
                    'event_uuid' => $input->eventUuid,
                    'organization_id' => $organization->id,
                    'employee_id' => $employee->id,
                    'badge_id' => $badge?->id,
                    'identification_method' => $input->identificationMethod,
                    'device_id' => $device->id,
                    'work_session_id' => $session->id,
                    'event_type' => $input->type,
                    'selection_mode' => $input->selectionMode,
                    'occurred_at' => $input->occurredAt,
                    'received_at' => now(),
                    'device_sequence' => $input->deviceSequence,
                    'sync_batch_id' => $input->syncBatchId,
                    'was_offline' => $input->wasOffline,
                    'registry_stale' => $input->registryStale,
                    'clock_skew_seconds' => $skew,
                    'latitude' => $gps ? $input->latitude : null,
                    'longitude' => $gps ? $input->longitude : null,
                    'gps_accuracy_m' => $gps ? $input->gpsAccuracy : null,
                    'gps_captured_at' => $gps ? $input->gpsCapturedAt : null,
                    'zone_status' => $zone['status'] ?? null,
                    'zone_distance_m' => $zone['distance'] ?? null,
                    'capture_status' => $captureStatus,
                    'processing_status' => 'accepted',
                ])->save();

                if ($captureStatus === 'captured' && $input->photo) {
                    $storedPath = $this->storePhoto($log, $input, $settings);
                }

                foreach ($anomalies as [$type, $severity, $details]) {
                    $anomaly = new AttendanceAnomaly;
                    $anomaly->forceFill([
                        'organization_id' => $organization->id,
                        'employee_id' => $employee->id,
                        'attendance_log_id' => $log->id,
                        'work_session_id' => $session->id,
                        'device_id' => $device->id,
                        'anomaly_type' => $type,
                        'severity' => $severity,
                        'details' => $details ?: null,
                    ])->save();
                }

                if ($gps) {
                    $this->rememberDevicePosition($device, $input);
                }
                $this->recompute($session, $employee, $organization, $settings);

                return ['status' => 'accepted', 'log' => $log->setRelation('workSession', $session)];
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * Pointage hors ligne refusé par les règles serveur (badge révoqué entre-temps, double arrivée…) :
     * l'événement n'est jamais perdu. Il est conservé en « conflit », hors calculs, et signalé aux RH (cahier §7.3).
     *
     * @return array{status: 'conflict'|'duplicate', log: AttendanceLog}
     */
    public function recordConflict(Device $device, EmployeeBadge|Employee $who, AttendanceInput $input, string $reason, string $message): array
    {
        if ($existing = $this->existing($device, $input->eventUuid)) {
            return ['status' => 'duplicate', 'log' => $existing];
        }
        $storedPath = null;

        try {
            return DB::transaction(function () use ($device, $who, $input, $reason, $message, &$storedPath) {
                DB::select('select pg_advisory_xact_lock(43, ?)', [$who instanceof EmployeeBadge ? $who->employee_id : $who->id]);
                if ($existing = $this->existing($device, $input->eventUuid)) {
                    return ['status' => 'duplicate', 'log' => $existing];
                }
                /** @var Organization $organization */
                $organization = Organization::query()->findOrFail($device->organization_id);

                return $this->storeConflict($device, $who, $input, $organization, $reason, $message, $storedPath);
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    /** @return array{status: 'conflict', log: AttendanceLog} */
    private function storeConflict(Device $device, EmployeeBadge|Employee $who, AttendanceInput $input, Organization $organization, string $reason, string $message, ?string &$storedPath): array
    {
        $badge = $who instanceof EmployeeBadge ? $who : null;
        $employeeId = $who instanceof EmployeeBadge ? $who->employee_id : $who->id;
        if (AttendanceLog::withoutGlobalScopes()->where('device_id', $device->id)->where('device_sequence', $input->deviceSequence)->exists()) {
            throw new AttendanceRefused('sequence_reused', 'Numéro de séquence déjà utilisé par ce kiosque.', status: 409);
        }
        /** @var OrganizationSettings $settings */
        $settings = OrganizationSettings::withoutGlobalScopes()->where('organization_id', $organization->id)->firstOrFail();
        $serviceDate = $input->occurredAt->setTimezone($organization->timezone)->toDateString();
        $session = WorkSession::withoutGlobalScopes()->where('employee_id', $employeeId)->whereDate('service_date', $serviceDate)->first();
        $keepPhoto = $input->photo !== null && ($input->type->needsPhoto() || $input->identificationMethod === 'pin');
        $gps = $settings->gps_enabled && $input->latitude !== null && $input->longitude !== null;
        $zone = ZoneCheck::evaluate($device, $settings, $input->latitude, $input->longitude, $input->gpsAccuracy);

        $log = new AttendanceLog;
        $log->forceFill([
            'event_uuid' => $input->eventUuid,
            'organization_id' => $organization->id,
            'employee_id' => $employeeId,
            'badge_id' => $badge?->id,
            'identification_method' => $input->identificationMethod,
            'device_id' => $device->id,
            'work_session_id' => $session?->id,
            'sync_batch_id' => $input->syncBatchId,
            'event_type' => $input->type,
            'selection_mode' => $input->selectionMode,
            'occurred_at' => $input->occurredAt,
            'received_at' => now(),
            'device_sequence' => $input->deviceSequence,
            'was_offline' => true,
            'registry_stale' => $input->registryStale,
            'clock_skew_seconds' => $this->skew($input),
            'latitude' => $gps ? $input->latitude : null,
            'longitude' => $gps ? $input->longitude : null,
            'gps_accuracy_m' => $gps ? $input->gpsAccuracy : null,
            'gps_captured_at' => $gps ? $input->gpsCapturedAt : null,
            'zone_status' => $zone['status'] ?? null,
            'zone_distance_m' => $zone['distance'] ?? null,
            'capture_status' => $keepPhoto ? 'captured' : ($input->type->needsPhoto() && $settings->photo_required ? 'missing' : 'not_required'),
            'processing_status' => 'conflict',
            'rejection_reason' => substr($reason, 0, 40),
        ])->save();

        if ($keepPhoto) {
            $storedPath = $this->storePhoto($log, $input, $settings);
        }

        $anomaly = new AttendanceAnomaly;
        $anomaly->forceFill([
            'organization_id' => $organization->id,
            'employee_id' => $employeeId,
            'attendance_log_id' => $log->id,
            'work_session_id' => $session?->id,
            'device_id' => $device->id,
            'anomaly_type' => 'sync_conflict',
            'severity' => 'high',
            'details' => ['reason' => $reason, 'message' => $message, 'event_type' => $input->type->value, 'occurred_at' => $input->occurredAt->toIso8601String()],
        ])->save();

        return ['status' => 'conflict', 'log' => $log->setRelation('workSession', $session)];
    }

    /** Écart d'horloge : mesuré à la réception en ligne, déclaré par la tablette (dernier contact serveur) hors ligne. */
    private function skew(AttendanceInput $input): ?int
    {
        return $input->wasOffline ? $input->clockOffsetSeconds : (int) round($input->occurredAt->diffInSeconds(now(), false)) * -1;
    }

    /** État de présence actuel et actions proposées au kiosque. */
    public function presence(Employee $employee, Organization $organization, OrganizationSettings $settings, ?CarbonImmutable $at = null): PresenceState
    {
        $at ??= CarbonImmutable::now();
        $open = $this->openSession($employee, $at);

        if ($open?->state === SessionState::Working) {
            return new PresenceState('working', null, [AttendanceEventType::BreakStart, AttendanceEventType::Departure], $open);
        }
        if ($open?->state === SessionState::OnBreak) {
            $allowed = [AttendanceEventType::BreakEnd];
            if ($settings->break_on_departure_policy === 'auto_close') {
                $allowed[] = AttendanceEventType::Departure;
            }

            return new PresenceState('on_break', AttendanceEventType::BreakEnd, $allowed, $open);
        }

        $today = $at->setTimezone($organization->timezone)->toDateString();
        $closed = WorkSession::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('service_date', $today)->first();
        if ($closed) {
            return new PresenceState('closed', null, [], $closed);
        }

        // Le départ sans arrivée reste possible, comme exception signalée aux RH.
        return new PresenceState('absent', AttendanceEventType::Arrival, [AttendanceEventType::Arrival, AttendanceEventType::Departure], null);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: array<string, mixed>}>  $anomalies
     */
    private function applyTransition(Employee $employee, AttendanceInput $input, Organization $organization, OrganizationSettings $settings, array &$anomalies): WorkSession
    {
        $at = $input->occurredAt;
        $open = $this->openSession($employee, $at);
        $timeLabel = fn (WorkSession $s, string $field) => $s->{$field}?->setTimezone($organization->timezone)->format('H:i');

        switch ($input->type) {
            case AttendanceEventType::Arrival:
                if ($open) {
                    throw new AttendanceRefused('already_arrived', 'Arrivée déjà enregistrée à '.$timeLabel($open, 'opened_at').'.', ['state' => $open->state->value]);
                }
                $serviceDate = $at->setTimezone($organization->timezone)->toDateString();
                $this->refuseIfClosed($employee, $serviceDate, $organization);

                $session = $this->newSession($employee, $serviceDate, $organization, $settings, $anomalies);
                $session->forceFill(['state' => SessionState::Working, 'opened_at' => $at])->save();

                return $session;

            case AttendanceEventType::BreakStart:
                if (! $open) {
                    throw new AttendanceRefused('not_arrived', 'Aucune arrivée enregistrée : pointez d\'abord votre arrivée.', ['state' => 'absent']);
                }
                if ($open->state === SessionState::OnBreak) {
                    throw new AttendanceRefused('already_on_break', 'Une pause est déjà en cours.', ['state' => 'on_break']);
                }
                $open->forceFill(['state' => SessionState::OnBreak])->save();

                return $open;

            case AttendanceEventType::BreakEnd:
                if (! $open || $open->state !== SessionState::OnBreak) {
                    throw new AttendanceRefused('no_open_break', 'Aucune pause en cours.', ['state' => $open ? 'working' : 'absent']);
                }
                $open->forceFill(['state' => SessionState::Working])->save();

                return $open;

            case AttendanceEventType::Departure:
                if ($open) {
                    if ($open->state === SessionState::OnBreak && $settings->break_on_departure_policy !== 'auto_close') {
                        throw new AttendanceRefused('break_open', 'Pause en cours : pointez d\'abord le retour de pause.', ['state' => 'on_break']);
                    }
                    $open->forceFill(['state' => SessionState::Closed, 'closed_at' => $at])->save();

                    return $open;
                }

                // Départ sans arrivée : accepté comme exception (§4.4), avec anomalie.
                $serviceDate = $this->departureServiceDate($employee, $at, $organization, $settings);
                $this->refuseIfClosed($employee, $serviceDate, $organization);
                $session = $this->newSession($employee, $serviceDate, $organization, $settings, $anomalies);
                $session->forceFill(['state' => SessionState::Closed, 'closed_at' => $at])->save();
                $anomalies[] = ['departure_without_arrival', 'high', []];

                return $session;
        }
    }

    /** @param list<array{0: string, 1: string, 2: array<string, mixed>}> $anomalies */
    public function newSession(Employee $employee, string $serviceDate, Organization $organization, OrganizationSettings $settings, array &$anomalies): WorkSession
    {
        $expected = $this->schedules->for($employee, $serviceDate, $organization->timezone, $settings);
        if (! $expected) {
            $anomalies[] = ['off_schedule', 'low', ['service_date' => $serviceDate]];
        }

        $session = new WorkSession;
        $session->forceFill([
            'organization_id' => $organization->id,
            'employee_id' => $employee->id,
            'service_date' => $serviceDate,
            'work_schedule_id' => $expected?->schedule->id,
            'expected_start' => $expected?->start,
            'expected_end' => $expected?->end,
            'is_off_schedule' => $expected === null,
        ]);

        return $session;
    }

    private function refuseIfClosed(Employee $employee, string $serviceDate, Organization $organization): void
    {
        $closed = WorkSession::withoutGlobalScopes()->where('employee_id', $employee->id)->whereDate('service_date', $serviceDate)->first();
        if ($closed) {
            $time = $closed->closed_at?->setTimezone($organization->timezone)->format('H:i');
            throw new AttendanceRefused('already_departed', $time ? "Départ déjà enregistré aujourd'hui à {$time}." : 'Journée déjà clôturée.', ['state' => 'closed']);
        }
    }

    private function openSession(Employee $employee, CarbonImmutable $at): ?WorkSession
    {
        return WorkSession::withoutGlobalScopes()
            ->where('employee_id', $employee->id)
            ->whereIn('state', [SessionState::Working->value, SessionState::OnBreak->value])
            ->where('opened_at', '<=', $at)
            ->where('opened_at', '>', $at->subHours(self::MAX_OPEN_SESSION_HOURS))
            ->orderByDesc('opened_at')
            ->first();
    }

    /** Date de service d'un départ sans arrivée : la veille si un horaire de nuit vient de se terminer (§5.5). */
    private function departureServiceDate(Employee $employee, CarbonImmutable $at, Organization $organization, OrganizationSettings $settings): string
    {
        $local = $at->setTimezone($organization->timezone);
        $yesterday = $local->subDay()->toDateString();
        $expected = $this->schedules->for($employee, $yesterday, $organization->timezone, $settings);

        if ($expected && $expected->end->toDateString() !== $expected->start->toDateString()
            && $at->lessThanOrEqualTo($expected->end->addHours(self::NIGHT_DEPARTURE_GRACE_HOURS))) {
            return $yesterday;
        }

        return $local->toDateString();
    }

    /**
     * Politique « warn » : le pointage compte, les RH sont prévenus. Politique « block » : refus si la tablette
     * est clairement hors zone. Sans position, rien n'est bloqué (cahier §4.6), mais en « block » c'est signalé.
     *
     * @param  array{status: string, distance: int|null}|null  $zone
     * @param  list<array{0: string, 1: string, 2: array<string, mixed>}>  $anomalies
     */
    private function checkZone(?array $zone, OrganizationSettings $settings, AttendanceInput $input, array &$anomalies): void
    {
        if ($zone === null) {
            return;
        }
        $details = ['distance_m' => $zone['distance'], 'accuracy_m' => $input->gpsAccuracy !== null ? (int) round($input->gpsAccuracy) : null];
        if ($zone['status'] === 'outside') {
            if ($settings->geofence_policy === 'block') {
                throw new AttendanceRefused('out_of_zone', 'Cette tablette n’est pas à son emplacement habituel. Pointage refusé : prévenez les RH.', ['distance_m' => $zone['distance']]);
            }
            $anomalies[] = ['out_of_zone', 'medium', $details];
        } elseif ($zone['status'] === 'no_position' && $settings->geofence_policy === 'block') {
            $anomalies[] = ['out_of_zone', 'low', ['reason' => 'no_position']];
        }
    }

    /** Dernière position connue de la tablette, montrée sur la page Kiosques. */
    private function rememberDevicePosition(Device $device, AttendanceInput $input): void
    {
        $capturedAt = $input->gpsCapturedAt ?? $input->occurredAt;
        if ($device->last_gps_at !== null && $device->last_gps_at->gte($capturedAt)) {
            return;
        }
        $device->forceFill([
            'last_latitude' => $input->latitude,
            'last_longitude' => $input->longitude,
            'last_gps_accuracy_m' => $input->gpsAccuracy,
            'last_gps_at' => $capturedAt,
        ])->saveQuietly();
    }

    /** @param list<array{0: string, 1: string, 2: array<string, mixed>}> $anomalies */
    private function captureStatus(AttendanceInput $input, OrganizationSettings $settings, array &$anomalies): string
    {
        // Sans badge, la photo est la seule preuve d'identité : obligatoire pour chaque pointage par code PIN.
        if ($input->identificationMethod === 'pin') {
            if (! $input->photo) {
                throw new AttendanceRefused('photo_required', 'Sans badge, la photo est obligatoire. Regardez la caméra et réessayez.');
            }
            $anomalies[] = ['pin_punch', 'low', []];

            return 'captured';
        }
        if (! $input->type->needsPhoto() || ! $settings->photo_required) {
            return 'not_required';
        }
        if ($input->photo) {
            return 'captured';
        }
        if ($settings->photo_missing_policy === 'block') {
            throw new AttendanceRefused('photo_required', 'La photo est obligatoire. Regardez la caméra et réessayez.');
        }
        $anomalies[] = ['missing_photo', 'medium', []];

        return 'missing';
    }

    private function storePhoto(AttendanceLog $log, AttendanceInput $input, OrganizationSettings $settings): string
    {
        $file = $input->photo;
        assert($file !== null);
        $contents = (string) file_get_contents($file->getRealPath());
        $size = @getimagesizefromstring($contents) ?: [null, null];

        $path = sprintf('attendance/%d/%s/%s.jpg', $log->organization_id, $input->occurredAt->format('Y/m'), $log->event_uuid);
        Storage::disk('local')->put($path, $contents);

        $photo = new AttendancePhoto;
        $photo->forceFill([
            'organization_id' => $log->organization_id,
            'attendance_log_id' => $log->id,
            'storage_disk' => 'local_private',
            'private_path' => $path,
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($contents),
            'width' => $size[0],
            'height' => $size[1],
            'sha256' => hash('sha256', $contents),
            'captured_at' => $input->occurredAt,
            'uploaded_at' => now(),
            'status' => 'stored',
            'purge_due_at' => $input->occurredAt->addDays($settings->photo_retention_days),
        ])->save();

        return $path;
    }

    /**
     * Chronologie effective d'une session : événements bruts du kiosque, heures corrigées par les
     * régularisations appliquées, et événements ajoutés par régularisation. Les valeurs sources restent en base.
     *
     * @return list<array{type: AttendanceEventType, time: CarbonImmutable, source: 'kiosk'|'adjustment', log: AttendanceLog|null, adjustment: AttendanceAdjustment|null, original_time: CarbonImmutable|null}>
     */
    public function timeline(WorkSession $session): array
    {
        $logs = AttendanceLog::withoutGlobalScopes()->with('photo')->where('work_session_id', $session->id)
            ->where('processing_status', 'accepted')->orderBy('occurred_at')->orderBy('id')->get();
        $adjustments = AttendanceAdjustment::withoutGlobalScopes()->with('author:id,name')
            ->where('work_session_id', $session->id)->where('approval_state', 'applied')->orderBy('id')->get();

        $events = [];
        foreach ($logs as $log) {
            // La dernière régularisation de cet événement fait foi.
            $fix = $adjustments->where('source_attendance_log_id', $log->id)->last();
            $events[] = [
                'type' => $log->event_type,
                'time' => CarbonImmutable::instance($fix ? $fix->corrected_time : $log->occurred_at),
                'source' => 'kiosk',
                'log' => $log,
                'adjustment' => $fix,
                'original_time' => $fix ? CarbonImmutable::instance($log->occurred_at) : null,
            ];
        }
        foreach ($adjustments->whereNull('source_attendance_log_id') as $adjustment) {
            $events[] = [
                'type' => $adjustment->event_type,
                'time' => CarbonImmutable::instance($adjustment->corrected_time),
                'source' => 'adjustment',
                'log' => null,
                'adjustment' => $adjustment,
                'original_time' => null,
            ];
        }
        usort($events, fn ($a, $b) => $a['time'] <=> $b['time']);

        return $events;
    }

    /** Recalcule une session après une régularisation. */
    public function recomputeSession(WorkSession $session): void
    {
        $employee = Employee::withoutGlobalScopes()->findOrFail($session->employee_id);
        $organization = Organization::query()->findOrFail($session->organization_id);
        $settings = OrganizationSettings::withoutGlobalScopes()->where('organization_id', $organization->id)->firstOrFail();
        $this->recompute($session, $employee, $organization, $settings);
    }

    /** Heures d'arrivée et de départ, état, retard, départ anticipé, pauses et durée nette, à partir de la chronologie effective (§5.3 à §5.6). */
    private function recompute(WorkSession $session, Employee $employee, Organization $organization, OrganizationSettings $settings): void
    {
        $events = $this->timeline($session);

        $arrival = null;
        $departure = null;
        $breakSeconds = 0;
        $breakStart = null;
        foreach ($events as $e) {
            match ($e['type']) {
                AttendanceEventType::Arrival => $arrival ??= $e['time'],
                AttendanceEventType::Departure => $departure = $e['time'],
                AttendanceEventType::BreakStart => $breakStart ??= $e['time'],
                AttendanceEventType::BreakEnd => null,
            };
            if ($e['type'] === AttendanceEventType::BreakEnd && $breakStart) {
                $breakSeconds += $breakStart->diffInSeconds($e['time']);
                $breakStart = null;
            }
        }
        // Pause fermée automatiquement au départ, si l'organisation l'a choisi.
        if ($breakStart && $departure && $settings->break_on_departure_policy === 'auto_close') {
            $breakSeconds += $breakStart->diffInSeconds($departure);
            $breakStart = null;
        }

        $state = match (true) {
            $departure !== null => SessionState::Closed,
            $breakStart !== null => SessionState::OnBreak,
            default => SessionState::Working,
        };

        $expected = $session->expected_start || $session->expected_end
            ? $this->schedules->for($employee, $session->service_date->toDateString(), $organization->timezone, $settings)
            : null;

        $late = 0;
        $over = 0;
        if ($arrival && $session->expected_start) {
            $late = max(0, intdiv((int) $session->expected_start->diffInSeconds($arrival, false), 60));
            $over = max(0, $late - ($expected->lateToleranceMinutes ?? $settings->late_tolerance_minutes));
        }

        $early = null;
        if ($departure && $session->expected_end && $settings->early_leave_enabled) {
            $gap = intdiv((int) $departure->diffInSeconds($session->expected_end, false), 60);
            $tolerance = $expected->earlyLeaveToleranceMinutes ?? $settings->early_leave_tolerance_minutes;
            $early = $gap > $tolerance ? $gap : 0;
        }

        $complete = $arrival !== null && $departure !== null && $breakStart === null;
        $net = $complete ? intdiv((int) $arrival->diffInSeconds($departure) - (int) $breakSeconds, 60) : null;

        $session->forceFill([
            'state' => $state,
            'opened_at' => $arrival,
            'closed_at' => $departure,
            'late_minutes' => $late,
            'late_over_tolerance_minutes' => $over,
            'early_leave_minutes' => $early,
            'break_minutes' => intdiv((int) $breakSeconds, 60),
            'net_minutes' => $net,
            'is_complete' => $complete,
        ])->save();
    }

    private function existing(Device $device, string $uuid): ?AttendanceLog
    {
        $log = AttendanceLog::withoutGlobalScopes()->with('workSession')->where('event_uuid', $uuid)->first();
        if ($log && $log->device_id !== $device->id) {
            throw new AttendanceRefused('event_uuid_conflict', 'Identifiant d\'événement déjà utilisé.', status: 409);
        }

        return $log;
    }
}
