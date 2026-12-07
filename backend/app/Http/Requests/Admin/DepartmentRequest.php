<?php

namespace App\Http\Requests\Admin;

use App\Models\Department;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepartmentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = app(CurrentOrganization::class)->id();
        /** @var Department|null $department */
        $department = $this->route('department');

        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('departments', 'code')->where('organization_id', $organizationId)->ignore($department?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'responsible_id' => ['nullable', 'uuid', Rule::exists('users', 'public_id')->where('organization_id', $organizationId)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.unique' => 'Ce code est déjà utilisé par un autre département.',
            'code.regex' => 'Le code ne contient que des lettres, chiffres, tirets ou soulignés.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => mb_strtoupper(trim((string) $this->input('code')))]);
        }
    }
}
