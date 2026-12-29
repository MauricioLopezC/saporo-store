<?php

namespace App\Actions\Sales;

use App\Models\Branches\Branch;
use Illuminate\Support\Facades\DB;
use stdClass;

class GenerateSaleNumberAction
{
    public const string DEFAULT_PREFIX = 'VTA';

    public function handle(Branch|int $branch): string
    {
        $branchModel = $branch instanceof Branch
            ? $branch
            : Branch::query()->findOrFail($branch);

        $prefix = $branchModel->sale_prefix ?: self::DEFAULT_PREFIX;

        return DB::transaction(function () use ($prefix): string {
            DB::table('sale_sequences')->insertOrIgnore([
                'prefix' => $prefix,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var stdClass&object{last_number: int|numeric-string} $sequence */
            $sequence = DB::table('sale_sequences')
                ->where('prefix', $prefix)
                ->lockForUpdate()
                ->sole();

            $nextNumber = (int) $sequence->last_number + 1;

            DB::table('sale_sequences')
                ->where('prefix', $prefix)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => now(),
                ]);

            return sprintf('%s-%06d', $prefix, $nextNumber);
        });
    }

    public function __invoke(Branch|int $branch): string
    {
        return $this->handle($branch);
    }
}
