<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AttendanceEventType;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAnomaly;
use App\Models\AttendanceJustification;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\WorkSession;
use App\Services\Attendance\AttendanceRecorder;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Journées de travail : retards, départs anticipés, fiche d'une journée et historique d'un employé. */
class SessionController extends Controller
{
    public function __construct(private readonly CurrentOrganization $current, private readonly AttendanceRecorder $recorder) {}

    /** Retards (kind=late) ou départs anticipés (kind=early) sur une période, avec l'état de leur justification. */
    public function punctuality(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:late,early'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before:'.CarbonImmutable::parse((string) $request->input('from', 'now'))->addDays(93)->toDateString()],
            'department' => ['nullable', 'uuid'],
        ], ['to.before' => 'Période limitée à trois mois.']);
        $late = $data['kind'] === 'late';

        $query = WorkSession::query()
            ->with(['employee:id,organization_id,public_id,first_name,last_name,employee_number,department_id', 'employee.department:id,name'])
            ->whereBetween('service_date', [$data['from'], $data['to']])
            ->when($late, fn (Builder $q) => $q->where('late_over_tolerance_minutes', '>', 0), fn (Builder $q) => $q->where('early_leave_minutes', '>', 0))
            ->orderByDesc('service_date')->orderByDesc($late ? 'late_minutes' : 'early_leave_minutes');
        if (! empty($data['department'])) {
            $query->whereHas('employee.department', fn ($q) => $q->where('public_id', $data['department']));
        }
        $sessions = $query->limit(500)->get();

        $type = $late ? AttendanceEventType::Arrival : AttendanceEventType::Departure;
        $logs = AttendanceLog::query()->with('justifications')
            ->whereIn('work_session_id', $sessions->pluck('id'))->where('event_type', $type)->where('processing_status', 'accepted')
            ->orderBy('occurred_at')->get()->groupBy('work_session_id');

        $rows = $sessions->map(function (WorkSession $s) use ($logs, $late) {
            /** @var AttendanceLog|null $log */
            $log = $late ? $logs->get($s->id)?->first() : $logs->get($s->id)?->last();
            $justification = $log?->justifications->firstWhere('kind', $late ? 'late' : 'early_leave');

            return [
                'session' => $s->public_id,
                'service_date' => $s->service_date->toDateString(),
                'employee' => $this->employee($s->employee),
                'expected' => ($late ? $s->expected_start : $s->expected_end)?->toIso8601String(),
                'actual' => ($late ? $s->opened_at : $s->closed_at)?->toIso8601String(),
                'minutes' => $late ? $s->late_minutes : (int) $s->early_leave_minutes,
                'over_tolerance_minutes' => $late ? $s->late_over_tolerance_minutes : null,
                'event' => $log?->event_uuid,
                'justification' => $justification ? ['id' => $justification->public_id, 'status' => $justification->status, 'status_label' => AttendanceJustification::STATUSES[$justification->status], 'reason' => $justification->reason] : null,
            ];
        });

        return response()->json([
            'data' => $rows->values(),
            'summary' => [
                'count' => $rows->count(),
                'minutes' => $rows->sum('minutes'),
                'employees' => $rows->pluck('employee.id')->unique()->count(),
                'unjustified' => $rows->whereNull('justification')->count(),
            ],
        ]);
    }

    /** Fiche d'une journée : chronologie effective (pointages bruts, corrections, ajouts), anomalies et motifs. */
    public function show(WorkSession $session): JsonResponse
    {
        $session->load(['employee.department']);
        $timeline = collect($this->recorder->timeline($session));
        $logIds = $timeline->pluck('log')->filter()->map(fn (AttendanceLog $l) => $l->id);

        return response()->json([
            'data' => [
                ...$this->sessionSummary($session),
                'employee' => $this->employee($session->employee),
                'timeline' => $timeline->map(fn ($e) => [
                    'type' => $e['type']->value,
                    'type_label' => $e['type']->label(),
                    'time' => $e['time']->toIso8601String(),
                    'source' => $e['source'],
                    'event' => $e['log']?->event_uuid,
                    'device_time' => $e['log']?->occurred_at->toIso8601String(),
                    'received_at' => $e['log']?->received_at->toIso8601String(),
                    'capture_status' => $e['log']?->capture_status,
                    'was_offline' => $e['log']->was_offline ?? false,
                    'identification' => $e['log']->identification_method ?? null,
                    'zone' => isset($e['log']->zone_status) ? ['status' => $e['log']->zone_status, 'distance_m' => $e['log']->zone_distance_m] : null,
                    'has_photo' => $e['log']?->photo?->status === 'stored',
                    'original_time' => $e['original_time']?->toIso8601String(),
                    'adjustment' => $e['adjustment'] ? [
                        'id' => $e['adjustment']->public_id,
                        'reason' => $e['adjustment']->reason,
                        'author' => $e['adjustment']->author->name,
                        'at' => $e['adjustment']->created_at?->toIso8601String(),
                    ] : null,
                ])->values(),
                'anomalies' => AttendanceAnomaly::query()->with(['employee', 'workSession', 'device', 'resolver'])
                    ->where('work_session_id', $session->id)->orderBy('id')->get()
                    ->map(fn (AttendanceAnomaly $a) => AnomalyController::present($a)),
                'justifications' => AttendanceJustification::query()->with(['log.employee', 'log.workSession', 'recorder', 'reviewer'])
                    ->whereIn('attendance_log_id', $logIds)->orderBy('id')->get()
                    ->map(fn (AttendanceJustification $j) => JustificationController::present($j)),
            ],
        ]);
    }

    /** Historique mensuel d'un employé (fiche employé, cahier module 02). */
    public function employeeHistory(Request $request, Employee $employee): JsonResponse
    {
        $tz = $this->current->get()->timezone ?? 'Africa/Douala';
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : CarbonImmutable::now($tz)->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01', $tz);

        /** @var Collection<int, WorkSession> $sessions */
        $sessions = WorkSession::query()->where('employee_id', $employee->id)
            ->whereBetween('service_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderByDesc('service_date')->get();
        $anomalies = AttendanceAnomaly::query()->whereIn('work_session_id', $sessions->pluck('id'))
            ->whereIn('status', ['open', 'in_progress'])->selectRaw('work_session_id, count(*) as n')->groupBy('work_session_id')->pluck('n', 'work_session_id');

        return response()->json([
            'month' => $month,
            'summary' => [
                'days' => $sessions->count(),
                'late_days' => $sessions->where('late_over_tolerance_minutes', '>', 0)->count(),
                'late_minutes' => $sessions->where('late_over_tolerance_minutes', '>', 0)->sum('late_minutes'),
                'early_days' => $sessions->where('early_leave_minutes', '>', 0)->count(),
                'net_minutes' => $sessions->sum('net_minutes'),
                'incomplete_days' => $sessions->where('is_complete', false)->count(),
            ],
            'data' => $sessions->map(fn (WorkSession $s) => [...$this->sessionSummary($s), 'open_anomalies' => (int) ($anomalies[$s->id] ?? 0)])->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function sessionSummary(WorkSession $s): array
    {
        return [
            'id' => $s->public_id,
            'service_date' => $s->service_date->toDateString(),
            'state' => $s->state->value,
            'state_label' => $s->state->label(),
            'expected_start' => $s->expected_start?->toIso8601String(),
            'expected_end' => $s->expected_end?->toIso8601String(),
            'opened_at' => $s->opened_at?->toIso8601String(),
            'closed_at' => $s->closed_at?->toIso8601String(),
            'late_minutes' => $s->late_over_tolerance_minutes > 0 ? $s->late_minutes : 0,
            'early_leave_minutes' => (int) $s->early_leave_minutes,
            'break_minutes' => $s->break_minutes,
            'net_minutes' => $s->net_minutes,
            'is_complete' => $s->is_complete,
            'is_off_schedule' => $s->is_off_schedule,
        ];
    }

    /** @return array<string, mixed> */
    private function employee(Employee $e): array
    {
        return ['id' => $e->public_id, 'name' => $e->fullName(), 'employee_number' => $e->employee_number, 'department' => $e->department?->name];
    }
}
