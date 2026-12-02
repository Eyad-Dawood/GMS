<?php

namespace App\Http\Requests\Web\Onboarding;

use App\Enums\Billing\SubscriptionTier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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
        if ($this->has('gym_name')) {
            $this->merge([
                'gym_name' => trim((string) $this->input('gym_name')),
            ]);
        }

        if ($this->has('owner_name')) {
            $this->merge([
                'owner_name' => trim((string) $this->input('owner_name')),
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
            'gym_name' => ['required', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'tier' => ['required', 'string', Rule::enum(SubscriptionTier::class)],
            'timezone' => ['required', 'string', 'timezone:all'],
        ];
    }
}
