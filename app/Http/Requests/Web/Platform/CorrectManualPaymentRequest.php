<?php

namespace App\Http\Requests\Web\Platform;

use App\Traits\Normalizations\NormalizesExternalReference;
use App\Validation\BillingRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CorrectManualPaymentRequest extends FormRequest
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
        if ($this->has('correction_reference') && is_string($this->input('correction_reference'))) {
            $this->merge([
                'correction_reference' => $this->normalizeExternalReference($this->input('correction_reference')),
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
            'correction_reference' => ['required', ...BillingRules::EXTERNAL_REFERENCE],
            'reason' => ['required', ...BillingRules::REASON],
        ];
    }
}
