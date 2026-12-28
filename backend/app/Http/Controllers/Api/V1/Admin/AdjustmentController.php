<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Attendance\AdjustAttendanceAction;
use App\Enums\AttendanceEventType;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Régularisations (cahier §6.2) : liste et création. Une régularisation ne se supprime pas. */
class AdjustmentController extends Controller
{
    public function __construct(private readonly CurrentOrganization $current) {}

    public function index(Request $request): JsonResponse
    {
        $page = AttendanceAdjustment::query()
            ->with(['author:id,name'])
            ->join('employees as e', fn ($j) => $j->on('e.id', '=', 'attendance_adjustments.employee_id')->on('e.organization_id', '=', 'attendance_adjustments.organization_id'))
            ->join('work_sessions as s', 's.id', '=', 'attendance_adjustments.work_session_id')
            ->select('attendance_adjustments.*', 'e.public_id as employee_public_id', 'e.first_name', 'e.last_name', 'e.employee_number', 's.public_id as session_public_id')
            ->orderByDesc('attendance_adjustments.created_at')
            ->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn (AttendanceAdjustment $a) => [
                'id' => $a->public_id,
                'service_date' => $a->service_date->toDateString(),
                'event_type' => $a->event_type->value,
                'event_label' => $a->event_type->label(),
                'kind' => $a->source_attendance_log_id ? 'correction' : 'addition',
                'original_time' => $a->original_time?->toIso8601String(),
                'corrected_time' => $a->corrected_time->toIso8601String(),
                'reason' => $a->reason,
                'author' => $a->author->name,
                'created_at' => $a->created_at?->toIso8601String(),
                'employee' => ['id' => $a->getAttribute('employee_public_id'), 'name' => $a->getAttribute('first_name').' '.$a->getAttribute('last_name'), 'employee_number' => $a->getAttribute('employee_number')],
                'session' => $a->getAttribute('session_public_id'),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request, AdjustAttendanceAction $adjust): JsonResponse
    {
        $data = $request->validate([
            'employee' => ['required', 'uuid'],
            'event_type' => ['required', Rule::enum(AttendanceEventType::class)],
            'corrected_time' => ['required', 'date'],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
            'source_event' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['reason.min' => 'Le motif doit faire au moins 5 caractères.']);

        $employee = Employee::query()->where('public_id', $data['employee'])->first();
        if (! $employee) {
            return response()->json(['message' => 'Employé introuvable.'], 404);
        }
        $source = null;
        if (! empty($data['source_event'])) {
            $source = AttendanceLog::query()->where('event_uuid', strtolower($data['source_event']))->first();
            if (! $source) {
                return response()->json(['message' => 'Pointage introuvable.'], 404);
            }
        }

        // Une heure sans fuseau (« 2026-12-28T08:00 ») est lue dans le fuseau de l'organisation.
        $tz = $this->current->get()->timezone ?? 'Africa/Douala';
        $time = CarbonImmutable::parse($data['corrected_time'], $tz)->utc();

        /** @var User $user */
        $user = $request->user();
        $adjustment = $adjust->execute($user, $employee, AttendanceEventType::from($data['event_type']), $time, trim($data['reason']), $data['service_date'] ?? null, $source);

        return response()->json(['data' => ['id' => $adjustment->public_id, 'session' => $adjustment->work_session_id ? WorkSession::query()->find($adjustment->work_session_id)?->public_id : null]], 201);
    }
}
