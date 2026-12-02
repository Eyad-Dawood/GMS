<?php

namespace App\Http\Requests\Web\Platform;

use App\Traits\Normalizations\NormalizesEmail;
use App\Validation\GymRules;
use App\Validation\UserRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreOwnerInvitationRequest extends FormRequest
{
    use NormalizesEmail;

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
        if ($this->has('email') && is_string($this->input('email'))) {
            $this->merge([
                'email' => $this->normalizeEmail($this->input('email')),
            ]);
        }

        if ($this->has('gym_name') && is_string($this->input('gym_name'))) {
            $this->merge([
                'gym_name' => trim($this->input('gym_name')),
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
            'email' => ['required', ...UserRules::EMAIL],
            'gym_name' => ['required', ...GymRules::NAME],
        ];
    }
}
