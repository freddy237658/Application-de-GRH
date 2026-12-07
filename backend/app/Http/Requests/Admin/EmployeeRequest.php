<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = app(CurrentOrganization::class)->id();
        /** @var Employee|null $employee */
        $employee = $this->route('employee');

        return [
            'employee_number' => [
                'required', 'string', 'max:30',
                Rule::unique('employees', 'employee_number')->where('organization_id', $organizationId)->ignore($employee?->id),
            ],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'department_id' => ['nullable', 'uuid', Rule::exists('departments', 'public_id')->where('organization_id', $organizationId)],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +().-]+$/'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'hire_date' => ['nullable', 'date', 'before_or_equal:+1 year'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['employee_number.unique' => 'Ce matricule est déjà attribué dans votre organisation.'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('employee_number')) {
            $this->merge(['employee_number' => mb_strtoupper(trim((string) $this->input('employee_number')))]);
        }
    }
}
