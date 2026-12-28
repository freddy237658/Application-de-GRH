<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceEventType;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\User;
use App\Models\WorkSession;
use App\Services\Attendance\AttendanceRecorder;
use App\Services\Attendance\AttendanceRefused;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Régularisation (cahier §6.2) : corrige l'heure d'un pointage ou ajoute un pointage oublié.
 * L'événement brut n'est jamais modifié ; la session est recalculée à partir de la chronologie effective.
 */
class AdjustAttendanceAction
{
    public function __construct(
        private readonly AttendanceRecorder $recorder,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(
        User $author,
        Employee $employee,
        AttendanceEventType $type,
        CarbonImmutable $correctedTime,
        string $reason,
        ?string $serviceDate = null,
        ?AttendanceLog $source = null,
    ): AttendanceAdjustment {
        return DB::transaction(function () use ($author, $employee, $type, $correctedTime, $reason, $serviceDate, $source) {
            DB::select('select pg_advisory_xact_lock(43, ?)', [$employee->id]);

            /** @var Organization $organization */
            $organization = Organization::query()->findOrFail($employee->organization_id);

            if ($source) {
                if ($source->employee_id !== $employee->id || $source->event_type !== $type) {
                    throw new AttendanceRefused('source_mismatch', 'Le pointage corrigé ne correspond pas à cet employé ou à ce type.');
                }
                /** @var WorkSession $session */
                $session = WorkSession::query()->findOrFail($source->work_session_id);
            } else {
                $serviceDate ??= $correctedTime->setTimezone($organization->timezone)->toDateString();
                $session = WorkSession::query()->where('employee_id', $employee->id)->whereDate('service_date', $serviceDate)->first();
                if (! $session) {
                    $settings = OrganizationSettings::query()->firstOrFail();
                    $ignored = [];
                    $session = $this->recorder->newSession($employee, $serviceDate, $organization, $settings, $ignored);
                    $session->forceFill(['state' => 'working'])->save();
                }
            }

            $this->checkTime($session, $correctedTime, $organization);

            // Une arrivée ou un départ déjà présents se corrigent, ils ne se doublent pas.
            $timeline = $this->recorder->timeline($session);
            if (! $source && in_array($type, [AttendanceEventType::Arrival, AttendanceEventType::Departure], true)
                && collect($timeline)->contains(fn ($e) => $e['type'] === $type)) {
                throw new AttendanceRefused('use_correction', $type === AttendanceEventType::Arrival
                    ? 'Une arrivée existe déjà pour cette journée : corrigez son heure.'
                    : 'Un départ existe déjà pour cette journée : corrigez son heure.');
            }

            $original = null;
            if ($source) {
                $current = collect($timeline)->first(fn ($e) => $e['log']?->id === $source->id);
                $original = $current['time'] ?? CarbonImmutable::instance($source->occurred_at);
            }

            $adjustment = new AttendanceAdjustment;
            $adjustment->forceFill([
                'organization_id' => $employee->organization_id,
                'employee_id' => $employee->id,
                'work_session_id' => $session->id,
                'source_attendance_log_id' => $source?->id,
                'service_date' => $session->service_date->toDateString(),
                'event_type' => $type,
                'original_time' => $original,
                'corrected_time' => $correctedTime,
                'reason' => $reason,
                'author_id' => $author->id,
                'approval_state' => 'applied',
            ])->save();

            $this->recorder->recomputeSession($session);

            $this->audit->log('attendance.adjusted', $adjustment, before: $original ? ['time' => $original->toIso8601String()] : null, after: [
                'employee' => $employee->employee_number,
                'service_date' => $adjustment->service_date->toDateString(),
                'event_type' => $type->value,
                'time' => $correctedTime->toIso8601String(),
                'reason' => $reason,
            ], actor: $author);

            return $adjustment;
        });
    }

    /** L'heure corrigée doit rester dans la journée de service (jusqu'au lendemain midi pour un horaire de nuit). */
    private function checkTime(WorkSession $session, CarbonImmutable $time, Organization $organization): void
    {
        $start = CarbonImmutable::parse($session->service_date->toDateString(), $organization->timezone)->startOfDay();
        if ($time->lt($start) || $time->gt($start->addHours(36))) {
            throw new AttendanceRefused('time_out_of_day', 'L\'heure corrigée doit appartenir à la journée de service (ou à la nuit suivante).');
        }
        if ($time->isFuture()) {
            throw new AttendanceRefused('time_in_future', 'L\'heure corrigée ne peut pas être dans le futur.');
        }
    }
}
