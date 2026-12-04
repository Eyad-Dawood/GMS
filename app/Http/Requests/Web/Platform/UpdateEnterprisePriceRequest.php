<?php

namespace App\Http\Requests\Web\Platform;

use App\Validation\BillingRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEnterprisePriceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'negotiated_enterprise_price_egp' => ['required', ...BillingRules::EGP_AMOUNT],
        ];
    }
}
