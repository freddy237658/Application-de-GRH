<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Invitation (POST) ou modification (PUT) d'un compte de l'organisation. */
class UserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => $creating ? ['required', 'email', 'max:190', 'unique:users,email'] : ['prohibited'],
            'role' => ['required', Rule::in([UserRole::OrgAdmin->value, UserRole::Hr->value])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.unique' => 'Un compte existe déjà avec cette adresse.',
            'email.prohibited' => 'L\'adresse d\'un compte ne se modifie que par son titulaire.',
        ];
    }
}
