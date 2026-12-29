<?php

namespace App\Http\Requests\Users;

use App\Actions\Users\CreateUserAction;
use App\Enums\UserRole;
use App\Models\Users\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * @phpstan-import-type CreateUserInput from CreateUserAction
 *
 * @phpstan-method CreateUserInput validated($key = null, $default = null)
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'default_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ];
    }
}
