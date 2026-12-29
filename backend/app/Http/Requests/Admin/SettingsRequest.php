<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:150'],
            'timezone' => ['sometimes', 'timezone:all'],
            'late_tolerance_minutes' => ['sometimes', 'integer', 'between:0,240'],
            'early_leave_tolerance_minutes' => ['sometimes', 'integer', 'between:0,240'],
            'early_leave_enabled' => ['sometimes', 'boolean'],
            'photo_required' => ['sometimes', 'boolean'],
            'photo_missing_policy' => ['sometimes', 'in:keep_with_anomaly,block'],
            'photo_retention_days' => ['sometimes', 'integer', 'between:1,3650'],
            'gps_enabled' => ['sometimes', 'boolean'],
            'pin_fallback_enabled' => ['sometimes', 'boolean'],
            'geofence_policy' => ['sometimes', 'in:off,warn,block'],
            'express_mode' => ['sometimes', 'in:off,peak,always'],
            'express_windows' => ['sometimes', 'array', 'max:6'],
            'express_windows.*' => ['string', 'regex:/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/'],
            'badge_validity_days' => ['sometimes', 'nullable', 'integer', 'between:1,3650'],
            'open_session_alert_hours' => ['sometimes', 'integer', 'between:1,48'],
            'break_on_departure_policy' => ['sometimes', 'in:require_close,auto_close'],
            'sound_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['express_windows.*.regex' => 'Plage d’heures de pointe invalide : écrivez par exemple 07:30-08:30.'];
    }
}
