import { Head, router } from '@inertiajs/react';
import {
    AlertCircle,
    Loader2,
    PackageOpen,
    RefreshCw,
    RotateCcw,
    Search,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { HomeLayout } from '@/layouts/home-layout';
import { home } from '@/routes';
import { CategoryTabs } from './components/category-tabs';
import { HeroBanner } from './components/hero-banner';
import { HomeFaqSection } from './components/home-faq-section';
import { ProductCard, ProductCardSkeleton } from './components/product-card';
import type {
    CatalogAvailabilityFilter,
    CatalogPageData,
    CatalogProduct,
    CatalogSortOption,
    CategoryTab,
    HomeFilters,
} from './types';

interface HomePageProps {
    categories: CategoryTab[];
    catalog: CatalogPageData;
    filters: HomeFilters;
    hasAnyProducts: boolean;
}

interface ActiveCatalogFilterState {
    category: string;
    search: string;
    availability: CatalogAvailabilityFilter;
    minPrice: string;
    maxPrice: string;
    bestSeller: boolean;
    onDiscount: boolean;
    sort: CatalogSortOption;
}

const FILTER_SKELETON_COUNT = 12;
const LOAD_MORE_SKELETON_COUNT = 6;
const SEARCH_DEBOUNCE_MS = 320;

function mergeUniqueProducts(
    previous: CatalogProduct[],
    incoming: CatalogProduct[],
): CatalogProduct[] {
    const seen = new Set(previous.map((item) => item.id));
    const merged = [...previous];

    for (const item of incoming) {
        if (!seen.has(item.id)) {
            seen.add(item.id);
            merged.push(item);
        }
    }

    return merged;
}

function buildFilterKey(state: ActiveCatalogFilterState): string {
    return [
        state.category || 'all',
        state.search.trim(),
        state.availability,
        state.minPrice.trim(),
        state.maxPrice.trim(),
        state.bestSeller ? '1' : '0',
        state.onDiscount ? '1' : '0',
        state.sort,
    ].join('::');
}

function normalizeStateFromProps(
    filters: HomeFilters,
): ActiveCatalogFilterState {
    return {
        category: filters.category || 'all',
        search: filters.search ?? '',
        availability: filters.availability ?? 'all',
        minPrice: filters.min_price ?? '',
        maxPrice: filters.max_price ?? '',
        bestSeller: Boolean(filters.best_seller),
        onDiscount: Boolean(filters.on_discount),
        sort: filters.sort ?? 'popular',
    };
}

export default function HomePage({
    categories,
    catalog,
    filters,
    hasAnyProducts,
}: HomePageProps) {
    const initialState = normalizeStateFromProps(filters);

    const [filterState, setFilterState] =
        useState<ActiveCatalogFilterState>(initialState);
    const [products, setProducts] = useState<CatalogProduct[]>(catalog.data);
    const [isFiltering, setIsFiltering] = useState(false);
    const [isLoadingMore, setIsLoadingMore] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);

    const lastSyncedFilterKeyRef = useRef(buildFilterKey(initialState));
    const lastRequestRef = useRef<{
        state: ActiveCatalogFilterState;
        page: number;
    }>({
        state: initialState,
        page: catalog.current_page,
    });
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        const incomingState = normalizeStateFromProps(filters);
        const incomingFilterKey = buildFilterKey(incomingState);

        if (
            catalog.current_page <= 1 ||
            incomingFilterKey !== lastSyncedFilterKeyRef.current
        ) {
            setProducts(catalog.data);
            lastSyncedFilterKeyRef.current = incomingFilterKey;
        } else {
            setProducts((prev) => mergeUniqueProducts(prev, catalog.data));
        }

        setFilterState(incomingState);
        setLoadError(null);
    }, [catalog, filters]);

    useEffect(() => {
        return () => {
            if (debounceRef.current) {
                clearTimeout(debounceRef.current);
            }
        };
    }, []);

    const fetchCatalog = (
        nextState: ActiveCatalogFilterState,
        nextPage: number,
        mode: 'filter' | 'load-more',
    ) => {
        lastRequestRef.current = {
            state: nextState,
            page: nextPage,
        };

        const query: Record<string, string | number> = {};

        if (nextState.category && nextState.category !== 'all') {
            query.category = nextState.category;
        }

        const trimmedSearch = nextState.search.trim();
        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (nextState.availability !== 'all') {
            query.availability = nextState.availability;
        }

        if (nextState.minPrice.trim() !== '') {
            query.min_price = nextState.minPrice.trim();
        }

        if (nextState.maxPrice.trim() !== '') {
            query.max_price = nextState.maxPrice.trim();
        }

        if (nextState.bestSeller) {
            query.best_seller = 1;
        }

        if (nextState.onDiscount) {
            query.on_discount = 1;
        }

        if (nextState.sort !== 'popular') {
            query.sort = nextState.sort;
        }

        if (nextPage > 1) {
            query.page = nextPage;
        }

        setLoadError(null);

        if (mode === 'filter') {
            setIsFiltering(true);
        } else {
            setIsLoadingMore(true);
        }

        router.get(
            home.url({ query }),
            {},
            {
                only: ['catalog', 'filters', 'hasAnyProducts'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onError: () => {
                    setLoadError(
                        'Gagal memuat katalog produk. Periksa koneksi internet Anda lalu coba lagi.',
                    );
                },
                onFinish: () => {
                    setIsFiltering(false);
                    setIsLoadingMore(false);
                },
            },
        );
    };

    const applyImmediateFilter = (
        updater: (prev: ActiveCatalogFilterState) => ActiveCatalogFilterState,
    ) => {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        const nextState = updater(filterState);
        setFilterState(nextState);
        fetchCatalog(nextState, 1, 'filter');
    };

    const handleSelectCategory = (categoryId: string) => {
        applyImmediateFilter((prev) => ({
            ...prev,
            category: categoryId,
        }));
    };

    const handleSearchChange = (value: string) => {
        const nextState = { ...filterState, search: value };
        setFilterState(nextState);

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            fetchCatalog(nextState, 1, 'filter');
        }, SEARCH_DEBOUNCE_MS);
    };

    const handlePriceRangeSubmit = (
        event: React.FormEvent<HTMLFormElement>,
    ) => {
        event.preventDefault();
        fetchCatalog(filterState, 1, 'filter');
    };

    const handleResetFilters = () => {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        const resetState: ActiveCatalogFilterState = {
            category: 'all',
            search: '',
            availability: 'all',
            minPrice: '',
            maxPrice: '',
            bestSeller: false,
            onDiscount: false,
            sort: 'popular',
        };
        setFilterState(resetState);
        fetchCatalog(resetState, 1, 'filter');
    };

    const handleLoadMore = () => {
        if (isLoadingMore || isFiltering || !catalog.has_more) {
            return;
        }

        fetchCatalog(filterState, catalog.current_page + 1, 'load-more');
    };

    const handleRetry = () => {
        const { state, page } = lastRequestRef.current;
        fetchCatalog(state, page, page > 1 ? 'load-more' : 'filter');
    };

    const hasActiveFilter =
        filterState.category !== 'all' ||
        filterState.search.trim() !== '' ||
        filterState.availability !== 'all' ||
        filterState.minPrice.trim() !== '' ||
        filterState.maxPrice.trim() !== '' ||
        filterState.bestSeller ||
        filterState.onDiscount ||
        filterState.sort !== 'popular';

    return (
        <HomeLayout
            searchQuery={filterState.search}
            onSearchChange={handleSearchChange}
        >
            <Head title="Kossuma Bogor — Sajian Pangan Halal &amp; Praktis">
                <meta
                    name="description"
                    content="Kossuma Bogor — Koperasi Usaha Persaudaraan Muslimah Bogor. Pilihan produk pangan halal, frozen food, dan kuliner praktis terjamin higienis."
                />
            </Head>

            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:gap-8 sm:px-6 lg:px-8">
                <HeroBanner />

                <div className="md:hidden">
                    <div className="relative flex w-full items-center">
                        <Search className="pointer-events-none absolute left-3.5 h-4 w-4 text-gray-400" />
                        <input
                            type="text"
                            value={filterState.search}
                            onChange={(e) => handleSearchChange(e.target.value)}
                            placeholder="Cari risol mayo, ayam ungkep, ikan nila..."
                            aria-label="Cari produk Kossuma Bogor"
                            className="h-11 w-full rounded-full border border-gray-200 bg-white pr-10 pl-10 text-sm text-gray-900 placeholder:text-gray-400 focus:border-transparent focus:ring-2 focus:ring-[#7D3394] focus:outline-none"
                        />
                        {filterState.search !== '' && (
                            <button
                                type="button"
                                onClick={() => handleSearchChange('')}
                                aria-label="Hapus kata kunci pencarian"
                                className="absolute right-3 inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-gray-100 text-gray-500"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                </div>

                <div className="flex flex-col gap-3">
                    <CategoryTabs
                        categories={categories}
                        activeCategory={filterState.category}
                        onSelectCategory={handleSelectCategory}
                    />

                    <div className="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-gray-100 bg-white px-3.5 py-2.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <select
                                aria-label="Urutkan produk"
                                value={filterState.sort}
                                onChange={(event) =>
                                    applyImmediateFilter((prev) => ({
                                        ...prev,
                                        sort: event.target
                                            .value as CatalogSortOption,
                                    }))
                                }
                                data-test="catalog-sort-select"
                                className="h-9 cursor-pointer rounded-lg border border-gray-200 bg-white px-2.5 text-xs font-medium text-gray-700 focus:border-[#7D3394] focus:outline-none"
                            >
                                <option value="popular">Paling Populer</option>
                                <option value="newest">Terbaru</option>
                                <option value="price_asc">
                                    Harga Terendah
                                </option>
                                <option value="price_desc">
                                    Harga Tertinggi
                                </option>
                                <option value="rating">Rating Tertinggi</option>
                            </select>

                            <select
                                aria-label="Ketersediaan produk"
                                value={filterState.availability}
                                onChange={(event) =>
                                    applyImmediateFilter((prev) => ({
                                        ...prev,
                                        availability: event.target
                                            .value as CatalogAvailabilityFilter,
                                    }))
                                }
                                data-test="catalog-availability-select"
                                className="h-9 cursor-pointer rounded-lg border border-gray-200 bg-white px-2.5 text-xs font-medium text-gray-700 focus:border-[#7D3394] focus:outline-none"
                            >
                                <option value="all">Semua Ketersediaan</option>
                                <option value="ready">Stok Tersedia</option>
                                <option value="preorder">Pre-order</option>
                            </select>

                            <button
                                type="button"
                                onClick={() =>
                                    applyImmediateFilter((prev) => ({
                                        ...prev,
                                        bestSeller: !prev.bestSeller,
                                    }))
                                }
                                data-test="catalog-best-seller-toggle"
                                className={`h-9 cursor-pointer rounded-lg border px-3 text-xs font-semibold ${
                                    filterState.bestSeller
                                        ? 'border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]'
                                        : 'border-gray-200 bg-white text-gray-700'
                                }`}
                            >
                                Pilihan Kami
                            </button>

                            <button
                                type="button"
                                onClick={() =>
                                    applyImmediateFilter((prev) => ({
                                        ...prev,
                                        onDiscount: !prev.onDiscount,
                                    }))
                                }
                                data-test="catalog-discount-toggle"
                                className={`h-9 cursor-pointer rounded-lg border px-3 text-xs font-semibold ${
                                    filterState.onDiscount
                                        ? 'border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]'
                                        : 'border-gray-200 bg-white text-gray-700'
                                }`}
                            >
                                Sedang Promo
                            </button>
                        </div>

                        <form
                            onSubmit={handlePriceRangeSubmit}
                            className="flex flex-wrap items-center gap-2"
                        >
                            <input
                                type="number"
                                min={0}
                                inputMode="numeric"
                                value={filterState.minPrice}
                                onChange={(event) =>
                                    setFilterState((prev) => ({
                                        ...prev,
                                        minPrice: event.target.value,
                                    }))
                                }
                                placeholder="Harga min"
                                aria-label="Harga minimum"
                                data-test="catalog-min-price-input"
                                className="h-9 w-24 rounded-lg border border-gray-200 px-2.5 text-xs text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:outline-none sm:w-28"
                            />
                            <span className="text-xs text-gray-400">–</span>
                            <input
                                type="number"
                                min={0}
                                inputMode="numeric"
                                value={filterState.maxPrice}
                                onChange={(event) =>
                                    setFilterState((prev) => ({
                                        ...prev,
                                        maxPrice: event.target.value,
                                    }))
                                }
                                placeholder="Harga maks"
                                aria-label="Harga maksimum"
                                data-test="catalog-max-price-input"
                                className="h-9 w-24 rounded-lg border border-gray-200 px-2.5 text-xs text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:outline-none sm:w-28"
                            />
                            <button
                                type="submit"
                                data-test="catalog-price-apply-button"
                                className="h-9 cursor-pointer rounded-lg bg-gray-100 px-3 text-xs font-semibold text-gray-700"
                            >
                                Terapkan
                            </button>

                            {hasActiveFilter && (
                                <button
                                    type="button"
                                    onClick={handleResetFilters}
                                    data-test="catalog-reset-filters-button"
                                    className="h-9 cursor-pointer rounded-lg px-2.5 text-xs font-semibold text-[#7D3394]"
                                >
                                    Reset
                                </button>
                            )}
                        </form>
                    </div>
                </div>

                <section className="flex flex-col gap-6">
                    {loadError && products.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-3 rounded-2xl border border-gray-100 bg-white p-10 text-center shadow-xs sm:p-12">
                            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-[#DC2626]">
                                <AlertCircle className="h-6 w-6" />
                            </div>
                            <h3 className="text-base font-bold text-gray-900 sm:text-lg">
                                Gagal memuat katalog produk
                            </h3>
                            <p className="max-w-sm text-sm text-gray-500">
                                {loadError}
                            </p>
                            <button
                                type="button"
                                onClick={handleRetry}
                                className="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-5 py-2.5 text-sm font-bold text-white"
                            >
                                <RefreshCw className="h-4 w-4" />
                                <span>Coba Lagi</span>
                            </button>
                        </div>
                    ) : isFiltering ? (
                        <div
                            aria-busy="true"
                            aria-label="Memuat daftar produk"
                            className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6"
                        >
                            {Array.from({ length: FILTER_SKELETON_COUNT }).map(
                                (_, index) => (
                                    <ProductCardSkeleton key={index} />
                                ),
                            )}
                        </div>
                    ) : !hasAnyProducts ? (
                        <div className="flex flex-col items-center justify-center gap-3 rounded-2xl border border-gray-100 bg-white p-10 text-center shadow-xs sm:p-12">
                            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F0E6F5] text-[#7D3394]">
                                <PackageOpen className="h-6 w-6" />
                            </div>
                            <h3 className="text-base font-bold text-gray-900 sm:text-lg">
                                Belum ada produk tersedia
                            </h3>
                            <p className="max-w-sm text-sm text-gray-500">
                                Katalog produk Kossuma Bogor sedang disiapkan.
                                Silakan kunjungi kembali sebentar lagi.
                            </p>
                        </div>
                    ) : products.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-3 rounded-2xl border border-gray-100 bg-white p-10 text-center shadow-xs sm:p-12">
                            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-gray-400">
                                <Search className="h-6 w-6" />
                            </div>
                            <h3 className="text-base font-bold text-gray-900 sm:text-lg">
                                Tidak ada produk yang cocok
                            </h3>
                            <p className="max-w-sm text-sm text-gray-500">
                                Coba ubah kata kunci pencarian atau sesuaikan
                                filter untuk melihat pilihan produk kami.
                            </p>
                            {hasActiveFilter && (
                                <button
                                    type="button"
                                    onClick={handleResetFilters}
                                    className="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[#E2C9EB] bg-[#F0E6F5] px-5 py-2.5 text-sm font-bold text-[#7D3394]"
                                >
                                    <RotateCcw className="h-4 w-4" />
                                    <span>Reset Pencarian &amp; Filter</span>
                                </button>
                            )}
                        </div>
                    ) : (
                        <>
                            {loadError && (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-xs text-[#DC2626] sm:text-sm">
                                    <div className="flex items-center gap-2">
                                        <AlertCircle className="h-4 w-4 shrink-0" />
                                        <span>{loadError}</span>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={handleRetry}
                                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-[#DC2626] shadow-2xs"
                                    >
                                        <RefreshCw className="h-3.5 w-3.5" />
                                        <span>Coba Lagi</span>
                                    </button>
                                </div>
                            )}

                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                                {products.map((product, index) => (
                                    <ProductCard
                                        key={product.id}
                                        product={product}
                                        priority={index < 6}
                                    />
                                ))}

                                {isLoadingMore &&
                                    Array.from({
                                        length: LOAD_MORE_SKELETON_COUNT,
                                    }).map((_, index) => (
                                        <ProductCardSkeleton
                                            key={`load-more-skeleton-${index}`}
                                        />
                                    ))}
                            </div>

                            {catalog.has_more && (
                                <div className="flex justify-center pt-4">
                                    <button
                                        type="button"
                                        disabled={isLoadingMore}
                                        onClick={handleLoadMore}
                                        className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 bg-white px-6 py-2.5 text-sm font-bold text-gray-800 shadow-2xs disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        {isLoadingMore && (
                                            <Loader2 className="h-4 w-4 animate-spin text-[#7D3394]" />
                                        )}
                                        <span>
                                            {isLoadingMore
                                                ? 'Memuat Produk...'
                                                : 'Muat Lebih Banyak'}
                                        </span>
                                    </button>
                                </div>
                            )}
                        </>
                    )}
                </section>

                <HomeFaqSection />
            </div>
        </HomeLayout>
    );
}
