<?php

namespace App\Http\Requests;

use App\Enums\PaymentTerms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRfqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
            'conversation_id' => ['nullable', 'integer'],
            'requested_quantity' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'gt:0'],
            'proposed_unit_price_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'gt:0'],
            'delivery_charge_bdt' => ['nullable', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'min:0'],
            'delivery_terms' => ['required', 'string', 'max:500'],
            'planned_shipment_count' => ['required', 'integer', 'min:1', 'max:20'],
            'payment_terms' => ['required', Rule::in(PaymentTerms::values())],
            'advance_amount_bdt' => ['nullable', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'min:0'],
            'expires_date' => ['required', 'date_format:Y-m-d'],
            'delivery_address' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
