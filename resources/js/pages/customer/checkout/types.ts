export interface CheckoutAddress {
    id: string;
    label: string;
    recipientName: string;
    phone: string;
    provinceName: string;
    cityName: string;
    districtName: string;
    postalCode: string;
    fullAddress: string;
    courierNotes: string;
    latitude: number;
    longitude: number;
    isDefault: boolean;
}

export interface CheckoutItem {
    id: string;
    productId: number;
    slug: string;
    name: string;
    variant: string;
    price: number;
    originalPrice?: number | null;
    quantity: number;
    stock: number;
    exceedsStock: boolean;
    priceChanged: boolean;
    imageUrl: string;
}

export interface CheckoutCalculation {
    selectedCount: number;
    selectedUnits: number;
    originalItemsTotal: number;
    discountTotal: number;
    subtotal: number;
    hasBlockingSelectionIssue: boolean;
    priceChangedCount: number;
}

export interface ShippingOption {
    id: string;
    provider: string;
    courierCode: string;
    serviceCode: string;
    name: string;
    courier: string;
    estimate: string;
    price: number;
    description: string;
    distanceKm?: number | null;
    isSimulated?: boolean;
}

export interface VoucherOption {
    id: string;
    code: string;
    title: string;
    description: string;
    targetType: 'product_price' | 'shipping_cost';
    discountType: 'percentage' | 'fixed_amount';
    discountValue: number;
    maxDiscountAmount: number | null;
    minPurchase: number;
    remainingQuota?: number | null;
    expiresAt?: string | null;
    discountAmount?: number;
}

export type PaymentMethodType = 'online' | 'cod';

export type PaymentDisplayMode = 'popup' | 'redirect' | 'simulated';

export interface PaymentChannelOption {
    code: string;
    label: string;
    shortLabel: string;
    group: 'qris' | 'virtual_account' | string;
    groupLabel: string;
    description: string;
}

export interface PaymentGatewayConfig {
    driver: string;
    label: string;
    displayMode: PaymentDisplayMode;
    configured: boolean;
    isProduction: boolean;
    isSimulated: boolean;
    clientKey: string | null;
    scriptUrl: string | null;
}
