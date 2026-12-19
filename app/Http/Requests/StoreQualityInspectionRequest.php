<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreQualityInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'composition' => ['required', 'string', 'max:200'],
            'fabric_type' => ['required', 'string', 'max:150'],
            'color' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'string', 'max:120'],
            'grade' => ['required', 'string', 'max:50'],
            'contamination_notes' => ['nullable', 'string', 'max:1000'],
            'inspection_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
