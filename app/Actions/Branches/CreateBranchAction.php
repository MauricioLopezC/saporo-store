<?php

namespace App\Actions\Branches;

use App\Models\Branches\Branch;

class CreateBranchAction
{
    /**
     * @param array{
     *     name: string,
     *     address: string,
     *     phone?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(array $data): Branch
    {
        return Branch::create($data);
    }

    /**
     * @param array{
     *     name: string,
     *     address: string,
     *     phone?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(array $data): Branch
    {
        return $this->handle($data);
    }
}
