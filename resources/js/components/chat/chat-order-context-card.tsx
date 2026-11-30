import { Link } from '@inertiajs/react';
import { ExternalLink, Package, X } from 'lucide-react';
import { show as showAdminOrder } from '@/routes/admin/orders';
import type { ChatOrderContext } from './types';

interface ChatOrderContextCardProps {
    order: ChatOrderContext;
    variant?: 'bubble-light' | 'bubble-dark' | 'composer';
    showAdminLink?: boolean;
    onRemove?: () => void;
}

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

export function ChatOrderContextCard({
    order,
    variant = 'composer',
    showAdminLink = false,
    onRemove,
}: ChatOrderContextCardProps) {
    const isDark = variant === 'bubble-dark';
    const remainingItems = Math.max(0, order.itemCount - 1);

    return (
        <div
            className={`flex items-center gap-3 rounded-xl p-2.5 text-left ${
                isDark
                    ? 'bg-white/15 text-white'
                    : variant === 'bubble-light'
                      ? 'bg-[#F8F9FB] text-gray-900'
                      : 'border border-[#E2C9EB] bg-[#F9F5FB] text-gray-900'
            }`}
        >
            <div className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-gray-100">
                {order.firstProductImageUrl ? (
                    <img
                        src={order.firstProductImageUrl}
                        alt={order.firstProductName}
                        loading="lazy"
                        className="h-full w-full object-cover"
                    />
                ) : (
                    <Package className="h-5 w-5 text-[#7D3394]" />
                )}
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span
                        className={`text-[11px] font-semibold tabular-nums ${
                            isDark ? 'text-white/90' : 'text-[#7D3394]'
                        }`}
                    >
                        {order.orderNumber}
                    </span>
                    <span
                        className={`rounded px-1.5 py-0.5 text-[10px] font-medium ${
                            isDark
                                ? 'bg-white/20 text-white'
                                : 'bg-[#F0E6F5] text-[#7D3394]'
                        }`}
                    >
                        {order.statusLabel}
                    </span>
                </div>

                <p
                    className={`truncate text-xs font-normal ${
                        isDark ? 'text-white' : 'text-gray-900'
                    }`}
                >
                    {order.firstProductName}
                    {remainingItems > 0 ? ` (+${remainingItems} lainnya)` : ''}
                </p>

                <div className="mt-0.5 flex flex-wrap items-center justify-between gap-2">
                    <span
                        className={`text-xs font-extrabold tabular-nums ${
                            isDark ? 'text-white' : 'text-[#DC2626]'
                        }`}
                    >
                        {formatRupiah(order.totalAmount)}
                    </span>

                    {showAdminLink && (
                        <Link
                            href={showAdminOrder(order.id)}
                            className={`inline-flex cursor-pointer items-center gap-1 text-[11px] font-semibold ${
                                isDark ? 'text-white' : 'text-[#7D3394]'
                            }`}
                        >
                            <span>Lihat Pesanan</span>
                            <ExternalLink className="h-3 w-3" />
                        </Link>
                    )}
                </div>
            </div>

            {onRemove && (
                <button
                    type="button"
                    onClick={onRemove}
                    aria-label="Hapus konteks pesanan"
                    className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg text-gray-500"
                >
                    <X className="h-4 w-4" />
                </button>
            )}
        </div>
    );
}
