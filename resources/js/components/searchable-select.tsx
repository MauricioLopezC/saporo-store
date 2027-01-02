import { CheckIcon, ChevronDownIcon, SearchIcon, XIcon } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

export interface SearchableSelectOption {
    value: string;
    label: string;
    sublabel?: string;
    keywords?: string;
}

interface SearchableSelectProps {
    id?: string;
    name?: string;
    options: SearchableSelectOption[];
    value: string;
    onValueChange: (value: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    clearable?: boolean;
    disabled?: boolean;
    required?: boolean;
    className?: string;
    'aria-invalid'?: boolean;
}

export default function SearchableSelect({
    id,
    name,
    options,
    value,
    onValueChange,
    placeholder = 'Seleccionar...',
    searchPlaceholder = 'Buscar...',
    emptyText = 'Sin resultados',
    clearable = false,
    disabled = false,
    required = false,
    className,
    'aria-invalid': ariaInvalid,
}: SearchableSelectProps) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [highlightedIndex, setHighlightedIndex] = useState(0);
    const containerRef = useRef<HTMLDivElement>(null);
    const searchInputRef = useRef<HTMLInputElement>(null);
    const listboxId = useId();

    const selectedOption = useMemo(
        () => options.find((opt) => opt.value === value) ?? null,
        [options, value],
    );

    const filteredOptions = useMemo(() => {
        const trimmed = query.trim().toLowerCase();

        if (trimmed === '') {
            return options.slice(0, 80);
        }

        return options
            .filter((opt) => {
                const haystack = [opt.label, opt.sublabel, opt.keywords]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase();

                return haystack.includes(trimmed);
            })
            .slice(0, 80);
    }, [options, query]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const frame = requestAnimationFrame(() => {
            searchInputRef.current?.focus();
        });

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
            cancelAnimationFrame(frame);
            document.removeEventListener('mousedown', handleOutside);
        };
    }, [open]);

    function selectOption(opt: SearchableSelectOption) {
        onValueChange(opt.value);
        setOpen(false);
        setQuery('');
    }

    function handleKeyDown(e: React.KeyboardEvent<HTMLInputElement>) {
        if (e.nativeEvent.isComposing) {
            return;
        }

        if (e.key === 'Escape') {
            e.preventDefault();
            setOpen(false);
            setQuery('');

            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();

            if (filteredOptions.length > 0) {
                setHighlightedIndex((prev) =>
                    prev < filteredOptions.length - 1 ? prev + 1 : 0,
                );
            }

            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();

            if (filteredOptions.length > 0) {
                setHighlightedIndex((prev) =>
                    prev > 0 ? prev - 1 : filteredOptions.length - 1,
                );
            }

            return;
        }

        if (e.key === 'Enter') {
            e.preventDefault();
            const target = filteredOptions[highlightedIndex];

            if (target) {
                selectOption(target);
            }
        }
    }

    return (
        <div ref={containerRef} className={cn('relative w-full', className)}>
            {name && (
                <input
                    type="hidden"
                    name={name}
                    value={value}
                    required={required}
                />
            )}

            <button
                id={id}
                type="button"
                role="combobox"
                aria-expanded={open}
                aria-controls={listboxId}
                aria-invalid={ariaInvalid}
                disabled={disabled}
                onClick={() => {
                    setOpen((prev) => !prev);
                    setHighlightedIndex(0);
                }}
                className={cn(
                    'flex min-h-8 w-full items-center justify-between gap-2 rounded-lg border border-input bg-background px-2.5 py-1.5 text-left text-sm shadow-2xs transition-colors outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:bg-input/30 dark:hover:bg-input/50',
                )}
            >
                <span
                    className={cn(
                        'flex min-w-0 flex-1 items-center gap-2 truncate',
                        !selectedOption && 'text-muted-foreground',
                    )}
                >
                    {selectedOption ? (
                        <>
                            {selectedOption.sublabel && (
                                <span className="shrink-0 font-mono text-xs text-muted-foreground">
                                    {selectedOption.sublabel}
                                </span>
                            )}
                            <span className="truncate">
                                {selectedOption.label}
                            </span>
                        </>
                    ) : (
                        placeholder
                    )}
                </span>

                <span className="flex shrink-0 items-center gap-1">
                    {clearable && selectedOption && !disabled && (
                        <span
                            role="button"
                            tabIndex={0}
                            aria-label="Limpiar selección"
                            onClick={(e) => {
                                e.stopPropagation();
                                onValueChange('');
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' || e.key === ' ') {
                                    e.preventDefault();
                                    e.stopPropagation();
                                    onValueChange('');
                                }
                            }}
                            className="rounded-sm p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <XIcon className="size-3.5" aria-hidden="true" />
                        </span>
                    )}
                    <ChevronDownIcon
                        className="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                </span>
            </button>

            {open && (
                <div
                    id={listboxId}
                    role="listbox"
                    className="absolute z-50 mt-1 w-full overflow-hidden rounded-lg border border-border bg-popover text-popover-foreground shadow-md"
                >
                    <div className="relative border-b border-border p-1.5">
                        <SearchIcon
                            className="pointer-events-none absolute top-1/2 left-3.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            ref={searchInputRef}
                            type="text"
                            value={query}
                            onChange={(e) => {
                                setQuery(e.target.value);
                                setHighlightedIndex(0);
                            }}
                            onKeyDown={handleKeyDown}
                            placeholder={searchPlaceholder}
                            autoComplete="off"
                            className="w-full rounded-md bg-transparent py-1 pr-2 pl-7 text-sm outline-none placeholder:text-muted-foreground"
                        />
                    </div>

                    <div className="max-h-60 overflow-y-auto overscroll-contain p-1">
                        {filteredOptions.length === 0 ? (
                            <div className="px-2.5 py-3 text-center text-sm text-muted-foreground">
                                {emptyText}
                            </div>
                        ) : (
                            filteredOptions.map((opt, index) => {
                                const isSelected = opt.value === value;
                                const isHighlighted =
                                    index === highlightedIndex;

                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        role="option"
                                        aria-selected={isSelected}
                                        onMouseEnter={() =>
                                            setHighlightedIndex(index)
                                        }
                                        onMouseDown={(e) => {
                                            e.preventDefault();
                                            selectOption(opt);
                                        }}
                                        className={cn(
                                            'flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors',
                                            isHighlighted &&
                                                'bg-accent text-accent-foreground',
                                        )}
                                    >
                                        <span className="flex min-w-0 flex-1 items-center gap-2 truncate">
                                            {opt.sublabel && (
                                                <span className="shrink-0 font-mono text-xs text-muted-foreground">
                                                    {opt.sublabel}
                                                </span>
                                            )}
                                            <span className="truncate">
                                                {opt.label}
                                            </span>
                                        </span>
                                        {isSelected && (
                                            <CheckIcon
                                                className="size-4 shrink-0 text-primary"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </button>
                                );
                            })
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
