<?php

namespace App\Http\Requests\Site;

use Illuminate\Foundation\Http\FormRequest;

/** Formulaire « Demander une démonstration » du site vitrine. */
class DemoRequestRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ().\-]{8,}$/'],
            'organization' => ['required', 'string', 'min:2', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:60'],
            'headcount' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:2000'],
            // Champ piège, invisible pour un visiteur : seuls les robots le remplissent.
            'website' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.*' => 'Indiquez votre nom.',
            'phone.*' => 'Indiquez un numéro de téléphone valide, avec au moins 8 chiffres.',
            'organization.*' => 'Indiquez le nom de votre entreprise, agence ou école.',
            'message.max' => 'Votre message dépasse 2 000 caractères.',
        ];
    }
}
