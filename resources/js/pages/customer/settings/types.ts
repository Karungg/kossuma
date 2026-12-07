export type CustomerSettingsTab = 'profile' | 'addresses' | 'security';

export interface CustomerProfileData {
    name: string;
    email: string;
    phone: string;
    avatarUrl: string | null;
    emailVerifiedAt: string | null;
}

export interface CustomerAddress {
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
