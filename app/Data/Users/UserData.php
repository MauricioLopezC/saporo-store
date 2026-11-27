<?php

namespace App\Data\Users;

use App\Enums\UserRole;
use App\Models\Users\User;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;

class UserData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public UserRole $role,
        public ?CarbonInterface $email_verified_at = null,
        public ?CarbonInterface $created_at = null,
        public ?CarbonInterface $updated_at = null,
    ) {}

    public static function fromModel(User $user): self
    {
        return new self(
            id: $user->id,
            name: $user->name,
            email: $user->email,
            role: $user->role ?? UserRole::Employee,
            email_verified_at: $user->email_verified_at,
            created_at: $user->created_at,
            updated_at: $user->updated_at,
        );
    }
}
