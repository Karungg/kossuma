import {
    BookOpen,
    Clock,
    Compass,
    HeartHandshake,
    MessageCircle,
    Newspaper,
    RotateCcw,
    ShieldCheck,
    Sparkles,
    Store,
    Tag,
    Truck,
    Users,
    UtensilsCrossed,
    ChefHat,
} from 'lucide-react';
import type React from 'react';
import { about, blog, home } from '@/routes';
import { index as customerChatIndex } from '@/routes/customer/chat';

export interface NavigationSubItem {
    id: string;
    label: string;
    description: string;
    href: string;
    icon: React.ComponentType<{ className?: string }>;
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
                icon: Store,
            },
            {
                id: 'shop-best-seller',
                label: 'Pilihan Kami',
                description: 'Menu favorit dan paling sering dipesan',
                href: home.url({ query: { best_seller: 1 } }),
                icon: Sparkles,
            },
            {
                id: 'shop-discount',
                label: 'Sedang Promo',
                description: 'Penawaran hemat dan diskon terjadwal',
                href: home.url({ query: { on_discount: 1 } }),
                icon: Tag,
            },
            {
                id: 'shop-preorder',
                label: 'Pre-order',
                description: 'Pesan khusus dibuat segar sesuai antrean',
                href: home.url({ query: { availability: 'preorder' } }),
                icon: Clock,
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
                icon: Compass,
            },
            {
                id: 'about-structure',
                label: 'Pengurus',
                description: 'Susunan pengurus dan pengawas koperasi',
                href: `${about.url()}#pengurus`,
                icon: Users,
            },
            {
                id: 'about-halal',
                label: 'Jaminan Halal & Higienis',
                description: 'Standar kebersihan dapur dan bahan pilihan',
                href: about.url(),
                icon: ShieldCheck,
            },
            {
                id: 'about-partners',
                label: 'Mitra UMKM Bogor',
                description: 'Kolaborasi produk rumahan anggota koperasi',
                href: about.url(),
                icon: HeartHandshake,
            },
        ],
    },
    {
        id: 'blog',
        label: 'Kabar & Tips',
        href: blog.url(),
        subItems: [
            {
                id: 'blog-stories',
                label: 'Kabar Koperasi',
                description: 'Berita terbaru dari Kossuma Bogor',
                href: blog.url(),
                icon: Newspaper,
            },
            {
                id: 'blog-tips',
                label: 'Tips Dapur',
                description: 'Cara simpan dan sajikan makanan beku',
                href: blog.url(),
                icon: UtensilsCrossed,
            },
            {
                id: 'blog-events',
                label: 'Kegiatan',
                description: 'Info acara bazar dan pelatihan bersama',
                href: blog.url(),
                icon: Users,
            },
            {
                id: 'blog-recipes',
                label: 'Resep Praktis',
                description: 'Inspirasi olahan cepat untuk keluarga',
                href: blog.url(),
                icon: ChefHat,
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
                icon: BookOpen,
            },
            {
                id: 'guide-delivery',
                label: 'Kirim Hari yang Sama',
                description: 'Info pengantaran cepat area Kota Bogor',
                href: about.url(),
                icon: Truck,
            },
            {
                id: 'guide-return',
                label: 'Kebijakan Retur',
                description: 'Ketentuan pengembalian dan penggantian barang',
                href: about.url(),
                icon: RotateCcw,
            },
            {
                id: 'guide-chat',
                label: 'Hubungi Admin',
                description: 'Tanya stok atau pesanan lewat chat langsung',
                href: customerChatIndex.url(),
                icon: MessageCircle,
                badge: 'Aktif',
            },
        ],
    },
];
