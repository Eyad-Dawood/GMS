<?php

namespace App\Http\Requests\Web\Platform;

use App\Traits\Normalizations\NormalizesExternalReference;
use App\Validation\BillingRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RecordPaymentFailureRequest extends FormRequest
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
            'failed_at' => ['required', ...BillingRules::UTC_DATETIME],
            'reason' => ['required', ...BillingRules::REASON],
            'external_reference' => ['nullable', ...BillingRules::EXTERNAL_REFERENCE],
            'attempted_amount_egp' => ['nullable', ...BillingRules::EGP_AMOUNT],
            'currency' => ['required', ...BillingRules::currency()],
            'subscription_period_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
