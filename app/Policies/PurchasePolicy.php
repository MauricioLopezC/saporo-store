<?php

namespace App\Policies;

use App\Models\Purchases\Purchase;
use App\Models\Users\User;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Purchase $purchase): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Purchase $purchase): bool
    {
        return $user->isAdmin();
    }

    public function order(User $user, Purchase $purchase): bool
    {
        return $user->isAdmin();
    }

    public function receive(User $user, Purchase $purchase): bool
    {
        return $user->isAdmin();
    }
}
