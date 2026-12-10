import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Eye, RotateCcw, Search } from 'lucide-react';
import { useState } from 'react';
import { dashboard } from '@/routes/admin';
import { show as showOrder } from '@/routes/admin/orders';
import { index, show } from '@/routes/admin/returns';
import type {
    AdminReturnStats,
    AdminReturnStatus,
    PaginatedAdminReturns,
} from './types';

type Props = {
    returns: PaginatedAdminReturns;
    statusCounts: Record<string, number>;
    stats: AdminReturnStats;
    filters: {
        search: string;
        status: string;
        resolution_type: string;
    };
};

const STATUS_TABS: Array<{ key: string; label: string }> = [
    { key: 'all', label: 'Semua' },
    { key: 'requested', label: 'Menunggu Tinjauan' },
    { key: 'approved', label: 'Disetujui' },
    { key: 'shipped_back', label: 'Dikirim Balik' },
    { key: 'refunded', label: 'Dana Dikembalikan' },
    { key: 'exchanged', label: 'Barang Pengganti Dikirim' },
    { key: 'rejected', label: 'Ditolak' },
    { key: 'closed', label: 'Ditutup' },
];

function statusBadgeClass(status: AdminReturnStatus): string {
    switch (status) {
        case 'requested':
            return 'bg-amber-50 text-amber-700';
        case 'approved':
            return 'border border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]';
        case 'shipped_back':
            return 'bg-sky-50 text-sky-700';
        case 'refunded':
        case 'exchanged':
            return 'bg-emerald-50 text-emerald-700';
        case 'rejected':
            return 'bg-red-50 text-[#DC2626]';
        case 'closed':
            return 'bg-gray-100 text-gray-700';
    }
}

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

