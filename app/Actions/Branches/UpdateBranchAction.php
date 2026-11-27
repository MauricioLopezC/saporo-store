<?php

namespace App\Actions\Branches;

use App\Models\Branches\Branch;

class UpdateBranchAction
{
    /**
     * @param array{
     *     name: string,
     *     sale_prefix?: string|null,
     *     address: string,
     *     phone?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(Branch $branch, array $data): Branch
    {
        $branch->update($data);

        return $branch;
    }

    /**
     * @param array{
     *     name: string,
     *     sale_prefix?: string|null,
     *     address: string,
     *     phone?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(Branch $branch, array $data): Branch
    {
        return $this->handle($branch, $data);
    }
}
