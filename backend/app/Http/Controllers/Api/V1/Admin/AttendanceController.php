<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AttendanceEventType;
use App\Enums\RecordStatus;
use App\Enums\SessionState;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\WorkSession;
use App\Services\Attendance\AttendanceRecorder;
use App\Services\Audit\AuditLogger;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Présence en direct et journal des pointages de l'organisation courante. */
class AttendanceController extends Controller
{
    public function __construct(private readonly CurrentOrganization $current) {}

    /** État de chaque employé actif aujourd'hui : non arrivé, au travail, en pause, parti. */
    public function presence(Request $request): JsonResponse
    {
        $organization = $this->current->get();
        assert($organization !== null);
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($organization->timezone)->toDateString();

        // Sessions du jour, plus les sessions encore ouvertes (horaire de nuit commencé la veille).
        $sessions = WorkSession::query()
            ->where(fn ($q) => $q->whereDate('service_date', $today)
                ->orWhere(fn ($q) => $q->whereIn('state', [SessionState::Working->value, SessionState::OnBreak->value])
                    ->where('opened_at', '>', $now->subHours(AttendanceRecorder::MAX_OPEN_SESSION_HOURS))))
            ->orderBy('service_date')
            ->get()
            ->keyBy('employee_id');

        $employees = Employee::query()->with('department:id,name')
            ->where('status', RecordStatus::Active)
            ->orderBy('last_name')->orderBy('first_name')
            ->get();

        $rows = $employees->map(function (Employee $e) use ($sessions) {
            /** @var WorkSession|null $s */
            $s = $sessions->get($e->id);

            return [
                'employee' => ['id' => $e->public_id, 'name' => $e->fullName(), 'employee_number' => $e->employee_number, 'department' => $e->department?->name],
                'session' => $s?->public_id,
                'state' => $s ? $s->state->value : 'absent',
                'arrived_at' => $s?->opened_at?->toIso8601String(),
                'left_at' => $s?->closed_at?->toIso8601String(),
                'expected_start' => $s?->expected_start?->toIso8601String(),
                'late_minutes' => $s && $s->late_over_tolerance_minutes > 0 ? $s->late_minutes : 0,
                'early_leave_minutes' => $s?->early_leave_minutes ?: 0,
                'net_minutes' => $s?->net_minutes,
                'is_off_schedule' => (bool) $s?->is_off_schedule,
            ];
        });

        $count = fn (string $state) => $rows->where('state', $state)->count();

        return response()->json([
            'date' => $today,
            'stats' => [
                'employees' => $rows->count(),
                'present' => $count('working') + $count('on_break'),
                'on_break' => $count('on_break'),
                'departed' => $count('closed'),
                'absent' => $count('absent'),
                'late' => $rows->where('late_minutes', '>', 0)->count(),
            ],
            'data' => $rows->values(),
        ]);
    }

    /** Journal des pointages (événements bruts), du plus récent au plus ancien. */
    public function logs(Request $request): JsonResponse
    {
        $organization = $this->current->get();
        assert($organization !== null);
        $date = $request->date('date') ? CarbonImmutable::parse($request->string('date')->toString(), $organization->timezone) : CarbonImmutable::now($organization->timezone);
        $from = $date->startOfDay()->utc();

        $query = AttendanceLog::query()
            ->with(['employee:id,organization_id,public_id,first_name,last_name,employee_number', 'device:id,organization_id,name', 'photo:id,organization_id,attendance_log_id,status', 'workSession:id,organization_id,late_minutes,late_over_tolerance_minutes,early_leave_minutes'])
            ->whereBetween('occurred_at', [$from, $from->addDay()])
            ->orderByDesc('occurred_at')->orderByDesc('id');

        if ($type = AttendanceEventType::tryFrom((string) $request->query('type'))) {
            $query->where('event_type', $type);
        }
        if ($employeeId = $request->query('employee')) {
            $query->whereHas('employee', fn ($q) => $q->where('public_id', $employeeId));
        }

        $page = $query->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (AttendanceLog $l) => [
                'id' => $l->event_uuid,
                'type' => $l->event_type->value,
                'type_label' => $l->event_type->label(),
                'occurred_at' => $l->occurred_at->toIso8601String(),
                'selection_mode' => $l->selection_mode,
                'employee' => ['id' => $l->employee->public_id, 'name' => $l->employee->fullName(), 'employee_number' => $l->employee->employee_number],
                'device' => $l->device->name,
                'capture_status' => $l->capture_status,
                'has_photo' => $l->photo?->status === 'stored',
                'was_offline' => $l->was_offline,
                'identification' => $l->identification_method,
                'zone' => $l->zone_status !== null ? ['status' => $l->zone_status, 'distance_m' => $l->zone_distance_m] : null,
                'received_at' => $l->received_at->toIso8601String(),
                'processing_status' => $l->processing_status,
                'late_minutes' => $l->event_type === AttendanceEventType::Arrival && $l->workSession !== null && $l->workSession->late_over_tolerance_minutes > 0 ? $l->workSession->late_minutes : null,
                'early_leave_minutes' => $l->event_type === AttendanceEventType::Departure ? ($l->workSession?->early_leave_minutes ?: null) : null,
                'gps' => $l->latitude !== null ? ['lat' => (float) $l->latitude, 'lng' => (float) $l->longitude, 'accuracy_m' => $l->gps_accuracy_m !== null ? (float) $l->gps_accuracy_m : null] : null,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Photo privée d'un pointage : servie seulement à un compte de l'organisation, et chaque consultation est tracée. */
    public function photo(string $event, AuditLogger $audit): Response
    {
        $log = AttendanceLog::query()->with('photo')->where('event_uuid', Str::isUuid($event) ? strtolower($event) : null)->first();
        $photo = $log?->photo;
        if (! $log || ! $photo || $photo->status !== 'stored' || ! $photo->private_path || ! Storage::disk($photo->disk())->exists($photo->private_path)) {
            return response()->json(['message' => 'Photo introuvable.'], 404);
        }

        $audit->log('attendance.photo_viewed', $log, context: ['event_uuid' => $log->event_uuid]);

        return response((string) Storage::disk($photo->disk())->get($photo->private_path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
