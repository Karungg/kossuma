import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Pencil, Plus, Power, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { dashboard } from '@/routes/admin';
import {
    create,
    destroy,
    edit,
    index,
    toggle,
} from '@/routes/admin/scheduled-discounts';
import type {
    PaginatedScheduledDiscounts,
    ScheduledDiscountStats,
} from './types';

interface Props {
    discounts: PaginatedScheduledDiscounts;
    stats: ScheduledDiscountStats;
    filters: { search?: string; status?: string } | [];
}

const DAY_LABELS: Record<string, string> = {
    Monday: 'Sen',
    Tuesday: 'Sel',
    Wednesday: 'Rab',
    Thursday: 'Kam',
    Friday: 'Jum',
    Saturday: 'Sab',
    Sunday: 'Min',
};

export default function AdminScheduledDiscountsIndex({
    discounts,
    stats,
    filters,
}: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Diskon Terjadwal', href: index() },
        ],
    });

    const safeFilters = Array.isArray(filters) ? {} : filters;
    const [search, setSearch] = useState(safeFilters.search ?? '');
    const [status, setStatus] = useState(safeFilters.status ?? '');
    const [deletingItem, setDeletingItem] = useState<{
        id: number;
        name: string;
    } | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilter = (nextSearch: string, nextStatus: string) => {
        const query: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            query.search = nextSearch.trim();
        }
        if (nextStatus !== '') {
            query.status = nextStatus;
        }

        router.get(index.url({ query }), {}, { preserveState: true, replace: true });
    };

    const handleDelete = (id: number, name: string) => {
        setDeletingItem({ id, name });
    };

    const handleConfirmDelete = () => {
        if (!deletingItem) {
            return;
        }

        setIsDeleting(true);
        router.delete(destroy.url(deletingItem.id), {
            preserveScroll: true,
            onFinish: () => {
                setIsDeleting(false);
                setDeletingItem(null);
            },
        });
    };

    return (
        <>
            <Head title="Diskon Terjadwal" />

            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-xl font-bold tracking-tight text-gray-900 sm:text-2xl">
                            Diskon Hari Tertentu
                        </h1>
                        <p className="text-sm text-gray-500">
                            Jadwalkan promo otomatis di hari dan jam tertentu
                            agar harga katalog langsung terpotong tanpa kode
                            voucher.
                        </p>
                    </div>

                    <Link
                        href={create()}
                        data-test="create-scheduled-discount-link"
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#7D3394] px-4 py-2.5 text-xs font-bold text-white sm:text-sm"
                    >
                        <Plus className="h-4 w-4" />
                        <span>Tambah Promo</span>
                    </Link>
                </div>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Total Kampanye
                        </span>
                        <p className="pt-1 text-xl font-bold text-gray-900">
                            {stats.total}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Kampanye Aktif
                        </span>
                        <p className="pt-1 text-xl font-bold text-[#7D3394]">
                            {stats.active}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Sedang Berjalan
                        </span>
                        <p className="pt-1 text-xl font-bold text-emerald-600">
                            {stats.running_now}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Produk Tercakup
                        </span>
                        <p className="pt-1 text-xl font-bold text-gray-900">
                            {stats.products_covered}
                        </p>
                    </div>
                </div>

                <div className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter(search, status);
                        }}
                        className="flex flex-wrap items-center gap-2.5"
                    >
                        <div className="relative flex-1 min-w-[200px]">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari nama kampanye..."
                                className="h-10 w-full rounded-xl border border-gray-200 pr-3 pl-9 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                            />
                        </div>
                        <select
                            value={status}
                            onChange={(e) => {
                                setStatus(e.target.value);
                                applyFilter(search, e.target.value);
                            }}
                            className="h-10 cursor-pointer rounded-xl border border-gray-200 bg-white px-3 text-sm text-gray-700 focus:border-[#7D3394] focus:outline-none"
                        >
                            <option value="">Semua Status</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>
                        <button
                            type="submit"
                            className="h-10 cursor-pointer rounded-xl bg-gray-100 px-4 text-xs font-semibold text-gray-700"
                        >
                            Cari
                        </button>
                    </form>

                    {discounts.data.length === 0 ? (
                        <p className="py-10 text-center text-sm text-gray-500">
                            Belum ada kampanye diskon terjadwal.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-gray-100 text-xs font-semibold text-gray-500">
                                    <tr>
                                        <th className="py-3 pr-4">Kampanye</th>
                                        <th className="py-3 pr-4">Potongan</th>
                                        <th className="py-3 pr-4">
                                            Jadwal &amp; Jam
                                        </th>
                                        <th className="py-3 pr-4">Produk</th>
                                        <th className="py-3 pr-4">Status</th>
                                        <th className="py-3 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {discounts.data.map((item) => (
                                        <tr key={item.id}>
                                            <td className="py-3.5 pr-4">
                                                <p className="font-semibold text-gray-900">
                                                    {item.name}
                                                </p>
                                                <p className="text-xs text-gray-500">
                                                    {item.startsAt} –{' '}
                                                    {item.endsAt}
                                                </p>
                                            </td>
                                            <td className="py-3.5 pr-4">
                                                <span className="font-bold text-[#DC2626]">
                                                    {item.discountType ===
                                                    'percentage'
                                                        ? `${item.discountValue}%`
                                                        : 'Rp' +
                                                          item.discountValue.toLocaleString(
                                                              'id-ID',
                                                          )}
                                                </span>
                                                {item.maxDiscountAmount && (
                                                    <p className="text-xs text-gray-500">
                                                        Maks.{' '}
                                                        {'Rp' +
                                                            item.maxDiscountAmount.toLocaleString(
                                                                'id-ID',
                                                            )}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="py-3.5 pr-4 text-xs text-gray-600">
                                                <p>
                                                    {item.applicableDays
                                                        .map(
                                                            (d) =>
                                                                DAY_LABELS[d] ??
                                                                d,
                                                        )
                                                        .join(', ') ||
                                                        'Tanggal Khusus'}
                                                </p>
                                                <p className="text-gray-400">
                                                    {item.startTime} –{' '}
                                                    {item.endTime} WIB
                                                </p>
                                            </td>
                                            <td className="py-3.5 pr-4 text-xs font-medium text-gray-700">
                                                {item.productsCount} produk
                                            </td>
                                            <td className="py-3.5 pr-4">
                                                {item.isRunningNow ? (
                                                    <span className="inline-flex rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                                        Berjalan Sekarang
                                                    </span>
                                                ) : item.isActive ? (
                                                    <span className="inline-flex rounded-lg bg-[#F0E6F5] px-2.5 py-1 text-xs font-semibold text-[#7D3394]">
                                                        Terjadwal
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex rounded-lg bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                                                        Nonaktif
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3.5 text-right">
                                                <div className="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.patch(
                                                                toggle.url(
                                                                    item.id,
                                                                ),
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                        title={
                                                            item.isActive
                                                                ? 'Nonaktifkan'
                                                                : 'Aktifkan'
                                                        }
                                                        className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-gray-200 text-gray-600"
                                                    >
                                                        <Power className="h-3.5 w-3.5" />
                                                    </button>
                                                    <Link
                                                        href={edit(item.id)}
                                                        className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-gray-200 text-gray-700"
                                                        title="Ubah"
                                                    >
                                                        <Pencil className="h-3.5 w-3.5" />
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            handleDelete(
                                                                item.id,
                                                                item.name,
                                                            )
                                                        }
                                                        className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-red-100 text-[#DC2626]"
                                                        title="Hapus"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>

            <ConfirmDialog
                open={deletingItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingItem(null);
                    }
                }}
                title="Hapus Diskon Terjadwal?"
                description={
                    deletingItem
                        ? `Kampanye promo "${deletingItem.name}" akan dihapus permanen.`
                        : ''
                }
                confirmLabel="Ya, Hapus"
                variant="destructive"
                processing={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </>
    );
}
