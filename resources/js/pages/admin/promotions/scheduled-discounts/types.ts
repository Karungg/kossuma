export interface ScheduledDiscountListItem {
    id: number;
    name: string;
    slug: string;
    discountType: 'percentage' | 'fixed_amount';
    discountTypeLabel: string;
    discountValue: number;
    maxDiscountAmount: number | null;
    applicableDays: string[];
    specificDates: string[];
    startTime: string;
    endTime: string;
    startsAt: string;
    endsAt: string;
    isActive: boolean;
    isRunningNow: boolean;
    productsCount: number;
}

export interface ScheduledDiscountStats {
    total: number;
    active: number;
    running_now: number;
    products_covered: number;
}

export interface ScheduledDiscountProductOption {
    id: number;
    name: string;
    sku: string | null;
    price: number;
    stock: number;
}

export interface ScheduledDiscountDayOption {
    value: string;
    label: string;
}

export interface ScheduledDiscountFormOptions {
    products: ScheduledDiscountProductOption[];
    days: ScheduledDiscountDayOption[];
}

export interface ScheduledDiscountSelectedProduct {
    product_id: number;
    quota_limit: number | null;
    sold_count?: number;
}

export interface ScheduledDiscountDetail {
    id: number;
    name: string;
    slug: string;
    discountType: 'percentage' | 'fixed_amount';
    discountValue: number;
    maxDiscountAmount: number | null;
    applicableDays: string[];
    specificDates: string[];
    startTime: string;
    endTime: string;
    startsAt: string;
    endsAt: string;
    isActive: boolean;
    products: ScheduledDiscountSelectedProduct[];
}

export interface PaginatedScheduledDiscounts {
    data: ScheduledDiscountListItem[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
}
