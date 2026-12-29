<?php

namespace App\Policies;

use App\Models\CashRegister\CashRegister;
use App\Models\Users\User;

class CashRegisterPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, CashRegister $cashRegister): bool
    {
        return true;
    }

    public function open(User $user): bool
    {
        return true;
    }

    public function recordMovement(User $user, CashRegister $cashRegister): bool
    {
        return true;
    }

    public function close(User $user, CashRegister $cashRegister): bool
    {
        return $user->isAdmin();
    }
}
