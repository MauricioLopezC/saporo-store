<?php

namespace App\Actions\Users;

use App\Models\Users\User;

class DeleteUserAction
{
    public function handle(User $user): bool
    {
        return (bool) $user->delete();
    }

    public function __invoke(User $user): bool
    {
        return $this->handle($user);
    }
}
