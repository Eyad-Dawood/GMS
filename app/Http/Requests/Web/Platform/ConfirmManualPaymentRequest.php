<?php

namespace App\Http\Requests\Web\Platform;

use App\Traits\Normalizations\NormalizesExternalReference;
use App\Validation\BillingRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmManualPaymentRequest extends FormRequest
{
    use NormalizesExternalReference;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('external_reference') && is_string($this->input('external_reference'))) {
            $this->merge([
                'external_reference' => $this->normalizeExternalReference($this->input('external_reference')),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount_egp' => ['required', ...BillingRules::EGP_AMOUNT],
            'currency' => ['required', ...BillingRules::currency()],
            'external_reference' => ['required', ...BillingRules::EXTERNAL_REFERENCE],
            'paid_at' => ['required', ...BillingRules::UTC_DATETIME],
            'subscription_period_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', ...BillingRules::NOTES],
        ];
    }
}
