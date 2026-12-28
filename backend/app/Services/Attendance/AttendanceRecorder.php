<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceEventType;
use App\Enums\SessionState;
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
    public function record(Device $device, EmployeeBadge $badge, AttendanceInput $input): array
    {
        if ($existing = $this->existing($device, $input->eventUuid)) {
            return ['status' => 'duplicate', 'log' => $existing];
        }

        $storedPath = null;

        try {
            return DB::transaction(function () use ($device, $badge, $input, &$storedPath) {
                $employee = $badge->employee;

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
                [$session, $autoClosedBreak] = $this->applyTransition($employee, $input, $organization, $settings, $anomalies);

                $captureStatus = $this->captureStatus($input, $settings, $anomalies);

                $skew = $input->wasOffline ? null : (int) round($input->occurredAt->diffInSeconds(now(), false)) * -1;
                if ($skew !== null && abs($skew) > $settings->clock_skew_threshold_seconds) {
                    $anomalies[] = ['suspicious_clock', 'medium', ['skew_seconds' => $skew]];
                }

                $gps = $settings->gps_enabled && $input->latitude !== null && $input->longitude !== null;

                $log = new AttendanceLog;
                $log->forceFill([
                    'event_uuid' => $input->eventUuid,
                    'organization_id' => $organization->id,
                    'employee_id' => $employee->id,
                    'badge_id' => $badge->id,
                    'device_id' => $device->id,
                    'work_session_id' => $session->id,
                    'event_type' => $input->type,
                    'selection_mode' => $input->selectionMode,
                    'occurred_at' => $input->occurredAt,
                    'received_at' => now(),
                    'device_sequence' => $input->deviceSequence,
                    'was_offline' => $input->wasOffline,
                    'registry_stale' => $input->registryStale,
                    'clock_skew_seconds' => $skew,
                    'latitude' => $gps ? $input->latitude : null,
                    'longitude' => $gps ? $input->longitude : null,
                    'gps_accuracy_m' => $gps ? $input->gpsAccuracy : null,
                    'gps_captured_at' => $gps ? $input->gpsCapturedAt : null,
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

                $this->recompute($session, $employee, $organization, $settings, $autoClosedBreak);

                return ['status' => 'accepted', 'log' => $log->setRelation('workSession', $session)];
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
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
     * @return array{0: WorkSession, 1: bool}
     */
    private function applyTransition(Employee $employee, AttendanceInput $input, Organization $organization, OrganizationSettings $settings, array &$anomalies): array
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

                return [$session, false];

            case AttendanceEventType::BreakStart:
                if (! $open) {
                    throw new AttendanceRefused('not_arrived', 'Aucune arrivée enregistrée : pointez d\'abord votre arrivée.', ['state' => 'absent']);
                }
                if ($open->state === SessionState::OnBreak) {
                    throw new AttendanceRefused('already_on_break', 'Une pause est déjà en cours.', ['state' => 'on_break']);
                }
                $open->forceFill(['state' => SessionState::OnBreak])->save();

                return [$open, false];

            case AttendanceEventType::BreakEnd:
                if (! $open || $open->state !== SessionState::OnBreak) {
                    throw new AttendanceRefused('no_open_break', 'Aucune pause en cours.', ['state' => $open ? 'working' : 'absent']);
                }
                $open->forceFill(['state' => SessionState::Working])->save();

                return [$open, false];

            case AttendanceEventType::Departure:
                if ($open) {
                    $autoClose = false;
                    if ($open->state === SessionState::OnBreak) {
                        if ($settings->break_on_departure_policy !== 'auto_close') {
                            throw new AttendanceRefused('break_open', 'Pause en cours : pointez d\'abord le retour de pause.', ['state' => 'on_break']);
                        }
                        $autoClose = true;
                    }
                    $open->forceFill(['state' => SessionState::Closed, 'closed_at' => $at])->save();

                    return [$open, $autoClose];
                }

                // Départ sans arrivée : accepté comme exception (§4.4), avec anomalie.
                $serviceDate = $this->departureServiceDate($employee, $at, $organization, $settings);
                $this->refuseIfClosed($employee, $serviceDate, $organization);
                $session = $this->newSession($employee, $serviceDate, $organization, $settings, $anomalies);
                $session->forceFill(['state' => SessionState::Closed, 'closed_at' => $at])->save();
                $anomalies[] = ['departure_without_arrival', 'high', []];

                return [$session, false];
        }
    }

    /** @param list<array{0: string, 1: string, 2: array<string, mixed>}> $anomalies */
    private function newSession(Employee $employee, string $serviceDate, Organization $organization, OrganizationSettings $settings, array &$anomalies): WorkSession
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

    /** @param list<array{0: string, 1: string, 2: array<string, mixed>}> $anomalies */
    private function captureStatus(AttendanceInput $input, OrganizationSettings $settings, array &$anomalies): string
    {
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

    /** Retard, départ anticipé, pauses et durée nette, recalculés à partir des événements bruts (§5.3 à §5.6). */
    private function recompute(WorkSession $session, Employee $employee, Organization $organization, OrganizationSettings $settings, bool $autoClosedBreak): void
    {
        $logs = AttendanceLog::withoutGlobalScopes()->where('work_session_id', $session->id)
            ->where('processing_status', 'accepted')->orderBy('occurred_at')->orderBy('id')->get();

        $breakSeconds = 0;
        $breakStart = null;
        foreach ($logs as $log) {
            if ($log->event_type === AttendanceEventType::BreakStart) {
                $breakStart = $log->occurred_at;
            } elseif ($log->event_type === AttendanceEventType::BreakEnd && $breakStart) {
                $breakSeconds += $breakStart->diffInSeconds($log->occurred_at);
                $breakStart = null;
            }
        }
        // Pause fermée automatiquement au départ, si l'organisation l'a choisi.
        if ($breakStart && $autoClosedBreak && $session->closed_at) {
            $breakSeconds += $breakStart->diffInSeconds($session->closed_at);
            $breakStart = null;
        }

        $expected = $session->expected_start
            ? $this->schedules->for($employee, $session->service_date->toDateString(), $organization->timezone, $settings)
            : null;

        $late = 0;
        $over = 0;
        if ($session->opened_at && $session->expected_start) {
            $late = max(0, intdiv((int) $session->expected_start->diffInSeconds($session->opened_at, false), 60));
            $over = max(0, $late - ($expected->lateToleranceMinutes ?? $settings->late_tolerance_minutes));
        }

        $early = null;
        if ($session->closed_at && $session->expected_end && $settings->early_leave_enabled) {
            $gap = intdiv((int) $session->closed_at->diffInSeconds($session->expected_end, false), 60);
            $tolerance = $expected->earlyLeaveToleranceMinutes ?? $settings->early_leave_tolerance_minutes;
            $early = $gap > $tolerance ? $gap : 0;
        }

        $complete = $session->opened_at !== null && $session->closed_at !== null && $breakStart === null;
        $net = $complete ? intdiv((int) $session->opened_at->diffInSeconds($session->closed_at) - (int) $breakSeconds, 60) : null;

        $session->forceFill([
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
