<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) config('compliance.registration.enabled', true);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('name'))) {
            $merge['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('username'))) {
            $merge['username'] = strtolower(trim($this->input('username')));
        }

        if (is_string($this->input('email'))) {
            $email = strtolower(trim($this->input('email')));
            $merge['email'] = $email !== '' ? $email : null;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $allowedRoles = (array) config('compliance.registration.allowed_roles', [User::ROLE_DND]);

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [...User::USERNAME_RULES, 'unique:users,username'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'system_role' => ['nullable', 'string', Rule::in($allowedRoles)],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }

    public function messages(): array
    {
        return [
            'system_role.in' => 'Selected account role is not available for self-registration.',
        ];
    }
}
