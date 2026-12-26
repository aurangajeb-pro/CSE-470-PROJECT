<?php

namespace App\Http\Requests;

use App\Enums\PaymentTerms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviseQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('revise', $this->route('rfq'));
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'regex:/^-?[0-9]{1,11}(?:\.[0-9]{1,3})?$/D', 'gt:0'],
            'unit_price_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'gt:0'],
            'delivery_charge_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'min:0'],
            'delivery_terms' => ['required', 'string', 'max:500'],
            'planned_shipment_count' => ['required', 'integer', 'min:1', 'max:20'],
            'payment_terms' => ['required', Rule::in(PaymentTerms::values())],
            'advance_amount_bdt' => ['nullable', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'min:0'],
            'expires_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
