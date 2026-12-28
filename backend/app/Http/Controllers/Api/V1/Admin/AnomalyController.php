<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Attendance\AdjustAttendanceAction;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAnomaly;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** File des anomalies (cahier §6 et module 10) : à traiter, en cours, résolue, ignorée. */
class AnomalyController extends Controller
{
    public function __construct(private readonly CurrentOrganization $current, private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $tz = $this->current->get()->timezone ?? 'Africa/Douala';
        $query = AttendanceAnomaly::query()
            ->with(['employee:id,organization_id,public_id,first_name,last_name,employee_number', 'workSession:id,organization_id,public_id,service_date', 'device:id,organization_id,name', 'resolver:id,name', 'log'])
            ->orderByDesc('created_at')->orderByDesc('id');

        $status = (string) $request->query('status', 'to_process');
        if ($status === 'to_process') {
            $query->whereIn('status', ['open', 'in_progress']);
        } elseif (array_key_exists($status, AttendanceAnomaly::STATUSES)) {
            $query->where('status', $status);
        }
        if (array_key_exists($type = (string) $request->query('type'), AttendanceAnomaly::TYPES)) {
            $query->where('anomaly_type', $type);
        }
        if (in_array($severity = (string) $request->query('severity'), ['low', 'medium', 'high'], true)) {
            $query->where('severity', $severity);
        }
        if ($from = $request->date('from')) {
            $query->where('created_at', '>=', CarbonImmutable::parse($from->toDateString(), $tz)->utc());
        }
        if ($to = $request->date('to')) {
            $query->where('created_at', '<', CarbonImmutable::parse($to->toDateString(), $tz)->addDay()->utc());
        }
        if ($employee = $request->query('employee')) {
            $query->whereHas('employee', fn ($q) => $q->where('public_id', $employee));
        }

        $page = $query->paginate(25);
        $counts = AttendanceAnomaly::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json([
            'data' => collect($page->items())->map(fn (AttendanceAnomaly $a) => $this->present($a)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'counts' => ['open' => (int) ($counts['open'] ?? 0), 'in_progress' => (int) ($counts['in_progress'] ?? 0)],
        ]);
    }

    /** Changement d'état : une note est obligatoire pour résoudre ou ignorer. */
    public function update(Request $request, AttendanceAnomaly $anomaly): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'resolved', 'ignored'])],
            'note' => ['required_if:status,resolved,ignored', 'nullable', 'string', 'min:3', 'max:1000'],
        ], ['note.required_if' => 'Expliquez la décision dans une note.']);

        /** @var User $user */
        $user = $request->user();
        $before = ['status' => $anomaly->status];
        $closing = in_array($data['status'], ['resolved', 'ignored'], true);

        $anomaly->forceFill([
            'status' => $data['status'],
            'resolved_by' => $closing ? $user->id : null,
            'resolved_at' => $closing ? now() : null,
            'resolution_note' => $closing ? trim($data['note']) : ($data['note'] ?? null),
        ])->save();

        $this->audit->log('anomaly.'.$data['status'], $anomaly, before: $before, after: ['status' => $data['status'], 'note' => $anomaly->resolution_note]);

        return response()->json(['data' => $this->present($anomaly->load(['employee', 'workSession', 'device', 'resolver', 'log']))]);
    }

    /**
     * Valider un pointage hors ligne en conflit : il entre dans la journée comme ajout RH tracé
     * (l'événement brut reste en conflit, la décision et son auteur sont conservés), puis l'anomalie est résolue.
     */
    public function acceptEvent(Request $request, AttendanceAnomaly $anomaly, AdjustAttendanceAction $adjust): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']], ['note.required' => 'Expliquez la décision dans une note.']);
        $log = $anomaly->log;
        if ($anomaly->anomaly_type !== 'sync_conflict' || $log === null || $log->processing_status !== 'conflict') {
            return response()->json(['message' => 'Seul un pointage hors ligne en conflit peut être validé.', 'code' => 'not_a_conflict'], 422);
        }
        if (! in_array($anomaly->status, ['open', 'in_progress'], true)) {
            return response()->json(['message' => 'Ce conflit a déjà été traité.', 'code' => 'already_closed'], 422);
        }
        /** @var User $user */
        $user = $request->user();
        $note = trim($data['note']);

        DB::transaction(function () use ($anomaly, $log, $adjust, $user, $note) {
            $adjust->execute($user, $log->employee, $log->event_type, CarbonImmutable::instance($log->occurred_at), 'Pointage hors ligne validé : '.$note);
            $anomaly->forceFill(['status' => 'resolved', 'resolved_by' => $user->id, 'resolved_at' => now(), 'resolution_note' => $note])->save();
            $this->audit->log('anomaly.conflict_accepted', $anomaly, after: ['event' => $log->event_uuid, 'note' => $note]);
        });

        return response()->json(['data' => $this->present($anomaly->fresh(['employee', 'workSession', 'device', 'resolver', 'log']) ?? $anomaly)]);
    }

    /** @return array<string, mixed> */
    public static function present(AttendanceAnomaly $a): array
    {
        return [
            'id' => $a->public_id,
            'type' => $a->anomaly_type,
            'type_label' => AttendanceAnomaly::TYPES[$a->anomaly_type] ?? $a->anomaly_type,
            'severity' => $a->severity,
            'status' => $a->status,
            'status_label' => AttendanceAnomaly::STATUSES[$a->status] ?? $a->status,
            'details' => $a->details,
            'created_at' => $a->created_at?->toIso8601String(),
            'employee' => $a->employee ? ['id' => $a->employee->public_id, 'name' => $a->employee->fullName(), 'employee_number' => $a->employee->employee_number] : null,
            'session' => $a->workSession ? ['id' => $a->workSession->public_id, 'service_date' => $a->workSession->service_date->toDateString()] : null,
            'device' => $a->device?->name,
            // Conflit hors ligne : l'événement conservé, à valider ou à écarter.
            'event' => $a->log ? [
                'id' => $a->log->event_uuid,
                'type' => $a->log->event_type->value,
                'type_label' => $a->log->event_type->label(),
                'occurred_at' => $a->log->occurred_at->toIso8601String(),
                'received_at' => $a->log->received_at->toIso8601String(),
                'was_offline' => $a->log->was_offline,
                'processing_status' => $a->log->processing_status,
            ] : null,
            'resolution' => $a->resolved_at ? ['by' => $a->resolver?->name, 'at' => $a->resolved_at->toIso8601String(), 'note' => $a->resolution_note] : null,
        ];
    }
}
