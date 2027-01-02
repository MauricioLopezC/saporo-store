<?php

namespace App\Policies;

use App\Enums\StockMovementType;
use App\Models\Users\User;

class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function adjust(User $user): bool
    {
        return $user->isAdmin();
    }

    public function createType(User $user, StockMovementType $type): bool
    {
        return match ($type) {
            StockMovementType::In, StockMovementType::Out => true,
            StockMovementType::Adjustment => $user->isAdmin(),
            default => false,
        };
    }
}
