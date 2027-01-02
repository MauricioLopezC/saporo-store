<?php

namespace App\Policies;

use App\Models\Inventory\StockTransfer;
use App\Models\Users\User;

class StockTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, StockTransfer $stockTransfer): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
