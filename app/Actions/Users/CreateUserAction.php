<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\Users\User;
use Illuminate\Support\Facades\Hash;

class CreateUserAction
{
    /**
     * @param array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     role: UserRole|string,
     *     default_branch_id?: int|null,
     * } $data
     */
    public function handle(array $data): User
    {
        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'default_branch_id' => $data['default_branch_id'] ?? null,
            'email_verified_at' => now(),
        ]);
    }

    /**
     * @param array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     role: UserRole|string,
     *     default_branch_id?: int|null,
     * } $data
     */
    public function __invoke(array $data): User
    {
        return $this->handle($data);
    }
}
