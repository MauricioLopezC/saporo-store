<?php

namespace App\Http\Controllers;

use App\Enums\ProductUnit;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $productService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('products/index', [
            'products' => Product::query()
                ->with('category:id,name', 'supplier:id,name')
                ->when($request->search, fn ($q) => $q->where(
                    fn ($q) => $q->where('name', 'like', "%{$request->search}%")
                        ->orWhere('barcode', 'like', "%{$request->search}%")
                ))
                ->orderBy('name', 'asc')
                ->paginate(20)
                ->withQueryString(),
            'filters' => $request->only('search'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/create', [
            'categories' => Category::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name']),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name']),
            'units' => collect(ProductUnit::cases())->map(fn ($u) => ['value' => $u->value, 'label' => $u->label()]),
            'nextProductCount' => Product::withTrashed()->count() + 1,
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();

        if (empty($data['sku'])) {
            $data['sku'] = $this->productService->generateSku((int) $data['category_id']);
        }

        Product::create($data);

        return to_route('products.index')
            ->with('success', 'Producto creado correctamente.');
    }

    public function show(Product $product): Response
    {
        return Inertia::render('products/show', [
            'product' => $product->load('category:id,name', 'supplier:id,name'),
        ]);
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('products/edit', [
            'product' => $product,
            'categories' => Category::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name']),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name']),
            'units' => collect(ProductUnit::cases())->map(fn ($u) => ['value' => $u->value, 'label' => $u->label()]),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return to_route('products.index')
            ->with('success', 'Producto actualizado correctamente.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return to_route('products.index')
            ->with('success', 'Producto eliminado correctamente.');
    }
}
