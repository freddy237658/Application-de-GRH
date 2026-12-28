<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use App\Services\Pin\PinService;
use Illuminate\Http\JsonResponse;

/** Code PIN de secours d'un employé : attribué par le serveur, montré une seule fois aux RH. */
class EmployeePinController extends Controller
{
    public function __construct(private readonly PinService $pins, private readonly AuditLogger $audit) {}

    public function store(Employee $employee): JsonResponse
    {
        if ($employee->status !== RecordStatus::Active) {
            return response()->json(['message' => 'Impossible de donner un code à un employé désactivé.', 'code' => 'employee_inactive'], 422);
        }
        $renew = $employee->pin_hash !== null;
        $pin = $this->pins->assign($employee);
        $this->audit->log($renew ? 'employee.pin_renewed' : 'employee.pin_assigned', $employee, after: ['employee' => $employee->employee_number]);

        return response()->json([
            'pin' => $pin,
            'employee_number' => $employee->employee_number,
            'message' => 'Notez ce code et remettez-le à l’employé : il ne sera plus affiché.',
        ], 201);
    }

    public function destroy(Employee $employee): JsonResponse
    {
        $this->pins->remove($employee);
        $this->audit->log('employee.pin_removed', $employee, after: ['employee' => $employee->employee_number]);

        return response()->json(null, 204);
    }
}
