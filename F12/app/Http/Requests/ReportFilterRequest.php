<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Enums\SaleUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), 'after_or_equal:date_from')],
            'channel' => ['nullable', Rule::in(Channel::values())],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'material_type' => ['nullable', 'string'],
            'condition' => ['nullable', 'string'],
            'sale_unit' => ['nullable', Rule::in(SaleUnit::values())],
        ];
    }
}
