<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockTransfer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type StockTransferItemInput array{
 *     product_id: int|numeric-string,
 *     quantity: float|int|numeric-string,
 * }
 * @phpstan-type CreateStockTransferInput array{
 *     from_branch_id: int|numeric-string,
 *     to_branch_id: int|numeric-string,
 *     notes?: string|null,
 *     items: array<int, StockTransferItemInput>,
 * }
 */
class CreateStockTransferAction
{
    public function __construct(
        private readonly GenerateTransferNumberAction $generateTransferNumber,
        private readonly ApplyStockMovementAction $applyStockMovement,
    ) {}

    /**
     * @param  CreateStockTransferInput  $data
     */
    public function handle(array $data, ?int $userId = null): StockTransfer
    {
        return DB::transaction(function () use ($data, $userId): StockTransfer {
            $fromBranchId = (int) $data['from_branch_id'];
            $toBranchId = (int) $data['to_branch_id'];

            if ($fromBranchId === $toBranchId) {
                throw ValidationException::withMessages([
                    'to_branch_id' => 'La sucursal de destino debe ser distinta a la de origen.',
                ]);
            }

            $fromBranch = Branch::query()->findOrFail($fromBranchId);
            $toBranch = Branch::query()->findOrFail($toBranchId);

            $items = array_values($data['items']);
            if ($items === []) {
                throw ValidationException::withMessages([
                    'items' => 'Debe agregar al menos un producto a la transferencia.',
                ]);
            }

            /** @var array<int, float> $requiredByProduct */
            $requiredByProduct = [];
            foreach ($items as $index => $item) {
                $productId = (int) $item['product_id'];
                $quantity = round((float) $item['quantity'], 3);

                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'La cantidad debe ser mayor a cero.',
                    ]);
                }

                $requiredByProduct[$productId] = round(($requiredByProduct[$productId] ?? 0.0) + $quantity, 3);
            }

            $productIds = array_keys($requiredByProduct);
            sort($productIds);

            $originStocks = ProductStock::query()
                ->where('branch_id', $fromBranchId)
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->get(['id', 'name'])
                ->keyBy('id');

            foreach ($items as $index => $item) {
                $productId = (int) $item['product_id'];
                $originStock = $originStocks->get($productId);
                $available = $originStock !== null ? (float) $originStock->stock : 0.0;
                $needed = $requiredByProduct[$productId];

                if ($available < $needed) {
                    $product = $products->get($productId);
                    $productName = $product !== null ? $product->name : "Producto #{$productId}";

                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Stock insuficiente en {$fromBranch->name} para '{$productName}'. Disponible: {$available}",
                    ]);
                }
            }

            $notes = isset($data['notes']) && trim($data['notes']) !== ''
                ? trim($data['notes'])
                : null;

            $transfer = StockTransfer::create([
                'transfer_number' => $this->generateTransferNumber->handle(),
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'user_id' => $userId ?? Auth::id(),
                'notes' => $notes,
            ]);

            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $quantity = round((float) $item['quantity'], 3);

                $transfer->items()->create([
                    'product_id' => $productId,
                    'quantity' => $quantity,
                ]);

                $this->applyStockMovement->handle([
                    'product_id' => $productId,
                    'branch_id' => $fromBranchId,
                    'type' => StockMovementType::TransferOut,
                    'quantity' => $quantity,
                    'reason' => "Transferencia {$transfer->transfer_number} hacia {$toBranch->name}",
                    'reason_code' => StockMovementReason::Transfer,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                ], $userId);

                $this->applyStockMovement->handle([
                    'product_id' => $productId,
                    'branch_id' => $toBranchId,
                    'type' => StockMovementType::TransferIn,
                    'quantity' => $quantity,
                    'reason' => "Transferencia {$transfer->transfer_number} desde {$fromBranch->name}",
                    'reason_code' => StockMovementReason::Transfer,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                ], $userId);
            }

            return $transfer->load(['fromBranch:id,name', 'toBranch:id,name', 'user:id,name', 'items.product:id,name,sku']);
        });
    }

    /**
     * @param  CreateStockTransferInput  $data
     */
    public function __invoke(array $data, ?int $userId = null): StockTransfer
    {
        return $this->handle($data, $userId);
    }
}
