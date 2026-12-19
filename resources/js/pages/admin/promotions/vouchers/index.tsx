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
} from '@/routes/admin/vouchers';
import type { PaginatedVouchers, VoucherStats } from './types';

interface Props {
    vouchers: PaginatedVouchers;
    stats: VoucherStats;
    filters: { search?: string; status?: string } | [];
}

export default function AdminVouchersIndex({
    vouchers,
    stats,
    filters,
}: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Voucher', href: index() },
        ],
    });

    const safeFilters = Array.isArray(filters) ? {} : filters;
    const [search, setSearch] = useState(safeFilters.search ?? '');
    const [status, setStatus] = useState(safeFilters.status ?? '');
    const [deletingItem, setDeletingItem] = useState<{
        id: number;
        code: string;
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

    const handleDelete = (id: number, code: string) => {
        setDeletingItem({ id, code });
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
            <Head title="Kelola Voucher" />

            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-xl font-bold tracking-tight text-gray-900 sm:text-2xl">
                            Kelola Voucher Belanja
                        </h1>
                        <p className="text-sm text-gray-500">
                            Buat kode voucher potongan belanja atau gratis
                            ongkos kirim beserta kuota dan syarat minimal
                            belanja.
                        </p>
                    </div>

                    <Link
                        href={create()}
                        data-test="create-voucher-link"
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#7D3394] px-4 py-2.5 text-xs font-bold text-white sm:text-sm"
                    >
                        <Plus className="h-4 w-4" />
                        <span>Tambah Voucher</span>
                    </Link>
                </div>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Total Voucher
                        </span>
                        <p className="pt-1 text-xl font-bold text-gray-900">
                            {stats.total}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Sedang Aktif
                        </span>
                        <p className="pt-1 text-xl font-bold text-emerald-600">
                            {stats.active}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Kedaluwarsa
                        </span>
                        <p className="pt-1 text-xl font-bold text-gray-500">
                            {stats.expired}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                        <span className="text-xs text-gray-500">
                            Total Terpakai
                        </span>
                        <p className="pt-1 text-xl font-bold text-[#7D3394]">
                            {stats.total_usages}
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
                                placeholder="Cari kode atau judul voucher..."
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
                            <option value="expired">Kedaluwarsa</option>
                        </select>
                        <button
                            type="submit"
                            className="h-10 cursor-pointer rounded-xl bg-gray-100 px-4 text-xs font-semibold text-gray-700"
                        >
                            Cari
                        </button>
                    </form>

                    {vouchers.data.length === 0 ? (
                        <p className="py-10 text-center text-sm text-gray-500">
                            Belum ada voucher yang terdaftar.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-gray-100 text-xs font-semibold text-gray-500">
                                    <tr>
                                        <th className="py-3 pr-4">
                                            Kode &amp; Nama
                                        </th>
                                        <th className="py-3 pr-4">Potongan</th>
                                        <th className="py-3 pr-4">Kuota</th>
                                        <th className="py-3 pr-4">Berlaku</th>
                                        <th className="py-3 pr-4">Status</th>
                                        <th className="py-3 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {vouchers.data.map((item) => (
                                        <tr key={item.id}>
                                            <td className="py-3.5 pr-4">
                                                <span className="inline-block rounded bg-[#F0E6F5] px-2 py-0.5 text-xs font-bold text-[#7D3394]">
                                                    {item.code}
                                                </span>
                                                <p className="pt-1 font-medium text-gray-900">
                                                    {item.name}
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
                                                <p className="text-xs text-gray-500">
                                                    {item.targetTypeLabel} •
                                                    Min.{' '}
                                                    {'Rp' +
                                                        item.minPurchaseAmount.toLocaleString(
                                                            'id-ID',
                                                        )}
                                                </p>
                                            </td>
                                            <td className="py-3.5 pr-4 text-xs text-gray-700">
                                                <p className="font-medium">
                                                    {item.usedCount} /{' '}
                                                    {item.usageLimit ??
                                                        'Tak terbatas'}
                                                </p>
                                                <p className="text-gray-400">
                                                    Maks. {item.perUserLimit}x /
                                                    akun
                                                </p>
                                            </td>
                                            <td className="py-3.5 pr-4 text-xs text-gray-600">
                                                <p>{item.startsAt}</p>
                                                <p className="text-gray-400">
                                                    s.d. {item.expiresAt}
                                                </p>
                                            </td>
                                            <td className="py-3.5 pr-4">
                                                {item.isExpired ? (
                                                    <span className="inline-flex rounded-lg bg-red-50 px-2.5 py-1 text-xs font-semibold text-[#DC2626]">
                                                        Kedaluwarsa
                                                    </span>
                                                ) : item.isActive ? (
                                                    <span className="inline-flex rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                                        Aktif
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
                                                                item.code,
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
                title="Hapus Voucher?"
                description={
                    deletingItem
                        ? `Voucher "${deletingItem.code}" akan dihapus permanen dan tidak bisa digunakan lagi.`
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
