import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ExternalLink,
    Film,
    PackageCheck,
    RotateCcw,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { HomeLayout } from '@/layouts/home-layout';
import { index as customerOrdersIndex } from '@/routes/customer/orders';
import { shipBack } from '@/routes/customer/returns';
import type { CustomerReturnRequest, ReturnStatusValue } from './types';

interface CustomerReturnsPageProps {
    returns: CustomerReturnRequest[];
}

const RETURN_STATUS_STYLES: Record<ReturnStatusValue, string> = {
    requested: 'border-amber-200 bg-amber-50 text-amber-700',
    approved: 'border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]',
    rejected: 'border-red-200 bg-red-50 text-[#DC2626]',
    shipped_back: 'border-sky-200 bg-sky-50 text-sky-700',
    refunded: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    exchanged: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    closed: 'border-gray-200 bg-gray-100 text-gray-700',
};

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

function ShipBackForm({
    returnRequest,
}: {
    returnRequest: CustomerReturnRequest;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        return_courier_name: '',
        return_tracking_number: '',
    });

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                data-test={`open-ship-back-${returnRequest.id}`}
                className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#7D3394] px-4 py-2 text-xs font-bold text-white"
            >
                <Truck className="h-3.5 w-3.5" />
                <span>Input Resi Pengembalian Barang</span>
            </button>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(shipBack.url(returnRequest.id), {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        setOpen(false);
                    },
                });
            }}
            className="flex flex-col gap-3 border-t border-gray-100 pt-4"
        >
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                    <label
                        htmlFor={`courier-${returnRequest.id}`}
                        className="text-xs font-medium text-gray-700"
                    >
                        Nama Ekspedisi / Kurir
                    </label>
                    <input
                        id={`courier-${returnRequest.id}`}
                        type="text"
                        required
                        value={form.data.return_courier_name}
                        onChange={(e) =>
                            form.setData('return_courier_name', e.target.value)
                        }
                        placeholder="Contoh: GoSend, Paxel, JNE"
                        className="h-10 rounded-xl border border-gray-200 px-3 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                    />
                    <InputError message={form.errors.return_courier_name} />
                </div>
                <div className="flex flex-col gap-1">
                    <label
                        htmlFor={`awb-${returnRequest.id}`}
                        className="text-xs font-medium text-gray-700"
                    >
                        Nomor Resi Pengembalian
                    </label>
                    <input
                        id={`awb-${returnRequest.id}`}
                        type="text"
                        required
                        value={form.data.return_tracking_number}
                        onChange={(e) =>
                            form.setData(
                                'return_tracking_number',
                                e.target.value,
                            )
                        }
                        placeholder="Contoh: JNE-RET-123456"
                        className="h-10 rounded-xl border border-gray-200 px-3 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                    />
                    <InputError message={form.errors.return_tracking_number} />
                </div>
            </div>
            <div className="flex items-center justify-end gap-2">
                <button
                    type="button"
                    onClick={() => setOpen(false)}
                    className="h-9 cursor-pointer rounded-xl bg-gray-100 px-3.5 text-xs font-semibold text-gray-700"
                >
                    Batal
                </button>
                <button
                    type="submit"
                    disabled={form.processing}
                    data-test={`submit-ship-back-${returnRequest.id}`}
                    className="h-9 cursor-pointer rounded-xl bg-[#7D3394] px-4 text-xs font-bold text-white disabled:opacity-50"
                >
                    {form.processing ? 'Menyimpan...' : 'Simpan Resi'}
                </button>
            </div>
        </form>
    );
}

