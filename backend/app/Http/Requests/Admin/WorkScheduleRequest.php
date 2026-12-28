<?php

namespace App\Http\Requests\Admin;

use App\Models\WorkSchedule;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class WorkScheduleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var WorkSchedule|null $schedule */
        $schedule = $this->route('schedule');

        return [
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('work_schedules', 'name')->where('organization_id', app(CurrentOrganization::class)->id())->ignore($schedule?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.start_time' => ['required', 'date_format:H:i'],
            'days.*.end_time' => ['required', 'date_format:H:i'],
            'days.*.late_tolerance_minutes' => ['nullable', 'integer', 'between:0,240'],
            'days.*.early_leave_tolerance_minutes' => ['nullable', 'integer', 'between:0,240'],
            'days.*.breaks' => ['sometimes', 'array', 'max:5'],
            'days.*.breaks.*.start_time' => ['required', 'date_format:H:i'],
            'days.*.breaks.*.end_time' => ['required', 'date_format:H:i'],
            'days.*.breaks.*.is_paid' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'Un horaire porte déjà ce nom.',
            'days.*.weekday.distinct' => 'Chaque jour ne peut apparaître qu\'une fois.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('days', []) as $i => $day) {
                if (($day['start_time'] ?? null) !== null && ($day['start_time'] ?? null) === ($day['end_time'] ?? null)) {
                    $validator->errors()->add("days.$i.end_time", 'L\'heure de fin doit différer de l\'heure de début.');
                }
                foreach ((array) ($day['breaks'] ?? []) as $j => $break) {
                    if (($break['start_time'] ?? '') >= ($break['end_time'] ?? '')) {
                        $validator->errors()->add("days.$i.breaks.$j.end_time", 'La pause doit finir après son début.');
                    }
                }
            }
        }];
    }
}