export default function AdminReturnIndex({
    returns,
    statusCounts,
    stats,
    filters,
}: Props) {
    const [searchTerm, setSearchTerm] = useState(filters.search);

    const applyFilter = (
        overrides: Partial<{
            search: string;
            status: string;
            resolution_type: string;
            page: number;
        }>,
    ) => {
        const merged = {
            search: overrides.search ?? filters.search,
            status: overrides.status ?? filters.status,
            resolution_type:
                overrides.resolution_type ?? filters.resolution_type,
        };

        const query: Record<string, string | number> = {};
        if (merged.search.trim() !== '') {
            query.search = merged.search.trim();
        }
        if (merged.status !== '' && merged.status !== 'all') {
            query.status = merged.status;
        }
        if (merged.resolution_type !== '') {
            query.resolution_type = merged.resolution_type;
        }
        if (overrides.page && overrides.page > 1) {
            query.page = overrides.page;
        }

        router.get(
            index.url({ query }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Pengembalian Barang (Retur)" />

            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <h1 className="text-xl font-bold tracking-tight text-gray-900 sm:text-2xl">
                        Pengembalian Barang (Retur)
                    </h1>
                    <p className="text-sm text-gray-500">
                        Tinjau bukti klaim pelanggan dan putuskan pengembalian
                        dana atau penukaran barang.
                    </p>
                </div>

                <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs sm:p-5">
                        <span className="text-xs text-gray-500">
                            Total Pengajuan
                        </span>
                        <p className="mt-1 text-2xl font-extrabold text-gray-900 tabular-nums">
                            {stats.total}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs sm:p-5">
                        <span className="text-xs text-gray-500">
                            Menunggu Tinjauan
                        </span>
                        <p className="mt-1 text-2xl font-extrabold text-amber-600 tabular-nums">
                            {stats.requested}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs sm:p-5">
                        <span className="text-xs text-gray-500">
                            Sedang Diproses
                        </span>
                        <p className="mt-1 text-2xl font-extrabold text-[#7D3394] tabular-nums">
                            {stats.in_progress}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs sm:p-5">
                        <span className="text-xs text-gray-500">
                            Selesai Diproses
                        </span>
                        <p className="mt-1 text-2xl font-extrabold text-emerald-600 tabular-nums">
                            {stats.resolved}
                        </p>
                    </div>
                </div>

                <div className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                    <div className="no-scrollbar flex items-center gap-2 overflow-x-auto pb-1">
                        {STATUS_TABS.map((tab) => {
                            const active = filters.status === tab.key;
                            const count = statusCounts[tab.key] ?? 0;

                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() =>
                                        applyFilter({ status: tab.key })
                                    }
                                    className={`inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold ${
                                        active
                                            ? 'bg-[#F0E6F5] text-[#7D3394]'
                                            : 'bg-gray-50 text-gray-600'
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    <span className="tabular-nums opacity-75">
                                        ({count})
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                applyFilter({ search: searchTerm });
                            }}
                            className="relative flex-1 sm:max-w-sm"
                        >
                            <Search className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-gray-400" />
                            <input
                                type="text"
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                placeholder="Cari no. retur, no. pesanan, atau pembeli..."
                                className="h-10 w-full rounded-xl border border-gray-200 bg-gray-50 pr-3.5 pl-10 text-sm text-gray-900 focus:border-[#7D3394] focus:bg-white focus:outline-none"
                            />
                        </form>

                        <select
                            aria-label="Filter solusi retur"
                            value={filters.resolution_type}
                            onChange={(e) =>
                                applyFilter({ resolution_type: e.target.value })
                            }
                            className="h-10 cursor-pointer rounded-xl border border-gray-200 bg-white px-3 text-xs font-medium text-gray-700 focus:border-[#7D3394] focus:outline-none"
                        >
                            <option value="">Semua Solusi</option>
                            <option value="refund">Pengembalian Dana</option>
                            <option value="exchange">Tukar Barang Baru</option>
                        </select>
                    </div>

                    {returns.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 border-t border-gray-100 py-10 text-center">
                            <RotateCcw className="h-8 w-8 text-gray-300" />
                            <p className="text-sm text-gray-500">
                                Belum ada pengajuan retur yang sesuai filter.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto border-t border-gray-100">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-gray-100 text-xs font-semibold text-gray-500">
                                        <th className="py-3 pr-4">No. Retur</th>
                                        <th className="px-4 py-3">Pesanan</th>
                                        <th className="px-4 py-3">Pembeli</th>
                                        <th className="px-4 py-3">
                                            Produk &amp; Alasan
                                        </th>
                                        <th className="px-4 py-3">Solusi</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="py-3 pl-4 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {returns.data.map((row) => (
                                        <tr key={row.id}>
                                            <td className="py-3.5 pr-4 align-top">
                                                <Link
                                                    href={show(row.id)}
                                                    className="cursor-pointer font-semibold text-[#7D3394] tabular-nums"
                                                >
                                                    {row.return_number}
                                                </Link>
                                                <div className="text-[11px] text-gray-400">
                                                    {row.created_at_label}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5 align-top text-xs">
                                                <Link
                                                    href={showOrder(
                                                        row.order_id,
                                                    )}
                                                    className="cursor-pointer font-medium text-gray-900 tabular-nums"
                                                >
                                                    {row.order_number}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3.5 align-top">
                                                <div className="text-sm text-gray-900">
                                                    {row.customer_name}
                                                </div>
                                                <div className="text-[11px] text-gray-400">
                                                    {row.customer_email}
                                                </div>
                                            </td>
                                            <td className="max-w-[240px] px-4 py-3.5 align-top">
                                                <div className="truncate text-sm text-gray-900">
                                                    {row.primary_item_name}
                                                    {row.other_items_count > 0
                                                        ? ` (+${row.other_items_count})`
                                                        : ''}
                                                </div>
                                                <div className="text-xs text-gray-500">
                                                    {row.reason_label}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5 align-top text-xs">
                                                <div className="font-medium text-gray-900">
                                                    {row.resolution_label}
                                                </div>
                                                {row.resolution_type ===
                                                    'refund' &&
                                                    row.refund_amount > 0 && (
                                                        <div className="font-bold text-[#DC2626] tabular-nums">
                                                            {formatRupiah(
                                                                row.refund_amount,
                                                            )}
                                                        </div>
                                                    )}
                                            </td>
                                            <td className="px-4 py-3.5 align-top">
                                                <span
                                                    className={`inline-flex rounded-md px-2.5 py-0.5 text-xs font-medium ${statusBadgeClass(row.status)}`}
                                                >
                                                    {row.status_label}
                                                </span>
                                            </td>
                                            <td className="py-3.5 pl-4 text-right align-top">
                                                <Link
                                                    href={show(row.id)}
                                                    data-test={`admin-return-detail-${row.id}`}
                                                    className="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-[#F0E6F5] px-3 py-1.5 text-xs font-semibold text-[#7D3394]"
                                                >
                                                    <Eye className="h-3.5 w-3.5" />
                                                    <span>Tinjau</span>
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {returns.last_page > 1 && (
                        <div className="flex items-center justify-between border-t border-gray-100 pt-4 text-xs text-gray-600">
                            <span className="tabular-nums">
                                Halaman {returns.current_page} dari{' '}
                                {returns.last_page} ({returns.total} pengajuan)
                            </span>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    disabled={returns.current_page <= 1}
                                    onClick={() =>
                                        applyFilter({
                                            page: returns.current_page - 1,
                                        })
                                    }
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-gray-200 px-3 py-1.5 font-semibold disabled:opacity-40"
                                >
                                    <ChevronLeft className="h-4 w-4" />
                                    <span>Sebelumnya</span>
                                </button>
                                <button
                                    type="button"
                                    disabled={
                                        returns.current_page >=
                                        returns.last_page
                                    }
                                    onClick={() =>
                                        applyFilter({
                                            page: returns.current_page + 1,
                                        })
                                    }
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-gray-200 px-3 py-1.5 font-semibold disabled:opacity-40"
                                >
                                    <span>Berikutnya</span>
                                    <ChevronRight className="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

AdminReturnIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pengembalian Barang (Retur)', href: index() },
    ],
};
