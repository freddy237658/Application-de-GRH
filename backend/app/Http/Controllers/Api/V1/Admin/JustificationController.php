<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AttendanceEventType;
use App\Http\Controllers\Controller;
use App\Models\AttendanceJustification;
use App\Models\AttendanceLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Justifications (cahier §6.1) : le motif est transmis par l'employé hors kiosque, saisi par les RH,
 * puis accepté ou rejeté. Le retard factuel reste visible dans tous les cas.
 */
class JustificationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = AttendanceJustification::query()
            ->with(['log.employee:id,organization_id,public_id,first_name,last_name,employee_number', 'log.workSession', 'recorder:id,name', 'reviewer:id,name'])
            ->orderByRaw("status = 'pending' desc")->orderByDesc('created_at');

        if (array_key_exists($status = (string) $request->query('status'), AttendanceJustification::STATUSES)) {
            $query->where('status', $status);
        }
        $page = $query->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn (AttendanceJustification $j) => self::present($j)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'pending' => AttendanceJustification::query()->where('status', 'pending')->count(),
        ]);
    }

    /** Enregistre le motif d'un retard ou d'un départ anticipé, rattaché au pointage concerné. */
    public function store(Request $request, string $event): JsonResponse
    {
        $log = AttendanceLog::query()->with('workSession')->where('event_uuid', Str::isUuid($event) ? strtolower($event) : null)->first();
        if (! $log) {
            return response()->json(['message' => 'Pointage introuvable.'], 404);
        }

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(AttendanceJustification::KINDS))],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'channel' => ['required', Rule::in(array_keys(AttendanceJustification::CHANNELS))],
        ]);

        $expected = match ($data['kind']) {
            'late' => AttendanceEventType::Arrival,
            'early_leave' => AttendanceEventType::Departure,
            default => null,
        };
        if ($expected && $log->event_type !== $expected) {
            return response()->json(['message' => $data['kind'] === 'late' ? 'Un retard se justifie sur une arrivée.' : 'Un départ anticipé se justifie sur un départ.', 'code' => 'kind_mismatch'], 422);
        }

        if (AttendanceJustification::query()->where('attendance_log_id', $log->id)->where('kind', $data['kind'])->where('status', 'pending')->exists()) {
            return $this->alreadyPending();
        }

        /** @var User $user */
        $user = $request->user();
        $justification = new AttendanceJustification;
        $justification->forceFill([
            'organization_id' => $log->organization_id,
            'attendance_log_id' => $log->id,
            'kind' => $data['kind'],
            'reason' => trim($data['reason']),
            'channel' => $data['channel'],
            'status' => 'pending',
            'recorded_by' => $user->id,
        ]);

        try {
            $justification->save();
        } catch (UniqueConstraintViolationException) {
            // Deux saisies simultanées : l'index unique garde une seule demande en attente.
            return $this->alreadyPending();
        }

        $this->audit->log('justification.recorded', $justification, after: ['kind' => $data['kind'], 'event' => $log->event_uuid]);

        return response()->json(['data' => self::present($justification->load(['log.employee', 'log.workSession', 'recorder']))], 201);
    }

    /** Décision : justifié ou rejeté, avec auteur et date ; une note est exigée pour un rejet. */
    public function review(Request $request, AttendanceJustification $justification): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['justified', 'rejected'])],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
        ], ['note.required_if' => 'Indiquez la raison du rejet.']);

        if ($justification->status !== 'pending') {
            return response()->json(['message' => 'Ce motif a déjà été examiné.', 'code' => 'already_reviewed'], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $justification->forceFill([
            'status' => $data['decision'],
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'decision_note' => isset($data['note']) ? trim($data['note']) : null,
        ])->save();

        $this->audit->log('justification.'.$data['decision'], $justification, before: ['status' => 'pending'], after: ['status' => $data['decision'], 'note' => $justification->decision_note]);

        return response()->json(['data' => self::present($justification->load(['log.employee', 'log.workSession', 'recorder', 'reviewer']))]);
    }

    private function alreadyPending(): JsonResponse
    {
        return response()->json(['message' => 'Un motif est déjà en attente pour ce pointage.', 'code' => 'already_pending'], 422);
    }

    /** @return array<string, mixed> */
    public static function present(AttendanceJustification $j): array
    {
        $log = $j->log;
        $session = $log->workSession;

        return [
            'id' => $j->public_id,
            'kind' => $j->kind,
            'kind_label' => AttendanceJustification::KINDS[$j->kind] ?? $j->kind,
            'reason' => $j->reason,
            'channel' => $j->channel,
            'channel_label' => AttendanceJustification::CHANNELS[$j->channel] ?? $j->channel,
            'status' => $j->status,
            'status_label' => AttendanceJustification::STATUSES[$j->status] ?? $j->status,
            'recorded_by' => $j->recorder->name,
            'created_at' => $j->created_at?->toIso8601String(),
            'review' => $j->reviewed_at ? ['by' => $j->reviewer?->name, 'at' => $j->reviewed_at->toIso8601String(), 'note' => $j->decision_note] : null,
            'event' => ['id' => $log->event_uuid, 'type' => $log->event_type->value, 'type_label' => $log->event_type->label(), 'occurred_at' => $log->occurred_at->toIso8601String()],
            'employee' => ['id' => $log->employee->public_id, 'name' => $log->employee->fullName(), 'employee_number' => $log->employee->employee_number],
            'session' => $session ? ['id' => $session->public_id, 'service_date' => $session->service_date->toDateString(), 'late_minutes' => $session->late_minutes, 'early_leave_minutes' => $session->early_leave_minutes] : null,
        ];
    }
}
