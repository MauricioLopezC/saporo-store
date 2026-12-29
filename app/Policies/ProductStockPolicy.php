<?php

namespace App\Policies;

use App\Models\Inventory\ProductStock;
use App\Models\Users\User;

class ProductStockPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ProductStock $productStock): bool
    {
        return $user->isAdmin();
    }
}
