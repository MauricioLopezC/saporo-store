<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @phpstan-type ApplyBulkPriceUpdateInput array{
 *     supplier_id?: int|numeric-string|null,
 *     category_id?: int|numeric-string|null,
 *     product_ids?: array<int, int|numeric-string>|null,
 *     percentage: float|int|numeric-string,
 *     apply_to: string,
 *     rounding: string,
 *     reason?: string|null,
 * }
 */
class ApplyBulkPriceUpdateAction
{
    public function __construct(
        public PreviewBulkPriceUpdateAction $previewBulkPriceUpdate,
    ) {}

    /**
     * @param  ApplyBulkPriceUpdateInput  $data
     * @return array{updated_count: int, batch_id: string}
     */
    public function handle(array $data, ?int $userId = null): array
    {
        return DB::transaction(function () use ($data, $userId): array {
            $percentage = (float) $data['percentage'];
            $applyTo = (string) $data['apply_to'];
            $rounding = (string) $data['rounding'];
            $reason = isset($data['reason']) && trim((string) $data['reason']) !== ''
                ? trim((string) $data['reason'])
                : null;

            $batchId = Str::uuid()->toString();
            $updatedCount = 0;

            /** @var Collection<int, Product> $products */
            $products = $this->previewBulkPriceUpdate
                ->buildQuery($data)
                ->lockForUpdate()
                ->get(['id', 'sku', 'name', 'price', 'cost']);

            foreach ($products as $product) {
                $item = $this->previewBulkPriceUpdate->computeItem(
                    product: $product,
                    percentage: $percentage,
                    applyTo: $applyTo,
                    rounding: $rounding,
                );

                $priceChanged = $item->new_price !== $item->current_price;
                $costChanged = $item->new_cost !== $item->current_cost;

                if (! $priceChanged && ! $costChanged) {
                    continue;
                }

                $updates = [];

                if ($priceChanged) {
                    $updates['price'] = $item->new_price;
                }

                if ($costChanged) {
                    $updates['cost'] = $item->new_cost;
                }

                $product->update($updates);

                PriceChange::create([
                    'product_id' => $product->id,
                    'user_id' => $userId,
                    'previous_price' => $item->current_price,
                    'new_price' => $item->new_price,
                    'previous_cost' => $item->current_cost,
                    'new_cost' => $item->new_cost,
                    'percentage' => number_format($percentage, 2, '.', ''),
                    'reason' => $reason,
                    'batch_id' => $batchId,
                ]);

                $updatedCount++;
            }

            return [
                'updated_count' => $updatedCount,
                'batch_id' => $batchId,
            ];
        });
    }
}
