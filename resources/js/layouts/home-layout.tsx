import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ChevronDown,
    LayoutDashboard,
    LogOut,
    Menu,
    MessageCircle,
    Search,
    Settings,
    ShoppingBag,
    ShoppingCart,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FloatingChatWidget } from '@/components/chat/floating-chat-widget';
import { CustomerProfileDropdown } from '@/components/navigation/customer-profile-dropdown';
import { NotificationBellSheet } from '@/components/notifications/notification-bell-sheet';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { CartFooter } from '@/pages/customer/cart/components/cart-footer';
import { cart, home, login, logout, register } from '@/routes';
import { dashboard } from '@/routes/admin';
import { index as customerChatIndex } from '@/routes/customer/chat';
import { index as customerOrdersIndex } from '@/routes/customer/orders';
import { index as customerSettingsIndex } from '@/routes/customer/settings';
import { INSTITUTIONAL_NAV_ITEMS } from './navigation';

interface HomeLayoutProps {
    children: React.ReactNode;
    cartCount?: number;
    searchQuery?: string;
    onSearchChange?: (query: string) => void;
}

export function HomeLayout({
    children,
    cartCount,
    searchQuery = '',
    onSearchChange,
}: HomeLayoutProps) {
    useFlashToast();

    const [localSearch, setLocalSearch] = useState(searchQuery);
    const [isMobileMenuOpen, setIsMobileMenuOpen] = useState(false);
    const [activeDropdown, setActiveDropdown] = useState<string | null>(null);
    const [expandedMobileAccordions, setExpandedMobileAccordions] = useState<
        Record<string, boolean>
    >({});

    const navRef = useRef<HTMLElement>(null);
    const closeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const {
        auth,
        cart: sharedCart,
        orderSummary,
        chat: sharedChat,
    } = usePage().props as unknown as {
        auth?: {
            user?: {
                name: string;
                email?: string;
                avatar_url?: string | null;
            } | null;
            roles?: string[];
        };
        cart?: {
            count?: number;
        };
        orderSummary?: {
            active_count?: number;
        };
        chat?: {
            unread_count?: number;
        };
    };

    const resolvedCartCount = cartCount ?? sharedCart?.count ?? 0;
    const activeOrderCount = orderSummary?.active_count ?? 0;
    const chatUnreadCount = sharedChat?.unread_count ?? 0;
    const isAdmin = auth?.roles?.includes('Admin') ?? false;

    const handleSearch = (val: string) => {
        setLocalSearch(val);
        if (onSearchChange) {
            onSearchChange(val);
        }
    };

    const handleSearchKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Enter' && !onSearchChange) {
            const trimmed = localSearch.trim();
            router.get(
                home.url({
                    query: trimmed !== '' ? { search: trimmed } : undefined,
                }),
            );
        }
    };

    useEffect(() => {
        const handleClickOutside = (e: MouseEvent) => {
            if (navRef.current && !navRef.current.contains(e.target as Node)) {
                setActiveDropdown(null);
            }
        };

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setActiveDropdown(null);
                setIsMobileMenuOpen(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
            if (closeTimerRef.current) {
                clearTimeout(closeTimerRef.current);
            }
        };
    }, []);

    const cancelCloseDropdown = () => {
        if (closeTimerRef.current) {
            clearTimeout(closeTimerRef.current);
            closeTimerRef.current = null;
        }
    };

    const scheduleCloseDropdown = () => {
        cancelCloseDropdown();
        closeTimerRef.current = setTimeout(() => {
            setActiveDropdown(null);
        }, 150);
    };

    const openDropdownOnHover = (id: string) => {
        cancelCloseDropdown();
        setActiveDropdown(id);
    };

    const toggleDropdown = (id: string) => {
        cancelCloseDropdown();
        setActiveDropdown((prev) => (prev === id ? null : id));
    };

    const toggleMobileAccordion = (id: string) => {
        setExpandedMobileAccordions((prev) => ({
            ...prev,
            [id]: !prev[id],
        }));
    };

    return (
        <div className="flex min-h-screen flex-col justify-between bg-[#F8F9FB] font-sans text-[#1F2937] antialiased">
            <header
                ref={navRef}
                onMouseEnter={cancelCloseDropdown}
                onMouseLeave={scheduleCloseDropdown}
                className="fixed top-0 right-0 left-0 z-50 border-b border-gray-100 bg-white shadow-[0_1px_8px_rgba(0,0,0,0.04)]"
            >
                <div className="relative hidden border-b border-gray-100/90 bg-[#F8F9FB] sm:block">
                    <div className="mx-auto flex h-9 max-w-7xl items-center justify-end px-4 text-xs sm:px-6 lg:px-8">
                        <nav
                            aria-label="Navigasi Utama"
                            className="flex items-center gap-3.5 text-xs font-medium text-gray-600"
                        >
                            {INSTITUTIONAL_NAV_ITEMS.map((item, index) => {
                                const isOpen = activeDropdown === item.id;
                                const hasSubItems = Boolean(
                                    item.subItems && item.subItems.length > 0,
                                );

                                return (
                                    <div
                                        key={item.id}
                                        onMouseEnter={() => {
                                            if (hasSubItems) {
                                                openDropdownOnHover(item.id);
                                            }
                                        }}
                                        className="flex items-center gap-3.5"
                                    >
                                        {hasSubItems ? (
                                            <button
                                                type="button"
                                                aria-expanded={isOpen}
                                                onClick={() =>
                                                    toggleDropdown(item.id)
                                                }
                                                className={`flex cursor-pointer items-center gap-1 py-1.5 focus:outline-none ${
                                                    isOpen
                                                        ? 'font-bold text-[#7D3394]'
                                                        : 'text-gray-600'
                                                }`}
                                            >
                                                <span>{item.label}</span>
                                                <ChevronDown
                                                    className={`h-3 w-3 text-gray-400 transition-transform ${
                                                        isOpen
                                                            ? 'rotate-180 text-[#7D3394]'
                                                            : ''
                                                    }`}
                                                />
                                            </button>
                                        ) : (
                                            <Link
                                                href={item.href}
                                                className="cursor-pointer py-1.5"
                                            >
                                                {item.label}
                                            </Link>
                                        )}

                                        {index <
                                            INSTITUTIONAL_NAV_ITEMS.length -
                                                1 && (
                                            <span className="text-gray-300">
                                                /
                                            </span>
                                        )}
                                    </div>
                                );
                            })}
                        </nav>
                    </div>
                </div>

                <div className="bg-white/95 backdrop-blur-md">
                    <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:h-20 sm:px-6 lg:h-[88px] lg:px-8">
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() =>
                                    setIsMobileMenuOpen(!isMobileMenuOpen)
                                }
                                aria-label="Buka Menu Navigasi"
                                className="cursor-pointer rounded-lg p-2 text-gray-700 focus:outline-none sm:hidden"
                            >
                                {isMobileMenuOpen ? (
                                    <X className="h-6 w-6" />
                                ) : (
                                    <Menu className="h-6 w-6" />
                                )}
                            </button>

                            <Link
                                href={home()}
                                className="flex shrink-0 cursor-pointer items-center gap-3 rounded-lg p-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#7D3394]"
                            >
                                <img
                                    alt="Kossuma Logo"
                                    width={394}
                                    height={349}
                                    className="h-10 w-auto shrink-0 cursor-pointer object-contain sm:h-12 lg:h-[68px]"
                                    src="/assets/images/logo/logo.png"
                                />
                            </Link>
                        </div>

                        <div className="mx-2 hidden max-w-xl flex-1 md:block">
                            <div className="relative flex w-full items-center">
                                <Search className="pointer-events-none absolute left-3.5 h-5 w-5 text-gray-400" />
                                <input
                                    type="text"
                                    value={
                                        onSearchChange
                                            ? searchQuery
                                            : localSearch
                                    }
                                    onChange={(e) =>
                                        handleSearch(e.target.value)
                                    }
                                    onKeyDown={handleSearchKeyDown}
                                    placeholder="Cari risol mayo, ayam ungkep, ikan nila..."
                                    className="h-11 w-full rounded-full border border-gray-200 bg-gray-50 pr-10 pl-11 text-sm text-gray-900 transition-all placeholder:text-gray-400 focus:border-transparent focus:bg-white focus:ring-2 focus:ring-[#7D3394] focus:outline-none"
                                />
                                {(onSearchChange
                                    ? searchQuery
                                    : localSearch) !== '' && (
                                    <button
                                        type="button"
                                        onClick={() => handleSearch('')}
                                        aria-label="Hapus kata kunci pencarian"
                                        className="absolute right-3 inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-gray-200/80 text-gray-500"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-2.5 sm:gap-3">
                            <Link
                                href={cart()}
                                aria-label="Keranjang Belanja"
                                className="relative flex cursor-pointer items-center justify-center rounded-full p-2.5 text-gray-700 focus:ring-2 focus:ring-[#7D3394] focus:outline-none"
                            >
                                <ShoppingCart className="h-6 w-6" />
                                {resolvedCartCount > 0 && (
                                    <span className="absolute -top-0.5 -right-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#DC2626] px-1 text-xs leading-none font-bold text-white shadow-sm">
                                        {resolvedCartCount}
                                    </span>
                                )}
                            </Link>

                            {auth?.user && !isAdmin && (
                                <Link
                                    href={customerChatIndex()}
                                    aria-label="Chat Admin Kossuma Bogor"
                                    className="relative flex cursor-pointer items-center justify-center rounded-full p-2.5 text-gray-700 focus:ring-2 focus:ring-[#7D3394] focus:outline-none"
                                >
                                    <MessageCircle className="h-6 w-6" />
                                    {chatUnreadCount > 0 && (
                                        <span className="absolute -top-0.5 -right-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-[#DC2626] px-1 text-xs leading-none font-bold text-white shadow-sm">
                                            {chatUnreadCount > 99
                                                ? '99+'
                                                : chatUnreadCount}
                                        </span>
                                    )}
                                </Link>
                            )}

                            {auth?.user && <NotificationBellSheet />}

                            <div className="hidden h-6 w-px bg-gray-200 sm:block" />

                            {auth?.user ? (
                                <CustomerProfileDropdown
                                    user={auth.user}
                                    isAdmin={isAdmin}
                                    activeOrderCount={activeOrderCount}
                                />
                            ) : (
                                <div className="flex items-center gap-2">
                                    <Link
                                        href={login()}
                                        className="cursor-pointer rounded-lg px-3 py-1.5 text-sm font-medium text-gray-700"
                                    >
                                        Masuk
                                    </Link>
                                    <Link
                                        href={register()}
                                        className="cursor-pointer rounded-lg bg-[#7D3394] px-3.5 py-1.5 text-sm font-bold text-white shadow-sm"
                                    >
                                        Daftar
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {activeDropdown && (
                    <div
                        data-test="navbar-mega-sheet"
                        className="hidden animate-in border-t border-gray-100 bg-white shadow-lg duration-150 fade-in slide-in-from-top-2 sm:block"
                    >
                        <div className="mx-auto grid max-w-7xl grid-cols-2 gap-6 px-4 py-6 sm:px-6 lg:grid-cols-4 lg:px-8">
                            {INSTITUTIONAL_NAV_ITEMS.map((section) => {
                                const isFocused =
                                    activeDropdown === section.id;

                                return (
                                    <div
                                        key={section.id}
                                        className="flex flex-col gap-3"
                                    >
                                        <Link
                                            href={section.href}
                                            onClick={() =>
                                                setActiveDropdown(null)
                                            }
                                            className={`inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-bold ${
                                                isFocused
                                                    ? 'bg-[#F0E6F5] text-[#7D3394]'
                                                    : 'text-gray-900'
                                            }`}
                                        >
                                            <span>{section.label}</span>
                                            <ArrowRight className="h-3 w-3" />
                                        </Link>

                                        <div className="flex flex-col gap-1">
                                            {section.subItems?.map((sub) => (
                                                <Link
                                                    key={sub.id}
                                                    href={sub.href}
                                                    onClick={() =>
                                                        setActiveDropdown(null)
                                                    }
                                                    className="flex cursor-pointer items-start gap-2.5 rounded-xl p-2"
                                                >
                                                    <div className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#F0E6F5] text-[#7D3394]">
                                                        <sub.icon className="h-3.5 w-3.5" />
                                                    </div>
                                                    <div className="flex min-w-0 flex-col gap-0.5">
                                                        <div className="flex items-center gap-1.5">
                                                            <span className="text-xs font-medium text-gray-900">
                                                                {sub.label}
                                                            </span>
                                                            {sub.badge && (
                                                                <span className="rounded bg-[#F0E6F5] px-1.5 py-0.5 text-[10px] font-bold text-[#7D3394]">
                                                                    {sub.badge}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <span className="line-clamp-1 text-[11px] font-normal text-gray-500">
                                                            {sub.description}
                                                        </span>
                                                    </div>
                                                </Link>
                                            ))}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                {isMobileMenuOpen && (
                    <div className="flex max-h-[80vh] flex-col gap-3 overflow-y-auto border-t border-gray-100 bg-white px-4 py-4 shadow-lg sm:hidden">
                        <nav className="flex flex-col gap-2 text-sm font-medium text-gray-700">
                            <Link
                                href={home()}
                                onClick={() => setIsMobileMenuOpen(false)}
                                className="cursor-pointer rounded-lg bg-[#F0E6F5] px-3 py-2.5 font-bold text-[#7D3394]"
                            >
                                Katalog Produk
                            </Link>

                            {auth?.user && (
                                <div className="flex flex-col gap-1 border-b border-gray-100 pb-2">
                                    {isAdmin && (
                                        <Link
                                            href={dashboard()}
                                            onClick={() =>
                                                setIsMobileMenuOpen(false)
                                            }
                                            className="flex cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold text-[#7D3394]"
                                        >
                                            <LayoutDashboard className="h-4 w-4" />
                                            <span>Dashboard Admin</span>
                                        </Link>
                                    )}
                                    <Link
                                        href={customerOrdersIndex()}
                                        onClick={() =>
                                            setIsMobileMenuOpen(false)
                                        }
                                        className="flex cursor-pointer items-center justify-between rounded-lg px-3 py-2 text-sm text-gray-700"
                                    >
                                        <span className="flex items-center gap-2.5">
                                            <ShoppingBag className="h-4 w-4 text-gray-500" />
                                            <span>Pembelian</span>
                                        </span>
                                        {activeOrderCount > 0 && (
                                            <span className="rounded-full bg-[#F0E6F5] px-2 py-0.5 text-xs font-bold text-[#7D3394]">
                                                {activeOrderCount}
                                            </span>
                                        )}
                                    </Link>
                                    {!isAdmin && (
                                        <Link
                                            href={customerChatIndex()}
                                            onClick={() =>
                                                setIsMobileMenuOpen(false)
                                            }
                                            className="flex cursor-pointer items-center justify-between rounded-lg px-3 py-2 text-sm text-gray-700"
                                        >
                                            <span className="flex items-center gap-2.5">
                                                <MessageCircle className="h-4 w-4 text-gray-500" />
                                                <span>Chat Admin</span>
                                            </span>
                                            {chatUnreadCount > 0 && (
                                                <span className="rounded-full bg-[#DC2626] px-2 py-0.5 text-xs font-bold text-white">
                                                    {chatUnreadCount}
                                                </span>
                                            )}
                                        </Link>
                                    )}
                                    <Link
                                        href={customerSettingsIndex()}
                                        onClick={() =>
                                            setIsMobileMenuOpen(false)
                                        }
                                        className="flex cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700"
                                    >
                                        <Settings className="h-4 w-4 text-gray-500" />
                                        <span>Pengaturan Akun</span>
                                    </Link>
                                    <Link
                                        href={logout()}
                                        method="post"
                                        as="button"
                                        onClick={() =>
                                            setIsMobileMenuOpen(false)
                                        }
                                        className="flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm font-medium text-[#DC2626]"
                                    >
                                        <LogOut className="h-4 w-4" />
                                        <span>Keluar</span>
                                    </Link>
                                </div>
                            )}

                            {INSTITUTIONAL_NAV_ITEMS.map((item) => {
                                const isExpanded = Boolean(
                                    expandedMobileAccordions[item.id],
                                );
                                const hasSubItems = Boolean(
                                    item.subItems && item.subItems.length > 0,
                                );

                                if (!hasSubItems) {
                                    return (
                                        <Link
                                            key={item.id}
                                            href={item.href}
                                            onClick={() =>
                                                setIsMobileMenuOpen(false)
                                            }
                                            className="cursor-pointer rounded-lg px-3 py-2.5"
                                        >
                                            {item.label}
                                        </Link>
                                    );
                                }

                                return (
                                    <div
                                        key={item.id}
                                        className="flex flex-col"
                                    >
                                        <button
                                            type="button"
                                            onClick={() =>
                                                toggleMobileAccordion(item.id)
                                            }
                                            className="flex w-full cursor-pointer items-center justify-between rounded-lg px-3 py-2.5 focus:outline-none"
                                        >
                                            <span className="font-semibold text-gray-900">
                                                {item.label}
                                            </span>
                                            <ChevronDown
                                                className={`h-4 w-4 text-gray-400 transition-transform ${
                                                    isExpanded
                                                        ? 'rotate-180 text-[#7D3394]'
                                                        : ''
                                                }`}
                                            />
                                        </button>

                                        {isExpanded && item.subItems && (
                                            <div className="my-1 ml-3 flex flex-col gap-1 border-l-2 border-[#E2C9EB] py-1 pr-1 pl-3">
                                                {item.subItems.map((sub) => (
                                                    <Link
                                                        key={sub.id}
                                                        href={sub.href}
                                                        onClick={() =>
                                                            setIsMobileMenuOpen(
                                                                false,
                                                            )
                                                        }
                                                        className="flex cursor-pointer items-start gap-2.5 rounded-lg px-2.5 py-2 text-xs"
                                                    >
                                                        <sub.icon className="mt-0.5 h-4 w-4 shrink-0 text-[#7D3394]" />
                                                        <div className="flex flex-col">
                                                            <div className="flex items-center gap-1.5">
                                                                <span className="font-bold text-gray-900">
                                                                    {sub.label}
                                                                </span>
                                                                {sub.badge && (
                                                                    <span className="py-0.2 rounded bg-[#F0E6F5] px-1.5 text-[9px] font-bold text-[#7D3394]">
                                                                        {
                                                                            sub.badge
                                                                        }
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <span className="text-[10px] text-gray-500">
                                                                {
                                                                    sub.description
                                                                }
                                                            </span>
                                                        </div>
                                                    </Link>
                                                ))}

                                                <Link
                                                    href={item.href}
                                                    onClick={() =>
                                                        setIsMobileMenuOpen(
                                                            false,
                                                        )
                                                    }
                                                    className="flex cursor-pointer items-center gap-1 px-2.5 py-1.5 pt-2 text-xs font-bold text-[#7D3394]"
                                                >
                                                    <span>
                                                        Lihat {item.label}
                                                    </span>
                                                    <ArrowRight className="h-3 w-3" />
                                                </Link>
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </nav>
                    </div>
                )}
            </header>

            {activeDropdown && (
                <div
                    aria-hidden="true"
                    onClick={() => setActiveDropdown(null)}
                    className="fixed inset-0 z-40 hidden bg-black/15 sm:block"
                />
            )}

            <main className="w-full flex-1 pt-16 sm:pt-[116px] lg:pt-[124px]">
                {children}
            </main>

            <CartFooter />

            <FloatingChatWidget />
        </div>
    );
}

export default HomeLayout;
