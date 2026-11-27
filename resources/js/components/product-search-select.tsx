import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { search as searchProducts } from '@/actions/App/Http/Controllers/Catalog/ProductController';
import { Input } from '@/components/ui/input';

interface ProductSearchSelectProps {
    selectedProduct: App.Data.Sales.SaleProductOptionData | null;
    onSelect: (product: App.Data.Sales.SaleProductOptionData) => void;
    required?: boolean;
}

export default function ProductSearchSelect({
    selectedProduct,
    onSelect,
    required,
}: ProductSearchSelectProps) {
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<
        App.Data.Sales.SaleProductOptionData[]
    >([]);
    const containerRef = useRef<HTMLDivElement>(null);
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const searchHttp = useHttp<
        Record<string, never>,
        App.Data.Sales.SaleProductOptionData[]
    >({});
    const cancelRef = useRef(searchHttp.cancel);

    useEffect(() => {
        cancelRef.current = searchHttp.cancel;
    });

    const displayValue = open
        ? query
        : selectedProduct
          ? `[${selectedProduct.sku}] ${selectedProduct.name}`
          : '';

    function cancelPendingSearch() {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
            debounceRef.current = null;
        }

        searchHttp.cancel();
    }

    function runSearch(term: string) {
        const trimmed = term.trim();
        const url = searchProducts.url(
            trimmed !== '' ? { query: { q: trimmed } } : undefined,
        );

        searchHttp.cancel();

        return searchHttp
            .get(url)
            .then((items) => {
                const list = items ?? [];
                setResults(list);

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
        }, 250);
    }

    function selectProduct(product: App.Data.Sales.SaleProductOptionData) {
        cancelPendingSearch();
        onSelect(product);
        setQuery('');
        setOpen(false);
    }

    async function handleKeyDown(e: React.KeyboardEvent<HTMLInputElement>) {
        if (e.key !== 'Enter') {
            return;
        }

        e.preventDefault();
        const trimmed = query.trim();

        if (trimmed === '') {
            return;
        }

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
            debounceRef.current = null;
        }

        const lower = trimmed.toLowerCase();
        const currentBarcodeMatch = results.find(
            (p) => p.barcode !== null && p.barcode.toLowerCase() === lower,
        );

        if (currentBarcodeMatch) {
            selectProduct(currentBarcodeMatch);

            return;
        }

        const fetched = await runSearch(trimmed);
        const fetchedBarcodeMatch = fetched.find(
            (p) => p.barcode !== null && p.barcode.toLowerCase() === lower,
        );

        if (fetchedBarcodeMatch) {
            selectProduct(fetchedBarcodeMatch);

            return;
        }

        if (fetched.length === 1) {
            selectProduct(fetched[0]);
        }
    }

    useEffect(() => {
        function handleOutside(e: MouseEvent) {
            if (
                containerRef.current &&
                !containerRef.current.contains(e.target as Node)
            ) {
                setOpen(false);
                setQuery('');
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
            <Input
                value={displayValue}
                onChange={(e) => {
                    const nextQuery = e.target.value;
                    setQuery(nextQuery);
                    setOpen(true);
                    scheduleSearch(nextQuery);
                }}
                onFocus={() => {
                    setQuery('');
                    setOpen(true);
                    void runSearch('');
                }}
                onKeyDown={handleKeyDown}
                placeholder="Buscar por nombre, SKU o código de barras…"
            />

            {/* Hidden input for native browser required validation */}
            <input
                type="text"
                value={selectedProduct ? String(selectedProduct.id) : ''}
                required={required}
                onChange={() => {}}
                tabIndex={-1}
                aria-hidden="true"
                className="sr-only"
            />

            {open && (
                <div className="absolute z-50 mt-1 max-h-60 w-full overflow-auto rounded-md border bg-background shadow-md">
                    {searchHttp.processing ? (
                        <div className="px-3 py-2 text-sm text-muted-foreground">
                            Buscando...
                        </div>
                    ) : results.length === 0 ? (
                        <div className="px-3 py-2 text-sm text-muted-foreground">
                            Sin resultados
                        </div>
                    ) : (
                        results.map((p) => (
                            <button
                                key={p.id}
                                type="button"
                                className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-accent"
                                onMouseDown={() => selectProduct(p)}
                            >
                                <span className="shrink-0 font-mono text-xs text-muted-foreground">
                                    {p.sku}
                                </span>
                                <span className="flex-1 truncate">
                                    {p.name}
                                </span>
                                {p.barcode && (
                                    <span className="ml-auto shrink-0 text-xs text-muted-foreground">
                                        {p.barcode}
                                    </span>
                                )}
                            </button>
                        ))
                    )}
                </div>
            )}
        </div>
    );
}
