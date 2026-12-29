<?php

namespace App\Actions\Purchases;

use Illuminate\Support\Facades\DB;
use stdClass;

class GeneratePurchaseNumberAction
{
    public const string DEFAULT_PREFIX = 'CMP';

    public function handle(string $prefix = self::DEFAULT_PREFIX): string
    {
        return DB::transaction(function () use ($prefix): string {
            DB::table('purchase_sequences')->insertOrIgnore([
                'prefix' => $prefix,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var stdClass&object{last_number: int|numeric-string} $sequence */
            $sequence = DB::table('purchase_sequences')
                ->where('prefix', $prefix)
                ->lockForUpdate()
                ->sole();

            $nextNumber = (int) $sequence->last_number + 1;

            DB::table('purchase_sequences')
                ->where('prefix', $prefix)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => now(),
                ]);

            return sprintf('%s-%06d', $prefix, $nextNumber);
        });
    }

    public function __invoke(string $prefix = self::DEFAULT_PREFIX): string
    {
        return $this->handle($prefix);
    }
}
