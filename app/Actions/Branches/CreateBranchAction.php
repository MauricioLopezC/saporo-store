<?php

namespace App\Actions\Branches;

use App\Models\Branches\Branch;

/**
 * @phpstan-type CreateBranchInput array{
 *     name: string,
 *     sale_prefix?: string|null,
 *     address: string,
 *     phone?: string|null,
 *     is_active?: bool|int|string,
 * }
 */
class CreateBranchAction
{
    /**
     * @param  CreateBranchInput  $data
     */
    public function handle(array $data): Branch
    {
        return Branch::create($data);
    }

    /**
     * @param  CreateBranchInput  $data
     */
    public function __invoke(array $data): Branch
    {
        return $this->handle($data);
    }
}
