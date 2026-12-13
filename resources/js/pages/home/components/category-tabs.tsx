import { SlidersHorizontal, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type {
    CatalogAvailabilityFilter,
    CatalogSortOption,
    CategoryTab,
} from '../types';

export interface CatalogSecondaryFilters {
    availability: CatalogAvailabilityFilter;
    bestSeller: boolean;
    onDiscount: boolean;
    minPrice: string;
    maxPrice: string;
}

interface CategoryTabsProps {
    categories: CategoryTab[];
    activeCategory: string;
    sort: CatalogSortOption;
    filters: CatalogSecondaryFilters;
    onSelectCategory: (categoryId: string) => void;
    onChangeSort: (sort: CatalogSortOption) => void;
    onApplyFilters: (nextFilters: CatalogSecondaryFilters) => void;
    onResetSecondaryFilters: () => void;
}

const AVAILABILITY_OPTIONS: Array<{
    value: CatalogAvailabilityFilter;
    label: string;
}> = [
    { value: 'all', label: 'Semua' },
    { value: 'ready', label: 'Stok Tersedia' },
    { value: 'preorder', label: 'Pre-order' },
];

export function CategoryTabs({
    categories,
    activeCategory,
    sort,
    filters,
    onSelectCategory,
    onChangeSort,
    onApplyFilters,
    onResetSecondaryFilters,
}: CategoryTabsProps) {
    const [isOpen, setIsOpen] = useState(false);
    const [draft, setDraft] = useState<CatalogSecondaryFilters>(filters);
    const popoverRef = useRef<HTMLDivElement>(null);

    const activeFilterCount =
        (filters.availability !== 'all' ? 1 : 0) +
        (filters.bestSeller ? 1 : 0) +
        (filters.onDiscount ? 1 : 0) +
        (filters.minPrice.trim() !== '' || filters.maxPrice.trim() !== ''
            ? 1
            : 0);

    useEffect(() => {
        if (isOpen) {
            setDraft(filters);
        }
    }, [isOpen, filters]);

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const handlePointerDown = (event: MouseEvent) => {
            if (
                popoverRef.current &&
                !popoverRef.current.contains(event.target as Node)
            ) {
                setIsOpen(false);
            }
        };

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setIsOpen(false);
            }
        };

        document.addEventListener('mousedown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('mousedown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [isOpen]);

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        onApplyFilters(draft);
        setIsOpen(false);
    };

    const handleReset = () => {
        onResetSecondaryFilters();
        setDraft({
            availability: 'all',
            bestSeller: false,
            onDiscount: false,
            minPrice: '',
            maxPrice: '',
        });
        setIsOpen(false);
    };

    return (
        <div
            id="katalog-produk"
            className="sticky top-20 z-40 border-b border-gray-200 bg-[#F8F9FB]/95 pt-1 backdrop-blur-md"
        >
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                <div className="no-scrollbar flex min-w-0 items-center gap-4 overflow-x-auto scroll-smooth sm:gap-6">
                    {categories.map((cat) => {
                        const isActive = activeCategory === cat.id;

                        return (
                            <button
                                key={cat.id}
                                type="button"
                                onClick={() => onSelectCategory(cat.id)}
                                className={`shrink-0 cursor-pointer border-b-2 pt-2 pb-2.5 text-xs whitespace-nowrap transition-colors sm:text-sm ${
                                    isActive
                                        ? 'border-[#7D3394] font-semibold text-[#7D3394]'
                                        : 'border-transparent font-normal text-gray-600'
                                }`}
                            >
                                {cat.label}
                            </button>
                        );
                    })}
                </div>

                <div className="flex shrink-0 items-center justify-end gap-2 pb-2 sm:pb-1.5">
                    <div className="relative" ref={popoverRef}>
                        <button
                            type="button"
                            onClick={() => setIsOpen((prev) => !prev)}
                            aria-expanded={isOpen}
                            aria-haspopup="dialog"
                            data-test="catalog-filter-popover-button"
                            className={`inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-lg border px-3 text-xs font-medium ${
                                activeFilterCount > 0 || isOpen
                                    ? 'border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]'
                                    : 'border-gray-200 bg-white text-gray-700'
                            }`}
                        >
                            <SlidersHorizontal className="h-3.5 w-3.5" />
                            <span>Filter</span>
                            {activeFilterCount > 0 && (
                                <span className="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-[#7D3394] px-1 text-[10px] font-bold text-white tabular-nums">
                                    {activeFilterCount}
                                </span>
                            )}
                        </button>

                        {isOpen && (
                            <form
                                role="dialog"
                                aria-label="Filter produk"
                                onSubmit={handleSubmit}
                                className="absolute top-full right-0 z-50 mt-2 flex w-[min(calc(100vw-2rem),320px)] flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-lg"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-sm font-bold text-gray-900">
                                        Filter Produk
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => setIsOpen(false)}
                                        aria-label="Tutup filter"
                                        className="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-lg text-gray-400"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>

                                <div className="flex flex-col gap-2">
                                    <span className="text-xs font-medium text-gray-600">
                                        Ketersediaan
                                    </span>
                                    <div className="flex flex-wrap gap-1.5">
                                        {AVAILABILITY_OPTIONS.map((option) => {
                                            const isSelected =
                                                draft.availability ===
                                                option.value;

                                            return (
                                                <button
                                                    key={option.value}
                                                    type="button"
                                                    onClick={() =>
                                                        setDraft((prev) => ({
                                                            ...prev,
                                                            availability:
                                                                option.value,
                                                        }))
                                                    }
                                                    data-test={`catalog-availability-${option.value}`}
                                                    className={`h-8 cursor-pointer rounded-lg border px-2.5 text-xs ${
                                                        isSelected
                                                            ? 'border-[#E2C9EB] bg-[#F0E6F5] font-semibold text-[#7D3394]'
                                                            : 'border-gray-200 bg-white font-normal text-gray-700'
                                                    }`}
                                                >
                                                    {option.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="flex flex-col gap-2">
                                    <span className="text-xs font-medium text-gray-600">
                                        Tampilkan
                                    </span>
                                    <div className="flex flex-wrap gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDraft((prev) => ({
                                                    ...prev,
                                                    bestSeller:
                                                        !prev.bestSeller,
                                                }))
                                            }
                                            data-test="catalog-best-seller-toggle"
                                            className={`h-8 cursor-pointer rounded-lg border px-2.5 text-xs ${
                                                draft.bestSeller
                                                    ? 'border-[#E2C9EB] bg-[#F0E6F5] font-semibold text-[#7D3394]'
                                                    : 'border-gray-200 bg-white font-normal text-gray-700'
                                            }`}
                                        >
                                            Pilihan Kami
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDraft((prev) => ({
                                                    ...prev,
                                                    onDiscount:
                                                        !prev.onDiscount,
                                                }))
                                            }
                                            data-test="catalog-discount-toggle"
                                            className={`h-8 cursor-pointer rounded-lg border px-2.5 text-xs ${
                                                draft.onDiscount
                                                    ? 'border-[#E2C9EB] bg-[#F0E6F5] font-semibold text-[#7D3394]'
                                                    : 'border-gray-200 bg-white font-normal text-gray-700'
                                            }`}
                                        >
                                            Sedang Promo
                                        </button>
                                    </div>
                                </div>

                                <div className="flex flex-col gap-2">
                                    <span className="text-xs font-medium text-gray-600">
                                        Rentang Harga
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="number"
                                            min={0}
                                            inputMode="numeric"
                                            value={draft.minPrice}
                                            onChange={(event) =>
                                                setDraft((prev) => ({
                                                    ...prev,
                                                    minPrice:
                                                        event.target.value,
                                                }))
                                            }
                                            placeholder="Harga min"
                                            aria-label="Harga minimum"
                                            data-test="catalog-min-price-input"
                                            className="h-9 w-full rounded-lg border border-gray-200 px-2.5 text-xs text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:outline-none"
                                        />
                                        <span className="text-xs text-gray-400">
                                            –
                                        </span>
                                        <input
                                            type="number"
                                            min={0}
                                            inputMode="numeric"
                                            value={draft.maxPrice}
                                            onChange={(event) =>
                                                setDraft((prev) => ({
                                                    ...prev,
                                                    maxPrice:
                                                        event.target.value,
                                                }))
                                            }
                                            placeholder="Harga maks"
                                            aria-label="Harga maksimum"
                                            data-test="catalog-max-price-input"
                                            className="h-9 w-full rounded-lg border border-gray-200 px-2.5 text-xs text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:outline-none"
                                        />
                                    </div>
                                </div>

                                <div className="flex items-center justify-between gap-2 border-t border-gray-100 pt-3">
                                    <button
                                        type="button"
                                        onClick={handleReset}
                                        data-test="catalog-reset-filters-button"
                                        className="h-9 cursor-pointer rounded-lg px-2 text-xs font-semibold text-[#7D3394]"
                                    >
                                        Reset
                                    </button>
                                    <button
                                        type="submit"
                                        data-test="catalog-price-apply-button"
                                        className="h-9 cursor-pointer rounded-lg bg-[#7D3394] px-4 text-xs font-bold text-white"
                                    >
                                        Terapkan
                                    </button>
                                </div>
                            </form>
                        )}
                    </div>

                    <select
                        aria-label="Urutkan produk"
                        value={sort}
                        onChange={(event) =>
                            onChangeSort(
                                event.target.value as CatalogSortOption,
                            )
                        }
                        data-test="catalog-sort-select"
                        className="h-9 cursor-pointer rounded-lg border border-gray-200 bg-white px-2.5 text-xs font-medium text-gray-700 focus:border-[#7D3394] focus:outline-none"
                    >
                        <option value="popular">Paling Populer</option>
                        <option value="newest">Terbaru</option>
                        <option value="price_asc">Harga Terendah</option>
                        <option value="price_desc">Harga Tertinggi</option>
                        <option value="rating">Rating Tertinggi</option>
                    </select>
                </div>
            </div>
        </div>
    );
}
