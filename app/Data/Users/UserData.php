<?php

namespace App\Data\Users;

use App\Data\Shared\OptionData;
use App\Enums\UserRole;
use App\Models\Users\User;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class UserData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public UserRole $role,
        public ?int $default_branch_id = null,
        public Lazy|OptionData|null $default_branch = null,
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
            default_branch_id: $user->default_branch_id,
            default_branch: Lazy::whenLoaded(
                'defaultBranch',
                $user,
                fn (): ?OptionData => $user->defaultBranch ? OptionData::from($user->defaultBranch) : null,
            ),
            email_verified_at: $user->email_verified_at,
            created_at: $user->created_at,
            updated_at: $user->updated_at,
        );
    }
}
