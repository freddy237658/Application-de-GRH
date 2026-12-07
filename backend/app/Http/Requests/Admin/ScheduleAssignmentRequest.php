<?php

namespace App\Http\Requests\Admin;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleAssignmentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = app(CurrentOrganization::class)->id();

        return [
            'employee_ids' => ['required_without:department_id', 'array', 'max:1000'],
            'employee_ids.*' => ['uuid', Rule::exists('employees', 'public_id')->where('organization_id', $organizationId)],
            'department_id' => ['nullable', 'uuid', Rule::exists('departments', 'public_id')->where('organization_id', $organizationId)],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];
    }
}
