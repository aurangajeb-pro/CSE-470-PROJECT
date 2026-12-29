<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'material_type' => ['required', 'string', 'max:120'],
            'composition' => ['required', 'string', 'max:200'],
            'color' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'string', 'max:120'],
            'cost_per_kg_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'min:0'],
            'on_hand_kg' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'min:0'],
        ];
    }
}
