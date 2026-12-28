<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Création (POST, avec l'administrateur à inviter) ou modification (PUT) d'une organisation cliente. */
class OrganizationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $merge = [];
        if ($this->has('admin_email')) {
            $merge['admin_email'] = mb_strtolower(trim((string) $this->input('admin_email')));
        }
        if ($this->filled('slug')) {
            $merge['slug'] = mb_strtolower(trim((string) $this->input('slug')));
        }
        $this->merge($merge);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $organization = $this->route('organization');

        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => ['nullable', 'string', 'min:2', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('organizations', 'slug')->ignore($organization)],
            'timezone' => ['required', 'timezone:all'],
            'city' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().-]{6,40}$/'],
            'admin_name' => $creating ? ['required', 'string', 'min:2', 'max:150'] : ['prohibited'],
            'admin_email' => $creating ? ['required', 'email', 'max:190', 'unique:users,email'] : ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Lettres minuscules, chiffres et tirets uniquement (ex. hotel-akwa).',
            'slug.unique' => 'Cet identifiant est déjà pris.',
            'admin_email.unique' => 'Un compte existe déjà avec cette adresse.',
            'contact_phone.regex' => 'Numéro de téléphone invalide.',
            'timezone.timezone' => 'Fuseau horaire inconnu.',
        ];
    }
}
