import { useHttp } from '@inertiajs/react';
import { MapPinIcon, ScanBarcodeIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { search as searchProducts } from '@/actions/App/Http/Controllers/Catalog/ProductController';
import { Input } from '@/components/ui/input';

interface ProductSearchSelectProps {
    onSelect: (product: App.Data.Sales.SaleProductOptionData) => void;
    onNotFound?: (term: string) => void;
    branchId?: number | '';
    supplierId?: number | '';
    priceDisplay?: 'price' | 'cost';
    placeholder?: string;
}

export default function ProductSearchSelect({
    onSelect,
    onNotFound,
    branchId,
    supplierId,
    priceDisplay = 'price',
    placeholder = 'Escanear código de barras o buscar por nombre / SKU...',
}: ProductSearchSelectProps) {
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<
        App.Data.Sales.SaleProductOptionData[]
    >([]);
    const [highlightedIndex, setHighlightedIndex] = useState(-1);
    const [lastFetchedQuery, setLastFetchedQuery] = useState<string | null>(
        null,
    );
    const containerRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const searchHttp = useHttp<
        Record<string, never>,
        App.Data.Sales.SaleProductOptionData[]
    >({});
    const cancelRef = useRef(searchHttp.cancel);

    useEffect(() => {
        cancelRef.current = searchHttp.cancel;
    });

    function cancelPendingSearch() {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
            debounceRef.current = null;
        }

        searchHttp.cancel();
    }

    function runSearch(term: string) {
        const trimmed = term.trim();
        const queryParams: Record<string, string | number> = {};

        if (trimmed !== '') {
            queryParams.q = trimmed;
        }

        if (branchId !== undefined && branchId !== '') {
            queryParams.branch_id = Number(branchId);
        }

        if (supplierId !== undefined && supplierId !== '') {
            queryParams.supplier_id = Number(supplierId);
        }

        const url = searchProducts.url(
            Object.keys(queryParams).length > 0
                ? { query: queryParams }
                : undefined,
        );

        searchHttp.cancel();

        return searchHttp
            .get(url)
            .then((items) => {
                const list = items ?? [];
                setResults(list);
                setLastFetchedQuery(trimmed);
                setHighlightedIndex(-1);

                return list;
            })
            .catch(() => [] as App.Data.Sales.SaleProductOptionData[]);
    }

    function scheduleSearch(term: string) {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            void runSearch(term);
        }, 200);
    }

    function selectProduct(product: App.Data.Sales.SaleProductOptionData) {
        cancelPendingSearch();
        onSelect(product);
        setQuery('');
        setResults([]);
        setLastFetchedQuery(null);
        setHighlightedIndex(-1);
        setOpen(false);
        requestAnimationFrame(() => {
            inputRef.current?.focus();
        });
    }

    function findExactMatch(
        list: App.Data.Sales.SaleProductOptionData[],
        term: string,
    ): App.Data.Sales.SaleProductOptionData | null {
        const lower = term.toLowerCase();

        return (
            list.find(
                (p) => p.barcode !== null && p.barcode.toLowerCase() === lower,
            ) ??
            list.find((p) => p.sku.toLowerCase() === lower) ??
            null
        );
    }

    async function handleKeyDown(e: React.KeyboardEvent<HTMLInputElement>) {
        if (e.key === 'Escape') {
            setOpen(false);
            setHighlightedIndex(-1);

            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();

            if (!open) {
                setOpen(true);

                return;
            }

            if (results.length > 0) {
                setHighlightedIndex((prev) =>
                    prev < results.length - 1 ? prev + 1 : 0,
                );
            }

            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();

            if (results.length > 0) {
                setHighlightedIndex((prev) =>
                    prev > 0 ? prev - 1 : results.length - 1,
                );
            }

            return;
        }

        if (e.key !== 'Enter') {
            return;
        }

        e.preventDefault();

        if (
            open &&
            highlightedIndex >= 0 &&
            highlightedIndex < results.length
        ) {
            selectProduct(results[highlightedIndex]);

            return;
        }

        const trimmed = query.trim();

        if (trimmed === '') {
            return;
        }

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
            debounceRef.current = null;
        }

        if (lastFetchedQuery === trimmed) {
            const currentExact = findExactMatch(results, trimmed);

            if (currentExact) {
                selectProduct(currentExact);

                return;
            }

            if (results.length === 1) {
                selectProduct(results[0]);

                return;
            }
        }

        const fetched = await runSearch(trimmed);
        const fetchedExact = findExactMatch(fetched, trimmed);

        if (fetchedExact) {
            selectProduct(fetchedExact);

            return;
        }

        if (fetched.length === 1) {
            selectProduct(fetched[0]);

            return;
        }

        if (fetched.length === 0) {
            onNotFound?.(trimmed);
            inputRef.current?.select();

            return;
        }

        setOpen(true);
    }

    useEffect(() => {
        function handleOutside(e: MouseEvent) {
            if (
                containerRef.current &&
                !containerRef.current.contains(e.target as Node)
            ) {
                setOpen(false);
                setHighlightedIndex(-1);
            }
        }

        document.addEventListener('mousedown', handleOutside);

        return () => {
            document.removeEventListener('mousedown', handleOutside);

            if (debounceRef.current) {
                clearTimeout(debounceRef.current);
            }

            cancelRef.current();
        };
    }, []);

    return (
        <div ref={containerRef} className="relative">
            <ScanBarcodeIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                ref={inputRef}
                id="product_pos_search"
                value={query}
                onChange={(e) => {
                    const nextQuery = e.target.value;
                    setQuery(nextQuery);
                    setOpen(true);
                    scheduleSearch(nextQuery);
                }}
                onFocus={() => {
                    setOpen(true);
                    void runSearch(query);
                }}
                onKeyDown={handleKeyDown}
                placeholder={placeholder}
                autoComplete="off"
                className="pl-9"
            />

            {open && (
                <div className="absolute z-50 mt-1 max-h-72 w-full overflow-auto rounded-md border bg-background shadow-md">
                    {searchHttp.processing ? (
                        <div className="px-3 py-2 text-sm text-muted-foreground">
                            Buscando...
                        </div>
                    ) : results.length === 0 ? (
                        <div className="px-3 py-2 text-sm text-muted-foreground">
                            Sin resultados
                        </div>
                    ) : (
                        results.map((p, index) => (
                            <button
                                key={p.id}
                                type="button"
                                className={`flex w-full flex-col gap-0.5 px-3 py-2 text-left text-sm hover:bg-accent ${
                                    index === highlightedIndex
                                        ? 'bg-accent'
                                        : ''
                                }`}
                                onMouseEnter={() => setHighlightedIndex(index)}
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    selectProduct(p);
                                }}
                            >
                                <div className="flex w-full items-center gap-2">
                                    <span className="shrink-0 font-mono text-xs text-muted-foreground">
                                        {p.sku}
                                    </span>
                                    <span className="flex-1 truncate font-medium">
                                        {p.name}
                                    </span>
                                    <span className="shrink-0 text-xs font-semibold tabular-nums">
                                        {priceDisplay === 'cost'
                                            ? `Costo $${Number(p.cost ?? 0).toFixed(2)}`
                                            : `$${Number(p.price).toFixed(2)}`}
                                    </span>
                                </div>
                                {(p.available_stock !== null ||
                                    p.location ||
                                    p.barcode) && (
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground">
                                        {p.available_stock !== null && (
                                            <span
                                                className={
                                                    p.available_stock <= 0
                                                        ? 'font-medium text-destructive'
                                                        : 'text-emerald-700 dark:text-emerald-400'
                                                }
                                            >
                                                Stock:{' '}
                                                {Number(
                                                    p.available_stock,
                                                ).toLocaleString('es')}
                                            </span>
                                        )}
                                        {p.location && (
                                            <span className="inline-flex items-center gap-1">
                                                <MapPinIcon className="size-3" />
                                                {p.location}
                                            </span>
                                        )}
                                        {p.barcode && (
                                            <span className="font-mono">
                                                {p.barcode}
                                            </span>
                                        )}
                                    </div>
                                )}
                            </button>
                        ))
                    )}
                </div>
            )}
        </div>
    );
}
