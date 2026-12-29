<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\ApplyBulkPriceUpdateAction;
use App\Actions\Catalog\PreviewBulkPriceUpdateAction;
use App\Data\Catalog\BulkPricePreviewItemData;
use App\Data\Shared\OptionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ApplyBulkPriceUpdateRequest;
use App\Http\Requests\Catalog\PreviewBulkPriceUpdateRequest;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BulkPriceUpdateController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('bulkUpdatePrices', Product::class);

        return Inertia::render('products/bulk-prices', [
            'categories' => OptionData::collect(
                Category::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'suppliers' => OptionData::collect(
                Supplier::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name'])
            ),
        ]);
    }

    public function preview(
        PreviewBulkPriceUpdateRequest $request,
        PreviewBulkPriceUpdateAction $previewBulkPriceUpdate,
    ): JsonResponse {
        Gate::authorize('bulkUpdatePrices', Product::class);

        $items = $previewBulkPriceUpdate->handle($request->validated());

        return response()->json([
            'items' => BulkPricePreviewItemData::collect($items),
            'summary' => [
                'count' => $items->count(),
            ],
        ]);
    }

    public function store(
        ApplyBulkPriceUpdateRequest $request,
        ApplyBulkPriceUpdateAction $applyBulkPriceUpdate,
    ): RedirectResponse {
        Gate::authorize('bulkUpdatePrices', Product::class);

        $result = $applyBulkPriceUpdate->handle(
            data: $request->validated(),
            userId: $request->user()?->id,
        );

        $count = $result['updated_count'];

        $message = $count === 0
            ? 'No hubo cambios de precio para aplicar.'
            : "Se actualizaron {$count} producto".($count === 1 ? '' : 's').' correctamente.';

        return to_route('products.bulk-prices.index')
            ->with('success', $message);
    }
}
