<?php

namespace App\Http\Requests\Web\Auth;

use App\Traits\Normalizations\NormalizesEmail;
use App\Validation\UserRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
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
            'password' => ['required', ...UserRules::LOGIN_PASSWORD],
            'remember' => ['sometimes', 'boolean'],
        ];
    }
}
