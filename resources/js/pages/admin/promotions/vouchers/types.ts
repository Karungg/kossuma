export interface VoucherListItem {
    id: number;
    code: string;
    name: string;
    description: string;
    targetType: 'product_price' | 'shipping_cost';
    targetTypeLabel: string;
    discountType: 'percentage' | 'fixed_amount';
    discountTypeLabel: string;
    discountValue: number;
    minPurchaseAmount: number;
    maxDiscountAmount: number | null;
    applicableDays: string[];
    usageLimit: number | null;
    usedCount: number;
    perUserLimit: number;
    startsAt: string;
    expiresAt: string;
    isActive: boolean;
    isExpired: boolean;
}

export interface VoucherStats {
    total: number;
    active: number;
    expired: number;
    total_usages: number;
}

export interface VoucherDetail {
    id: number;
    code: string;
    name: string;
    description: string;
    targetType: 'product_price' | 'shipping_cost';
    discountType: 'percentage' | 'fixed_amount';
    discountValue: number;
    minPurchaseAmount: number;
    maxDiscountAmount: number | null;
    applicableDays: string[];
    usageLimit: number | null;
    usedCount: number;
    perUserLimit: number;
    startsAt: string;
    expiresAt: string;
    isActive: boolean;
}

export interface PaginatedVouchers {
    data: VoucherListItem[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
}
