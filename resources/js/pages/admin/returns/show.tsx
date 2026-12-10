import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    ExternalLink,
    Film,
    PackageCheck,
    ShoppingBag,
    Truck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { dashboard } from '@/routes/admin';
import { show as showOrder } from '@/routes/admin/orders';
import { approve, close, index, reject, resolve } from '@/routes/admin/returns';
import type { AdminReturnDetail, AdminReturnStatus } from './types';

type Props = {
    returnRequest: AdminReturnDetail;
};

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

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

export default function AdminReturnShow({ returnRequest }: Props) {
    const [decisionTab, setDecisionTab] = useState<'approve' | 'reject'>(
        'approve',
    );

    const approveForm = useForm({
        requires_return_shipment: true,
        refund_amount: returnRequest.refundAmount,
        admin_decision_notes: '',
    });

    const rejectForm = useForm({
        admin_decision_notes: '',
    });

    const resolveForm = useForm({
        refund_amount: returnRequest.refundAmount,
        exchange_courier_name: '',
        exchange_tracking_number: '',
        admin_decision_notes: returnRequest.adminDecisionNotes ?? '',
    });

    const closeForm = useForm({
        admin_decision_notes: returnRequest.adminDecisionNotes ?? '',
    });

    return (
        <>
            <Head title={`Retur ${returnRequest.returnNumber}`} />

            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:flex-row sm:items-center sm:justify-between sm:p-6">
                    <div className="flex flex-col gap-1.5">
                        <Link
                            href={index()}
                            className="inline-flex w-fit cursor-pointer items-center gap-1.5 text-xs font-semibold text-[#7D3394]"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            <span>Kembali ke Daftar Retur</span>
                        </Link>
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="text-xl font-bold tracking-tight text-gray-900 tabular-nums sm:text-2xl">
                                {returnRequest.returnNumber}
                            </h1>
                            <span
                                className={`inline-flex rounded-md px-2.5 py-0.5 text-xs font-semibold ${statusBadgeClass(returnRequest.status)}`}
                            >
                                {returnRequest.statusLabel}
                            </span>
                        </div>
                        <p className="text-xs text-gray-500">
                            Diajukan pada {returnRequest.createdAtLabel} •
                            Solusi: {returnRequest.resolutionLabel}
                        </p>
                    </div>

                    <Link
                        href={showOrder(returnRequest.order.id)}
                        className="inline-flex h-10 w-fit cursor-pointer items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 text-xs font-semibold text-gray-700"
                    >
                        <span>Lihat Pesanan {returnRequest.order.orderNumber}</span>
                        <ExternalLink className="h-3.5 w-3.5 text-[#7D3394]" />
                    </Link>
                </div>

                <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                    <div className="flex flex-col gap-6 lg:col-span-8">
                        <section className="rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <div className="flex items-center gap-2 pb-4">
                                <ShoppingBag className="h-4 w-4 text-[#7D3394]" />
                                <h2 className="text-base font-bold text-gray-900">
                                    Produk yang Diretur
                                </h2>
                            </div>

                            <div className="flex flex-col divide-y divide-gray-100 border-t border-gray-100">
                                {returnRequest.items.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex items-center justify-between gap-4 py-3.5 last:pb-0"
                                    >
                                        <div className="flex items-center gap-3">
                                            <div className="h-12 w-12 shrink-0 overflow-hidden rounded-lg bg-gray-100">
                                                {item.imageUrl ? (
                                                    <img
                                                        src={item.imageUrl}
                                                        alt={item.productName}
                                                        className="h-full w-full object-cover"
                                                    />
                                                ) : null}
                                            </div>
                                            <div>
                                                <p className="text-sm text-gray-900">
                                                    {item.productName}
                                                </p>
                                                <p className="text-xs text-gray-500 tabular-nums">
                                                    Diretur {item.quantity} dari{' '}
                                                    {item.orderedQuantity} ×{' '}
                                                    {formatRupiah(
                                                        item.unitPrice,
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                        <span className="text-sm font-bold text-gray-900 tabular-nums">
                                            {formatRupiah(item.subtotal)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <h2 className="text-base font-bold text-gray-900">
                                Kronologi &amp; Bukti Pelanggan
                            </h2>

                            <div className="flex flex-col gap-1 border-t border-gray-100 pt-4 text-sm">
                                <span className="text-xs text-gray-500">
                                    Alasan Retur
                                </span>
                                <span className="font-semibold text-gray-900">
                                    {returnRequest.reasonLabel}
                                </span>
                                <p className="pt-2 leading-relaxed text-gray-700">
                                    {returnRequest.customerDescription}
                                </p>
                            </div>

                            <div className="flex flex-col gap-2 border-t border-gray-100 pt-4">
                                <span className="text-xs font-semibold text-gray-500">
                                    Lampiran Bukti ({returnRequest.evidenceFiles.length})
                                </span>
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    {returnRequest.evidenceFiles.map(
                                        (file, idx) => (
                                            <a
                                                key={file.url}
                                                href={file.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="group flex aspect-square cursor-pointer flex-col items-center justify-center overflow-hidden rounded-xl border border-gray-200 bg-gray-100"
                                            >
                                                {file.type === 'video' ? (
                                                    <div className="flex flex-col items-center gap-1.5 p-3 text-center text-xs text-gray-700">
                                                        <Film className="h-7 w-7 text-[#7D3394]" />
                                                        <span className="line-clamp-2">
                                                            {file.originalName}
                                                        </span>
                                                        <span className="text-[11px] font-semibold text-[#7D3394]">
                                                            Putar Video
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <img
                                                        src={file.url}
                                                        alt={`Bukti retur ${idx + 1}`}
                                                        className="h-full w-full object-cover"
                                                    />
                                                )}
                                            </a>
                                        ),
                                    )}
                                </div>
                            </div>
                        </section>
                    </div>

                    <div className="flex flex-col gap-6 lg:sticky lg:top-6 lg:col-span-4">
                        <section className="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <h2 className="text-base font-bold text-gray-900">
                                Ringkasan Klaim
                            </h2>
                            <div className="flex flex-col gap-2 border-t border-gray-100 pt-3 text-xs sm:text-sm">
                                <div className="flex justify-between">
                                    <span className="text-gray-500">
                                        Pembeli
                                    </span>
                                    <span className="font-medium text-gray-900">
                                        {returnRequest.customer.name}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-gray-500">
                                        Total Pesanan
                                    </span>
                                    <span className="tabular-nums">
                                        {formatRupiah(
                                            returnRequest.order.totalAmount,
                                        )}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-gray-500">
                                        Solusi Diminta
                                    </span>
                                    <span className="font-semibold text-[#7D3394]">
                                        {returnRequest.resolutionLabel}
                                    </span>
                                </div>
                                {returnRequest.resolutionType === 'refund' && (
                                    <div className="flex justify-between">
                                        <span className="text-gray-500">
                                            Nominal Refund
                                        </span>
                                        <span className="font-extrabold text-[#DC2626] tabular-nums">
                                            {formatRupiah(
                                                returnRequest.refundAmount,
                                            )}
                                        </span>
                                    </div>
                                )}
                                {returnRequest.returnTrackingNumber && (
                                    <div className="flex items-start gap-2 border-t border-gray-100 pt-2 text-xs text-gray-600">
                                        <Truck className="mt-0.5 h-4 w-4 shrink-0 text-[#7D3394]" />
                                        <span>
                                            Resi Kirim Balik:{' '}
                                            <strong className="text-gray-900">
                                                {returnRequest.returnCourierName}{' '}
                                                —{' '}
                                                {
                                                    returnRequest.returnTrackingNumber
                                                }
                                            </strong>
                                        </span>
                                    </div>
                                )}
                                {returnRequest.exchangeTrackingNumber && (
                                    <div className="flex items-start gap-2 border-t border-gray-100 pt-2 text-xs text-emerald-700">
                                        <PackageCheck className="mt-0.5 h-4 w-4 shrink-0" />
                                        <span>
                                            Pengiriman Pengganti:{' '}
                                            <strong>
                                                {
                                                    returnRequest.exchangeCourierName
                                                }{' '}
                                                —{' '}
                                                {
                                                    returnRequest.exchangeTrackingNumber
                                                }
                                            </strong>
                                        </span>
                                    </div>
                                )}
                                {returnRequest.adminDecisionNotes && (
                                    <div className="border-t border-gray-100 pt-2 text-xs text-gray-600">
                                        <span className="font-semibold text-gray-800">
                                            Catatan Head Office:{' '}
                                        </span>
                                        {returnRequest.adminDecisionNotes}
                                    </div>
                                )}
                            </div>
                        </section>

                        <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <h2 className="text-base font-bold text-gray-900">
                                Keputusan Head Office
                            </h2>

                            {returnRequest.actions.canApprove && (
                                <div className="flex flex-col gap-4 border-t border-gray-100 pt-4">
                                    <div className="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDecisionTab('approve')
                                            }
                                            className={`h-9 cursor-pointer rounded-xl text-xs font-bold ${
                                                decisionTab === 'approve'
                                                    ? 'bg-[#7D3394] text-white'
                                                    : 'bg-gray-100 text-gray-700'
                                            }`}
                                        >
                                            Setujui Retur
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDecisionTab('reject')
                                            }
                                            className={`h-9 cursor-pointer rounded-xl text-xs font-bold ${
                                                decisionTab === 'reject'
                                                    ? 'bg-[#DC2626] text-white'
                                                    : 'bg-gray-100 text-gray-700'
                                            }`}
                                        >
                                            Tolak Retur
                                        </button>
                                    </div>

                                    {decisionTab === 'approve' ? (
                                        <form
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                approveForm.post(
                                                    approve.url(
                                                        returnRequest.id,
                                                    ),
                                                    { preserveScroll: true },
                                                );
                                            }}
                                            className="flex flex-col gap-3"
                                        >
                                            <label className="flex cursor-pointer items-center gap-2 text-xs text-gray-700">
                                                <input
                                                    type="checkbox"
                                                    checked={
                                                        approveForm.data
                                                            .requires_return_shipment
                                                    }
                                                    onChange={(e) =>
                                                        approveForm.setData(
                                                            'requires_return_shipment',
                                                            e.target.checked,
                                                        )
                                                    }
                                                    className="h-4 w-4 cursor-pointer rounded border-gray-300 accent-[#7D3394]"
                                                />
                                                <span>
                                                    Pelanggan perlu mengirim
                                                    balik fisik barang
                                                </span>
                                            </label>

                                            {returnRequest.resolutionType ===
                                                'refund' && (
                                                <div className="flex flex-col gap-1">
                                                    <label
                                                        htmlFor="approve-refund-amount"
                                                        className="text-xs font-medium text-gray-700"
                                                    >
                                                        Nominal Refund Disetujui
                                                        (Rp)
                                                    </label>
                                                    <input
                                                        id="approve-refund-amount"
                                                        type="number"
                                                        min={0}
                                                        max={
                                                            returnRequest.order
                                                                .totalAmount
                                                        }
                                                        value={
                                                            approveForm.data
                                                                .refund_amount
                                                        }
                                                        onChange={(e) =>
                                                            approveForm.setData(
                                                                'refund_amount',
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                            )
                                                        }
                                                        className="h-10 rounded-xl border border-gray-200 px-3 text-sm tabular-nums focus:border-[#7D3394] focus:outline-none"
                                                    />
                                                    <InputError
                                                        message={
                                                            approveForm.errors
                                                                .refund_amount
                                                        }
                                                    />
                                                </div>
                                            )}

                                            <div className="flex flex-col gap-1">
                                                <label
                                                    htmlFor="approve-notes"
                                                    className="text-xs font-medium text-gray-700"
                                                >
                                                    Catatan untuk Pelanggan
                                                    (Opsional)
                                                </label>
                                                <textarea
                                                    id="approve-notes"
                                                    rows={2}
                                                    value={
                                                        approveForm.data
                                                            .admin_decision_notes
                                                    }
                                                    onChange={(e) =>
                                                        approveForm.setData(
                                                            'admin_decision_notes',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Instruksi pengiriman balik atau konfirmasi persetujuan..."
                                                    className="rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#7D3394] focus:outline-none"
                                                />
                                            </div>

                                            <button
                                                type="submit"
                                                disabled={
                                                    approveForm.processing
                                                }
                                                data-test="admin-approve-return-submit"
                                                className="inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#7D3394] text-sm font-bold text-white disabled:opacity-50"
                                            >
                                                <CheckCircle2 className="h-4 w-4" />
                                                <span>
                                                    {approveForm.processing
                                                        ? 'Menyimpan...'
                                                        : 'Setujui Pengajuan'}
                                                </span>
                                            </button>
                                        </form>
                                    ) : (
                                        <form
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                rejectForm.post(
                                                    reject.url(
                                                        returnRequest.id,
                                                    ),
                                                    { preserveScroll: true },
                                                );
                                            }}
                                            className="flex flex-col gap-3"
                                        >
                                            <div className="flex flex-col gap-1">
                                                <label
                                                    htmlFor="reject-notes"
                                                    className="text-xs font-medium text-gray-700"
                                                >
                                                    Alasan Penolakan (Wajib)
                                                </label>
                                                <textarea
                                                    id="reject-notes"
                                                    rows={3}
                                                    required
                                                    value={
                                                        rejectForm.data
                                                            .admin_decision_notes
                                                    }
                                                    onChange={(e) =>
                                                        rejectForm.setData(
                                                            'admin_decision_notes',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Jelaskan alasan penolakan klaim retur secara sopan dan jelas..."
                                                    className="rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#7D3394] focus:outline-none"
                                                />
                                                <InputError
                                                    message={
                                                        rejectForm.errors
                                                            .admin_decision_notes
                                                    }
                                                />
                                            </div>

                                            <button
                                                type="submit"
                                                disabled={rejectForm.processing}
                                                data-test="admin-reject-return-submit"
                                                className="inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#DC2626] text-sm font-bold text-white disabled:opacity-50"
                                            >
                                                <XCircle className="h-4 w-4" />
                                                <span>
                                                    {rejectForm.processing
                                                        ? 'Menyimpan...'
                                                        : 'Tolak Pengajuan'}
                                                </span>
                                            </button>
                                        </form>
                                    )}
                                </div>
                            )}

                            {returnRequest.actions.canResolve && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        resolveForm.post(
                                            resolve.url(returnRequest.id),
                                            { preserveScroll: true },
                                        );
                                    }}
                                    className="flex flex-col gap-3 border-t border-gray-100 pt-4"
                                >
                                    {returnRequest.resolutionType ===
                                    'refund' ? (
                                        <div className="flex flex-col gap-1">
                                            <label
                                                htmlFor="resolve-refund-amount"
                                                className="text-xs font-medium text-gray-700"
                                            >
                                                Nominal Dana Dikembalikan (Rp)
                                            </label>
                                            <input
                                                id="resolve-refund-amount"
                                                type="number"
                                                min={1}
                                                max={
                                                    returnRequest.order
                                                        .totalAmount
                                                }
                                                required
                                                value={
                                                    resolveForm.data
                                                        .refund_amount
                                                }
                                                onChange={(e) =>
                                                    resolveForm.setData(
                                                        'refund_amount',
                                                        Number(e.target.value),
                                                    )
                                                }
                                                className="h-10 rounded-xl border border-gray-200 px-3 text-sm tabular-nums focus:border-[#7D3394] focus:outline-none"
                                            />
                                            <InputError
                                                message={
                                                    resolveForm.errors
                                                        .refund_amount
                                                }
                                            />
                                        </div>
                                    ) : (
                                        <>
                                            <div className="flex flex-col gap-1">
                                                <label
                                                    htmlFor="exchange-courier"
                                                    className="text-xs font-medium text-gray-700"
                                                >
                                                    Ekspedisi Pengiriman
                                                    Pengganti
                                                </label>
                                                <input
                                                    id="exchange-courier"
                                                    type="text"
                                                    required
                                                    value={
                                                        resolveForm.data
                                                            .exchange_courier_name
                                                    }
                                                    onChange={(e) =>
                                                        resolveForm.setData(
                                                            'exchange_courier_name',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Contoh: Paxel, GoSend"
                                                    className="h-10 rounded-xl border border-gray-200 px-3 text-sm focus:border-[#7D3394] focus:outline-none"
                                                />
                                                <InputError
                                                    message={
                                                        resolveForm.errors
                                                            .exchange_courier_name
                                                    }
                                                />
                                            </div>
                                            <div className="flex flex-col gap-1">
                                                <label
                                                    htmlFor="exchange-awb"
                                                    className="text-xs font-medium text-gray-700"
                                                >
                                                    Nomor Resi Barang Pengganti
                                                </label>
                                                <input
                                                    id="exchange-awb"
                                                    type="text"
                                                    required
                                                    value={
                                                        resolveForm.data
                                                            .exchange_tracking_number
                                                    }
                                                    onChange={(e) =>
                                                        resolveForm.setData(
                                                            'exchange_tracking_number',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Contoh: PXL-EXCH-001"
                                                    className="h-10 rounded-xl border border-gray-200 px-3 text-sm focus:border-[#7D3394] focus:outline-none"
                                                />
                                            </div>
                                        </>
                                    )}

                                    <button
                                        type="submit"
                                        disabled={resolveForm.processing}
                                        data-test="admin-resolve-return-submit"
                                        className="inline-flex h-10 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 text-sm font-bold text-white disabled:opacity-50"
                                    >
                                        <PackageCheck className="h-4 w-4" />
                                        <span>
                                            {resolveForm.processing
                                                ? 'Memproses...'
                                                : returnRequest.resolutionType ===
                                                    'refund'
                                                  ? 'Selesaikan Pengembalian Dana'
                                                  : 'Kirim Barang Pengganti'}
                                        </span>
                                    </button>
                                </form>
                            )}

                            {returnRequest.actions.canClose && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        closeForm.post(
                                            close.url(returnRequest.id),
                                            { preserveScroll: true },
                                        );
                                    }}
                                    className="border-t border-gray-100 pt-4"
                                >
                                    <button
                                        type="submit"
                                        disabled={closeForm.processing}
                                        data-test="admin-close-return-submit"
                                        className="inline-flex h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gray-100 text-sm font-semibold text-gray-800 disabled:opacity-50"
                                    >
                                        <span>Tutup Kasus Retur</span>
                                    </button>
                                </form>
                            )}

                            {!returnRequest.actions.canApprove &&
                                !returnRequest.actions.canResolve &&
                                !returnRequest.actions.canClose && (
                                    <p className="border-t border-gray-100 pt-3 text-xs text-gray-500">
                                        {returnRequest.status === 'approved' &&
                                        returnRequest.requiresReturnShipment
                                            ? 'Menunggu pembeli mengirimkan balik barang dan menginput nomor resi.'
                                            : `Pengajuan retur ini berstatus ${returnRequest.statusLabel} dan tidak memerlukan tindakan lanjutan.`}
                                    </p>
                                )}
                        </section>
                    </div>
                </div>
            </div>
        </>
    );
}

AdminReturnShow.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pengembalian Barang (Retur)', href: index() },
        { title: 'Detail Retur', href: '#' },
    ],
};
