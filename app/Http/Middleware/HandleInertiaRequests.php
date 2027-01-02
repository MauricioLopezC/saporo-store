<?php

namespace App\Http\Middleware;

use App\Data\Users\UserData;
use App\Models\Inventory\ProductStock;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user() ? UserData::from($request->user()) : null,
                'can' => $request->user() ? [
                    'viewProductCost' => $request->user()->isAdmin(),
                    'manageProducts' => $request->user()->isAdmin(),
                    'bulkUpdatePrices' => $request->user()->isAdmin(),
                    'manageCategories' => $request->user()->isAdmin(),
                    'manageSuppliers' => $request->user()->isAdmin(),
                    'manageBranches' => $request->user()->isAdmin(),
                    'manageUsers' => $request->user()->isAdmin(),
                    'managePurchases' => $request->user()->isAdmin(),
                    'manageProductStock' => $request->user()->isAdmin(),
                    'createStockMovements' => true,
                    'adjustStock' => $request->user()->isAdmin(),
                    'createStockTransfers' => true,
                    'cancelOrDeleteCompletedSales' => $request->user()->isAdmin(),
                    'closeCashRegister' => $request->user()->isAdmin(),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
            'lowStockCount' => fn () => $request->user()
                ? ProductStock::whereColumn('stock', '<=', 'min_stock')->count()
                : 0,
        ];
    }
}
