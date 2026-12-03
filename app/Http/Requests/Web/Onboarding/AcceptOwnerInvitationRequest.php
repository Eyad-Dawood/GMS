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
