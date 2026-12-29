<?php

namespace App\Policies;

use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use App\Models\Users\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Sale $sale): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Sale $sale): bool
    {
        return $user->isAdmin() || $sale->status === SaleStatus::Pending;
    }

    public function delete(User $user, Sale $sale): bool
    {
        return $user->isAdmin() || $sale->status === SaleStatus::Pending;
    }
}
