export interface CatalogProduct {
    id: string;
    slug: string;
    title: string;
    description?: string;
    category: string;
    categoryName?: string;
    price: number;
    originalPrice?: number | null;
    promoLabel?: string | null;
    isBestSeller?: boolean;
    rating: number;
    soldCount: string;
    imageUrl: string;
    imageFullUrl?: string;
    imageAlt: string;
    isPreorder?: boolean;
    preorderDays?: number | null;
    stock?: number;
}

export interface CategoryTab {
    id: string;
    label: string;
    icon?: string;
}

export interface CatalogPageData {
    data: CatalogProduct[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    has_more: boolean;
}

export type CatalogAvailabilityFilter = 'all' | 'ready' | 'preorder';

export type CatalogSortOption =
    | 'popular'
    | 'newest'
    | 'price_asc'
    | 'price_desc'
    | 'rating';

export interface HomeFilters {
    category: string;
    search: string;
    availability?: CatalogAvailabilityFilter;
    min_price?: string;
    max_price?: string;
    best_seller?: boolean;
    on_discount?: boolean;
    sort?: CatalogSortOption;
}
