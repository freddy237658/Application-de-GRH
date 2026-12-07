<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    private const AUDITED = ['employee_number', 'first_name', 'last_name', 'department_id', 'email', 'phone', 'job_title', 'hire_date'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(RecordStatus::class)],
            'department' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:last_name,-last_name,employee_number,-employee_number,hire_date,-hire_date'],
        ]);

        $sort = (string) $request->query('sort', 'last_name');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $employees = Employee::query()
            ->with('department')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('department'), fn ($q, $dept) => $q->whereHas('department', fn ($d) => $d->where('public_id', $dept)))
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.$term.'%';
                $q->where(fn ($w) => $w->where('employee_number', 'ilike', $like)
                    ->orWhere('first_name', 'ilike', $like)
                    ->orWhere('last_name', 'ilike', $like)
                    ->orWhereRaw("(first_name || ' ' || last_name) ilike ?", [$like]));
            })
            ->orderBy(ltrim($sort, '-'), $direction)
            ->orderBy('first_name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return EmployeeResource::collection($employees);
    }

    public function store(EmployeeRequest $request): EmployeeResource
    {
        $employee = new Employee($this->attributes($request));
        $employee->save();
        $this->audit->log('employee.created', $employee, after: $employee->only(self::AUDITED));

        return new EmployeeResource($employee->load('department'));
    }

    public function show(Employee $employee): EmployeeResource
    {
        return new EmployeeResource($employee->load(['department', 'scheduleAssignments.schedule']));
    }

    public function update(EmployeeRequest $request, Employee $employee): EmployeeResource
    {
        $before = $employee->only(self::AUDITED);
        $employee->update($this->attributes($request));
        $this->audit->log('employee.updated', $employee, before: $before, after: $employee->only(self::AUDITED));

        return new EmployeeResource($employee->load('department'));
    }

    /** Un employé désactivé ne peut plus pointer ; son historique reste consultable. */
    public function deactivate(Employee $employee): EmployeeResource
    {
        if ($employee->status !== RecordStatus::Inactive) {
            $employee->forceFill(['status' => RecordStatus::Inactive, 'deactivated_at' => now()])->save();
            $this->audit->log('employee.deactivated', $employee);
        }

        return new EmployeeResource($employee->load('department'));
    }

    public function activate(Employee $employee): EmployeeResource
    {
        if ($employee->status !== RecordStatus::Active) {
            $employee->forceFill(['status' => RecordStatus::Active, 'deactivated_at' => null])->save();
            $this->audit->log('employee.activated', $employee);
        }

        return new EmployeeResource($employee->load('department'));
    }

    /** @return array<string, mixed> */
    private function attributes(EmployeeRequest $request): array
    {
        $data = $request->safe()->except('department_id');
        $departmentPublicId = $request->validated('department_id');
        $data['department_id'] = $departmentPublicId
            ? Department::query()->where('public_id', $departmentPublicId)->value('id')
            : null;

        return $data;
    }
}
