import { Link } from '@inertiajs/react';
import { ExternalLink, X } from 'lucide-react';
import { edit as editAdminProduct } from '@/routes/admin/products';
import { show as showProduct } from '@/routes/products';
import type { ChatProductContext } from './types';

interface ChatProductContextCardProps {
    product: ChatProductContext;
    variant?: 'bubble-light' | 'bubble-dark' | 'composer';
    showAdminLink?: boolean;
    onRemove?: () => void;
}

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

export function ChatProductContextCard({
    product,
    variant = 'composer',
    showAdminLink = false,
    onRemove,
}: ChatProductContextCardProps) {
    const isDark = variant === 'bubble-dark';
    const isBubble = variant === 'bubble-light' || variant === 'bubble-dark';
    const statusText = product.isPreorder
        ? product.preorderDays
            ? `Pre-order ${product.preorderDays} hari`
            : 'Pre-order'
        : product.stock > 0
          ? 'Tersedia'
          : 'Stok Habis';

    return (
        <div
            data-test={`chat-product-card-${product.id}`}
            className={`flex items-center gap-3 rounded-xl p-2.5 text-left ${
                isDark
                    ? 'bg-white/15 text-white'
                    : variant === 'bubble-light'
                      ? 'bg-[#F8F9FB] text-gray-900'
                      : 'border border-[#E2C9EB] bg-[#F9F5FB] text-gray-900'
            }`}
        >
            <div className="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-gray-100">
                {product.imageUrl ? (
                    <img
                        src={product.imageUrl}
                        alt={product.name}
                        loading="lazy"
                        className="h-full w-full object-cover"
                    />
                ) : (
                    <div
                        aria-hidden="true"
                        className="h-full w-full bg-gray-100"
                    />
                )}
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span
                        className={`truncate text-[11px] font-normal ${
                            isDark ? 'text-white/85' : 'text-gray-500'
                        }`}
                    >
                        {product.categoryName}
                    </span>
                    <span
                        className={`rounded px-1.5 py-0.5 text-[10px] font-medium ${
                            isDark
                                ? 'bg-white/20 text-white'
                                : product.isPreorder
                                  ? 'bg-[#F0E6F5] text-[#7D3394]'
                                  : product.stock > 0
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-gray-200 text-gray-600'
                        }`}
                    >
                        {statusText}
                    </span>
                </div>

                <p
                    className={`line-clamp-2 text-xs leading-snug font-normal ${
                        isDark ? 'text-white' : 'text-gray-900'
                    }`}
                >
                    {product.name}
                </p>

                <div className="mt-0.5 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-baseline gap-1.5">
                        <span
                            className={`text-xs font-extrabold tabular-nums ${
                                isDark ? 'text-white' : 'text-[#DC2626]'
                            }`}
                        >
                            {formatRupiah(product.price)}
                        </span>
                        {product.originalPrice !== null &&
                            product.originalPrice > product.price && (
                                <span
                                    className={`text-[10px] line-through tabular-nums ${
                                        isDark
                                            ? 'text-white/70'
                                            : 'text-gray-400'
                                    }`}
                                >
                                    {formatRupiah(product.originalPrice)}
                                </span>
                            )}
                    </div>

                    {isBubble && (
                        <Link
                            href={
                                showAdminLink
                                    ? editAdminProduct(product.id)
                                    : showProduct({ slug: product.slug })
                            }
                            className={`inline-flex cursor-pointer items-center gap-1 text-[11px] font-semibold ${
                                isDark ? 'text-white' : 'text-[#7D3394]'
                            }`}
                        >
                            <span>
                                {showAdminLink
                                    ? 'Kelola Produk'
                                    : 'Lihat Produk'}
                            </span>
                            <ExternalLink className="h-3 w-3" />
                        </Link>
                    )}
                </div>
            </div>

            {onRemove && (
                <button
                    type="button"
                    onClick={onRemove}
                    aria-label="Hapus konteks produk"
                    className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg text-gray-500"
                >
                    <X className="h-4 w-4" />
                </button>
            )}
        </div>
    );
}
