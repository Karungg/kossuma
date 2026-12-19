import { about, blog, home } from '@/routes';
import { index as customerChatIndex } from '@/routes/customer/chat';

export interface NavigationSubItem {
    id: string;
    label: string;
    description: string;
    href: string;
    badge?: string;
}

export interface NavigationItem {
    id: string;
    label: string;
    href: string;
    subItems?: NavigationSubItem[];
}

export const INSTITUTIONAL_NAV_ITEMS: NavigationItem[] = [
    {
        id: 'shop',
        label: 'Belanja',
        href: home.url(),
        subItems: [
            {
                id: 'shop-all',
                label: 'Semua Produk',
                description: 'Lihat seluruh pilihan kuliner halal Kossuma',
                href: home.url(),
            },
            {
                id: 'shop-best-seller',
                label: 'Pilihan Kami',
                description: 'Menu favorit dan paling sering dipesan',
                href: home.url({ query: { best_seller: 1 } }),
            },
            {
                id: 'shop-discount',
                label: 'Sedang Promo',
                description: 'Penawaran hemat dan diskon terjadwal',
                href: home.url({ query: { on_discount: 1 } }),
            },
        ],
    },
    {
        id: 'about',
        label: 'Tentang Kami',
        href: about.url(),
        subItems: [
            {
                id: 'about-profile',
                label: 'Profil Koperasi',
                description: 'Sejarah, nilai, dan visi Kossuma Bogor',
                href: about.url(),
            },
            {
                id: 'about-structure',
                label: 'Pengurus',
                description: 'Susunan pengurus dan pengawas koperasi',
                href: `${about.url()}#pengurus`,
            },
            {
                id: 'about-blog',
                label: 'Kabar & Tips',
                description: 'Berita koperasi serta tips dapur praktis',
                href: blog.url(),
            },
        ],
    },
    {
        id: 'guide',
        label: 'Panduan',
        href: about.url(),
        subItems: [
            {
                id: 'guide-how-to-order',
                label: 'Cara Belanja',
                description: 'Langkah mudah pesan hingga pembayaran',
                href: about.url(),
            },
            {
                id: 'guide-delivery',
                label: 'Kirim Hari yang Sama',
                description: 'Info pengantaran cepat area Kota Bogor',
                href: about.url(),
            },
            {
                id: 'guide-chat',
                label: 'Hubungi Admin',
                description: 'Tanya stok atau pesanan lewat chat langsung',
                href: customerChatIndex.url(),
                badge: 'Aktif',
            },
        ],
    },
];
