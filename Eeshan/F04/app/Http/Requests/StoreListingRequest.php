<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Enums\SaleUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'channel' => ['required', Rule::in(Channel::values())],
            'sale_unit' => ['required', Rule::in(SaleUnit::values())],
            'kg_per_bundle' => ['nullable', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'gt:0'],
            'unit_price_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'gt:0'],
            'min_order_quantity' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'gt:0'],
            'allocated_kg' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'gt:0'],
        ];
    }
}
