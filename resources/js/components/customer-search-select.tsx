import { useHttp } from '@inertiajs/react';
import { XIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { search as searchCustomers } from '@/actions/App/Http/Controllers/Customers/CustomerController';
import { Input } from '@/components/ui/input';

interface CustomerSearchSelectProps {
    selectedCustomer: App.Data.Shared.OptionData | null;
    onSelect: (customer: App.Data.Shared.OptionData | null) => void;
}

export default function CustomerSearchSelect({
    selectedCustomer,
    onSelect,
}: CustomerSearchSelectProps) {
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<App.Data.Shared.OptionData[]>([]);
    const containerRef = useRef<HTMLDivElement>(null);
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const searchHttp = useHttp<
        Record<string, never>,
        App.Data.Shared.OptionData[]
    >({});
    const cancelRef = useRef(searchHttp.cancel);

    useEffect(() => {
        cancelRef.current = searchHttp.cancel;
    });

    const displayValue = open ? query : (selectedCustomer?.name ?? '');

    function cancelPendingSearch() {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
            debounceRef.current = null;
        }

        searchHttp.cancel();
    }

    function runSearch(term: string) {
        const trimmed = term.trim();
        const url = searchCustomers.url(
            trimmed !== '' ? { query: { q: trimmed } } : undefined,
        );

        searchHttp.cancel();

        return searchHttp
            .get(url)
            .then((items) => {
                setResults(items ?? []);
            })
            .catch(() => {});
    }

    function scheduleSearch(term: string) {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            void runSearch(term);
        }, 250);
    }

    function selectCustomer(customer: App.Data.Shared.OptionData | null) {
        cancelPendingSearch();
        onSelect(customer);
        setQuery('');
        setOpen(false);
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
            <div className="relative">
                <Input
                    id="customer_id"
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
                    placeholder="Consumidor final"
                    className={selectedCustomer ? 'pr-8' : undefined}
                />
                {selectedCustomer && !open && (
                    <button
                        type="button"
                        onClick={() => selectCustomer(null)}
                        aria-label="Limpiar cliente"
                        className="absolute top-1/2 right-2 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground hover:text-foreground"
                    >
                        <XIcon className="h-3.5 w-3.5" />
                    </button>
                )}
            </div>

            {open && (
                <div className="absolute z-50 mt-1 max-h-60 w-full overflow-auto rounded-md border bg-background shadow-md">
                    <button
                        type="button"
                        className="flex w-full items-center border-b px-3 py-2 text-left text-sm text-muted-foreground hover:bg-accent"
                        onMouseDown={() => selectCustomer(null)}
                    >
                        Consumidor final
                    </button>

                    {searchHttp.processing ? (
                        <div className="px-3 py-2 text-sm text-muted-foreground">
                            Buscando...
                        </div>
                    ) : results.length === 0 ? (
                        <div className="px-3 py-2 text-sm text-muted-foreground">
                            Sin resultados
                        </div>
                    ) : (
                        results.map((c) => (
                            <button
                                key={c.id}
                                type="button"
                                className="flex w-full items-center px-3 py-2 text-left text-sm hover:bg-accent"
                                onMouseDown={() => selectCustomer(c)}
                            >
                                <span className="truncate">{c.name}</span>
                            </button>
                        ))
                    )}
                </div>
            )}
        </div>
    );
}
