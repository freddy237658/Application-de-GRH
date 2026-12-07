<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Schedule\AssignScheduleAction;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScheduleAssignmentRequest;
use App\Http\Requests\Admin\WorkScheduleRequest;
use App\Http\Resources\ScheduleAssignmentResource;
use App\Http\Resources\WorkScheduleResource;
use App\Models\Employee;
use App\Models\WorkSchedule;
use App\Services\Audit\AuditLogger;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class WorkScheduleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): AnonymousResourceCollection
    {
        return WorkScheduleResource::collection(WorkSchedule::query()->with('days.breaks')->orderBy('name')->get());
    }

    public function store(WorkScheduleRequest $request): WorkScheduleResource
    {
        $schedule = DB::transaction(function () use ($request) {
            $schedule = WorkSchedule::create($request->safe()->only(['name', 'description']));
            $this->syncDays($schedule, $request->validated('days'));

            return $schedule;
        });
        $this->audit->log('schedule.created', $schedule, after: $request->validated());

        return new WorkScheduleResource($schedule->load('days.breaks'));
    }

    public function show(WorkSchedule $schedule): WorkScheduleResource
    {
        return new WorkScheduleResource($schedule->load('days.breaks'));
    }

    /**
     * Les sessions déjà ouvertes gardent l'horaire attendu copié au moment du pointage :
     * la modification ne s'applique qu'aux nouvelles sessions.
     */
    public function update(WorkScheduleRequest $request, WorkSchedule $schedule): WorkScheduleResource
    {
        $before = (new WorkScheduleResource($schedule->load('days.breaks')))->resolve();
        DB::transaction(function () use ($request, $schedule) {
            $schedule->update($request->safe()->only(['name', 'description']));
            $schedule->days()->delete();
            $this->syncDays($schedule, $request->validated('days'));
        });
        $this->audit->log('schedule.updated', $schedule, before: $before, after: $request->validated());

        return new WorkScheduleResource($schedule->load('days.breaks'));
    }

    public function deactivate(WorkSchedule $schedule): WorkScheduleResource
    {
        $schedule->update(['status' => RecordStatus::Inactive]);
        $this->audit->log('schedule.deactivated', $schedule);

        return new WorkScheduleResource($schedule->load('days.breaks'));
    }

    public function assign(ScheduleAssignmentRequest $request, WorkSchedule $schedule, AssignScheduleAction $assign): AnonymousResourceCollection
    {
        $employees = Employee::query()
            ->where('status', RecordStatus::Active)
            ->when($request->validated('employee_ids'), fn ($q, $ids) => $q->whereIn('public_id', $ids))
            ->when($request->validated('department_id'), fn ($q, $dept) => $q->whereHas('department', fn ($d) => $d->where('public_id', $dept)))
            ->get();

        $to = $request->validated('effective_to');
        $assignments = $assign->execute(
            $schedule,
            $employees,
            CarbonImmutable::parse($request->validated('effective_from')),
            $to ? CarbonImmutable::parse($to) : null,
            $request->user()?->id,
        );

        return ScheduleAssignmentResource::collection($assignments);
    }

    /** Semaine type : pour chaque jour, les employés actifs affectés à chaque horaire. */
    public function weekly(Request $request): JsonResponse
    {
        $date = (string) $request->query('date', now()->toDateString());

        $rows = DB::table('employee_schedule_assignments as a')
            ->join('work_schedules as s', 's.id', '=', 'a.work_schedule_id')
            ->join('employees as e', 'e.id', '=', 'a.employee_id')
            ->where('a.organization_id', app(CurrentOrganization::class)->id())
            ->where('e.status', 'active')
            ->where('a.effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('a.effective_to')->orWhere('a.effective_to', '>=', $date))
            ->groupBy('s.public_id', 's.name')
            ->selectRaw('s.public_id as id, s.name, count(*) as employees')
            ->orderBy('s.name')
            ->get();

        return response()->json(['date' => $date, 'data' => $rows]);
    }

    /** @param  array<int, array<string, mixed>>  $days */
    private function syncDays(WorkSchedule $schedule, array $days): void
    {
        $crossesMidnight = false;
        foreach ($days as $day) {
            $model = $schedule->days()->create([
                'weekday' => $day['weekday'],
                'start_time' => $day['start_time'],
                'end_time' => $day['end_time'],
                'late_tolerance_minutes' => $day['late_tolerance_minutes'] ?? null,
                'early_leave_tolerance_minutes' => $day['early_leave_tolerance_minutes'] ?? null,
            ]);
            foreach ($day['breaks'] ?? [] as $break) {
                $model->breaks()->create($break);
            }
            $crossesMidnight = $crossesMidnight || $day['end_time'] < $day['start_time'];
        }
        $schedule->update(['crosses_midnight' => $crossesMidnight]);
    }
}
