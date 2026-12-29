<?php

namespace App\Policies;

use App\Models\Catalog\Product;
use App\Models\Users\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->isAdmin();
    }

    public function bulkUpdatePrices(User $user): bool
    {
        return $user->isAdmin();
    }

    public function viewCost(User $user): bool
    {
        return $user->isAdmin();
    }
}
