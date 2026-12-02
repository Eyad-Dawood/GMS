<?php

namespace App\Http\Requests\Web\Onboarding;

use App\Validation\GymRules;
use App\Validation\UserRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AcceptOwnerInvitationRequest extends FormRequest
{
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
        if ($this->has('gym_name') && is_string($this->input('gym_name'))) {
            $this->merge([
                'gym_name' => trim($this->input('gym_name')),
            ]);
        }

        if ($this->has('owner_name') && is_string($this->input('owner_name'))) {
            $this->merge([
                'owner_name' => trim($this->input('owner_name')),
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
            'gym_name' => ['required', ...GymRules::NAME],
            'owner_name' => ['required', ...UserRules::NAME],
            'password' => ['required', ...UserRules::newPassword()],
            'tier' => ['required', ...GymRules::tier()],
            'timezone' => ['required', ...GymRules::TIMEZONE],
        ];
    }
}
