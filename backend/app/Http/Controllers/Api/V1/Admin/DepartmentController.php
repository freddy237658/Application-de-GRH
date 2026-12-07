<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DepartmentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $departments = Department::query()
            ->with('responsible')
            ->withCount(['employees' => fn ($q) => $q->where('status', 'active')])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', '%'.$term.'%')->orWhere('code', 'ilike', '%'.$term.'%')))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return DepartmentResource::collection($departments);
    }

    public function store(DepartmentRequest $request): DepartmentResource
    {
        $department = new Department($request->safe()->only(['name', 'code', 'description']));
        $department->responsible_user_id = $this->responsibleId($request);
        $department->save();

        $this->audit->log('department.created', $department, after: $department->only(['name', 'code']));

        return new DepartmentResource($department->load('responsible'));
    }

    public function show(Department $department): DepartmentResource
    {
        return new DepartmentResource($department->load('responsible')->loadCount('employees'));
    }

    public function update(DepartmentRequest $request, Department $department): DepartmentResource
    {
        $before = $department->only(['name', 'code', 'description', 'responsible_user_id']);
        $department->fill($request->safe()->only(['name', 'code', 'description']));
        $department->responsible_user_id = $this->responsibleId($request);
        $department->save();

        $this->audit->log('department.updated', $department, before: $before, after: $department->only(array_keys($before)));

        return new DepartmentResource($department->load('responsible'));
    }

    /** Désactiver un département ne désactive pas ses employés (§8, module 03). */
    public function deactivate(Department $department): DepartmentResource
    {
        $department->update(['status' => RecordStatus::Inactive]);
        $this->audit->log('department.deactivated', $department);

        return new DepartmentResource($department);
    }

    public function activate(Department $department): DepartmentResource
    {
        $department->update(['status' => RecordStatus::Active]);
        $this->audit->log('department.activated', $department);

        return new DepartmentResource($department);
    }

    private function responsibleId(DepartmentRequest $request): ?int
    {
        $publicId = $request->validated('responsible_id');

        return $publicId ? User::query()->where('public_id', $publicId)->value('id') : null;
    }
}