export default function CustomerReturnsPage({
    returns,
}: CustomerReturnsPageProps) {
    return (
        <HomeLayout>
            <Head title="Pengembalian Barang - Kossuma Bogor" />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 py-6 sm:gap-8 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-100 bg-white px-4 py-3.5 shadow-2xs">
                    <div className="flex items-center gap-3">
                        <Link
                            href={customerOrdersIndex()}
                            className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            <span>Kembali ke Daftar Pembelian</span>
                        </Link>
                        <div className="h-4 w-px bg-gray-200" />
                        <h1 className="text-lg font-extrabold tracking-tight text-gray-900 sm:text-xl">
                            Pengembalian Barang (Retur)
                        </h1>
                    </div>
                    <span className="text-xs font-medium text-gray-500 tabular-nums sm:text-sm">
                        {returns.length} pengajuan
                    </span>
                </div>

                {returns.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-3 rounded-2xl border border-gray-100 bg-white p-12 text-center shadow-xs">
                        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#F0E6F5] text-[#7D3394]">
                            <RotateCcw className="h-7 w-7" />
                        </div>
                        <h2 className="text-lg font-bold text-gray-900">
                            Belum Ada Pengajuan Retur
                        </h2>
                        <p className="max-w-md text-sm text-gray-500">
                            Jika ada kendala pada pesanan yang sudah diterima,
                            Anda dapat mengajukan pengembalian barang langsung
                            dari halaman Daftar Pembelian.
                        </p>
                        <Link
                            href={customerOrdersIndex()}
                            className="mt-1 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-5 py-2.5 text-sm font-bold text-white"
                        >
                            <span>Buka Daftar Pembelian</span>
                        </Link>
                    </div>
                ) : (
                    <div className="flex flex-col gap-5">
                        {returns.map((req) => (
                            <article
                                key={req.id}
                                data-test={`customer-return-card-${req.id}`}
                                className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2.5 border-b border-gray-100 pb-3.5">
                                    <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-gray-500 sm:text-sm">
                                        <span className="font-bold text-gray-900 tabular-nums">
                                            {req.returnNumber}
                                        </span>
                                        <span className="text-gray-300">•</span>
                                        <span className="tabular-nums">
                                            Pesanan {req.orderNumber}
                                        </span>
                                        {req.createdAtLabel && (
                                            <>
                                                <span className="text-gray-300">
                                                    •
                                                </span>
                                                <span>
                                                    {req.createdAtLabel}
                                                </span>
                                            </>
                                        )}
                                    </div>
                                    <span
                                        className={`inline-flex items-center rounded-lg border px-2.5 py-1 text-xs font-semibold ${RETURN_STATUS_STYLES[req.status]}`}
                                    >
                                        {req.statusLabel}
                                    </span>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="flex flex-col gap-1 text-xs sm:text-sm">
                                        <span className="text-gray-500">
                                            Alasan &amp; Solusi
                                        </span>
                                        <span className="font-semibold text-gray-900">
                                            {req.reasonLabel}
                                        </span>
                                        <span className="text-xs font-medium text-[#7D3394]">
                                            {req.resolutionLabel}
                                            {req.resolutionType === 'refund' &&
                                            req.refundAmount > 0
                                                ? ` • ${formatRupiah(req.refundAmount)}`
                                                : ''}
                                        </span>
                                    </div>

                                    <div className="flex flex-col gap-1 text-xs sm:text-sm">
                                        <span className="text-gray-500">
                                            Produk Diretur
                                        </span>
                                        <ul className="flex flex-col gap-1">
                                            {req.items.map((item) => (
                                                <li
                                                    key={item.id}
                                                    className="text-gray-800"
                                                >
                                                    {item.productName} ×{' '}
                                                    {item.quantity}{' '}
                                                    <span className="text-gray-500 tabular-nums">
                                                        (
                                                        {formatRupiah(
                                                            item.subtotal,
                                                        )}
                                                        )
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                </div>

                                <p className="text-xs leading-relaxed text-gray-700 sm:text-sm">
                                    {req.customerDescription}
                                </p>

                                {req.evidenceFiles.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {req.evidenceFiles.map((file, idx) => (
                                            <a
                                                key={file.url}
                                                href={file.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="flex h-16 w-16 cursor-pointer items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-100"
                                            >
                                                {file.type === 'video' ? (
                                                    <div className="flex flex-col items-center gap-0.5 text-[10px] text-gray-600">
                                                        <Film className="h-4 w-4 text-[#7D3394]" />
                                                        <span>Video</span>
                                                    </div>
                                                ) : (
                                                    <img
                                                        src={file.url}
                                                        alt={`Bukti retur ${idx + 1}`}
                                                        loading="lazy"
                                                        className="h-full w-full object-cover"
                                                    />
                                                )}
                                            </a>
                                        ))}
                                    </div>
                                )}

                                {req.adminDecisionNotes && (
                                    <div className="border-l-2 border-[#E2C9EB] pl-3 text-xs leading-relaxed text-gray-700 sm:text-sm">
                                        <span className="font-semibold text-[#7D3394]">
                                            Catatan Head Office Kossuma:{' '}
                                        </span>
                                        {req.adminDecisionNotes}
                                    </div>
                                )}

                                {req.returnTrackingNumber && (
                                    <div className="flex items-center gap-2 text-xs text-gray-600">
                                        <Truck className="h-4 w-4 text-[#7D3394]" />
                                        <span>
                                            Pengembalian Anda:{' '}
                                            <strong className="font-semibold text-gray-900">
                                                {req.returnCourierName}
                                            </strong>{' '}
                                            (Resi: {req.returnTrackingNumber})
                                        </span>
                                    </div>
                                )}

                                {req.exchangeTrackingNumber && (
                                    <div className="flex items-center gap-2 text-xs text-emerald-700">
                                        <PackageCheck className="h-4 w-4" />
                                        <span>
                                            Barang Pengganti Dikirim:{' '}
                                            <strong className="font-semibold">
                                                {req.exchangeCourierName}
                                            </strong>{' '}
                                            (Resi: {req.exchangeTrackingNumber})
                                        </span>
                                    </div>
                                )}

                                {req.canSubmitShipment && (
                                    <ShipBackForm returnRequest={req} />
                                )}

                                <div className="flex items-center justify-end border-t border-gray-100 pt-3">
                                    <Link
                                        href={customerOrdersIndex({
                                            query: { search: req.orderNumber },
                                        })}
                                        className="inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-[#7D3394]"
                                    >
                                        <span>Lihat Pesanan Terkait</span>
                                        <ExternalLink className="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </HomeLayout>
    );
}
