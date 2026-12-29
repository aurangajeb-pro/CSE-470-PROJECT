<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DirectOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
            'checkout_key' => ['required', 'uuid'],
            'quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:99999999999.999'],
            'expected_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'delivery_address' => ['required', 'string', 'max:500'],
        ];
    }
}
