<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\Users\User;
use Illuminate\Support\Facades\Hash;

class UpdateUserAction
{
    /**
     * @param array{
     *     name: string,
     *     email: string,
     *     password?: string|null,
     *     role: UserRole|string,
     *     default_branch_id?: int|null,
     * } $data
     */
    public function handle(User $user, array $data): User
    {
        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $user->update($data);

        return $user;
    }

    /**
     * @param array{
     *     name: string,
     *     email: string,
     *     password?: string|null,
     *     role: UserRole|string,
     *     default_branch_id?: int|null,
     * } $data
     */
    public function __invoke(User $user, array $data): User
    {
        return $this->handle($user, $data);
    }
}
