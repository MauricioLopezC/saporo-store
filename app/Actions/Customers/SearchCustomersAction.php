<?php

namespace App\Actions\Customers;

use App\Models\Customers\Customer;
use Illuminate\Database\Eloquent\Collection;

class SearchCustomersAction
{
    /**
     * @param array{
     *     q?: string|null,
     *     active_only?: bool,
     *     limit?: int,
     * } $filters
     * @return Collection<int, Customer>
     */
    public function handle(array $filters = []): Collection
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $activeOnly = (bool) ($filters['active_only'] ?? true);
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 20)));

        return Customer::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->when($q !== '', fn ($query) => $query->where(
                fn ($subQuery) => $subQuery->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
            ))
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email', 'phone', 'address', 'is_active']);
    }

    /**
     * @param array{
     *     q?: string|null,
     *     active_only?: bool,
     *     limit?: int,
     * } $filters
     * @return Collection<int, Customer>
     */
    public function __invoke(array $filters = []): Collection
    {
        return $this->handle($filters);
    }
}
