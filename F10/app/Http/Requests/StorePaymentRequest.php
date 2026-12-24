<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount_bdt' => ['required', 'numeric', 'regex:/^-?[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', 'gt:0'],
            'payment_method' => ['required', 'string', 'max:100'],
            'reference' => ['required', 'string', 'max:150'],
        ];
    }
}
