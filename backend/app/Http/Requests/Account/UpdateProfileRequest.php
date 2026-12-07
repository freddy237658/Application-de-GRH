<?php

namespace App\Http\Requests\Account;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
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
        /** @var User $user */
        $user = $this->user();
        $emailChanges = $this->filled('email') && $this->input('email') !== $user->email;

        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            // Changer d'adresse exige le mot de passe actuel.
            'current_password' => $emailChanges ? ['required', 'current_password:web'] : ['nullable'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.unique' => 'Cette adresse est déjà utilisée.',
            'current_password.required' => 'Saisissez votre mot de passe actuel pour changer d\'adresse.',
            'current_password.current_password' => 'Mot de passe actuel incorrect.',
        ];
    }
}
