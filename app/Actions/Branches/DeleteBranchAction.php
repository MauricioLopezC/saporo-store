<?php

namespace App\Actions\Branches;

use App\Models\Branches\Branch;

class DeleteBranchAction
{
    public function handle(Branch $branch): bool
    {
        return (bool) $branch->delete();
    }

    public function __invoke(Branch $branch): bool
    {
        return $this->handle($branch);
    }
}
