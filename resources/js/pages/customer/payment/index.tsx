import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Banknote,
    CheckCircle2,
    Clock,
    Copy,
    CreditCard,
    Home,
    Loader2,
    RefreshCw,
    ShoppingBag,
    SlidersHorizontal,
    XCircle,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { PaymentIframeModal } from '@/components/payment/payment-iframe-modal';
import { HomeLayout } from '@/layouts/home-layout';
import { openPaymentPopup, resolvePopupMode } from '@/lib/payment-popup';
import { home } from '@/routes';
import {
    retry as retryPayment,
    simulate as simulatePayment,
    sync as syncPayment,
} from '@/routes/checkout/payment';
import { index as customerOrdersIndex } from '@/routes/customer/orders';
import type {
    PaymentChannelOption,
    PaymentDisplayMode,
    PaymentGatewayConfig,
} from '../checkout/types';

interface PaymentOrderItem {
    id: number;
    productName: string;
    unitLabel: string;
    price: number;
    quantity: number;
    subtotal: number;
}

interface PaymentPageProps {
    order: {
        id: number;
        orderNumber: string;
        status:
            | 'pending_payment'
            | 'processing'
            | 'shipped'
            | 'completed'
            | 'cancelled';
        statusLabel: string;
        paymentMethod: string;
        paymentChannel: string;
        paymentStatus: string;
        paymentDueAt: string | null;
        paymentDueAtLabel: string;
        secondsRemaining: number;
        paidAtLabel: string;
        cancellationReason: string | null;
        subtotal: number;
        shippingFee: number;
        discountAmount: number;
        serviceFee: number;
        totalAmount: number;
        shippingCourier: string;
        items: PaymentOrderItem[];
    };
    payment: {
        provider: string;
        displayMode: PaymentDisplayMode;
        providerOrderId: string | null;
        clientToken: string | null;
        redirectUrl: string | null;
        attemptStatus: string | null;
        failureReason: string | null;
        canPay: boolean;
        canRetry: boolean;
        canSyncStatus: boolean;
        selectedChannelCode?: string | null;
        canSimulate: boolean;
    };
    paymentGateway: PaymentGatewayConfig;
    paymentChannels?: PaymentChannelOption[];
    autoOpenPayment?: boolean;
}

export default function PaymentPage({
    order,
    payment,
    paymentGateway,
    paymentChannels = [],
    autoOpenPayment = false,
}: PaymentPageProps) {
    const { errors } = usePage().props as unknown as {
        errors?: Record<string, string>;
    };

    const computeRemaining = () => {
        if (order.paymentDueAt) {
            const dueMs = Date.parse(order.paymentDueAt);

            if (!Number.isNaN(dueMs)) {
                return Math.max(0, Math.floor((dueMs - Date.now()) / 1000));
            }
        }

        return Math.max(0, order.secondsRemaining);
    };

    const [secondsLeft, setSecondsLeft] = useState(computeRemaining);
    const [copiedText, setCopiedText] = useState<string | null>(null);
    const [isOpeningPayment, setIsOpeningPayment] = useState(false);
    const [isSyncing, setIsSyncing] = useState(false);
    const [isRetrying, setIsRetrying] = useState(false);
    const [simulatingOutcome, setSimulatingOutcome] = useState<string | null>(
        null,
    );
    const [inlineNotice, setInlineNotice] = useState<string | null>(null);
    const [isIframeModalOpen, setIsIframeModalOpen] = useState(false);
    const [isChannelPickerOpen, setIsChannelPickerOpen] = useState(false);
    const [switchingChannelCode, setSwitchingChannelCode] = useState<
        string | null
    >(null);
    const autoOpenedOrderRef = useRef<string | null>(null);

    useEffect(() => {
        setSecondsLeft(computeRemaining());
    }, [order.paymentDueAt, order.secondsRemaining]);

    useEffect(() => {
        const autoOpenKey = `${order.id}:${payment.providerOrderId ?? ''}`;

        if (
            autoOpenPayment &&
            order.status === 'pending_payment' &&
            payment.canPay &&
            payment.displayMode === 'popup' &&
            resolvePopupMode(payment.provider) === 'iframe' &&
            payment.redirectUrl &&
            autoOpenedOrderRef.current !== autoOpenKey
        ) {
            autoOpenedOrderRef.current = autoOpenKey;
            setIsIframeModalOpen(true);

            if (typeof window !== 'undefined') {
                const currentUrl = new URL(window.location.href);

                if (currentUrl.searchParams.has('pay')) {
                    currentUrl.searchParams.delete('pay');
                    window.history.replaceState(
                        window.history.state,
                        '',
                        currentUrl.toString(),
                    );
                }
            }
        }
    }, [
        autoOpenPayment,
        order.id,
        order.status,
        payment.canPay,
        payment.displayMode,
        payment.provider,
        payment.providerOrderId,
        payment.redirectUrl,
    ]);

    useEffect(() => {
        if (order.status !== 'pending_payment' || !order.paymentDueAt) {
            return;
        }

        const timer = window.setInterval(() => {
            setSecondsLeft(computeRemaining());
        }, 1000);

        return () => window.clearInterval(timer);
    }, [order.status, order.paymentDueAt, order.secondsRemaining]);

    const formatCountdown = (secs: number) => {
        const hrs = Math.floor(secs / 3600)
            .toString()
            .padStart(2, '0');
        const mins = Math.floor((secs % 3600) / 60)
            .toString()
            .padStart(2, '0');
        const remSecs = (secs % 60).toString().padStart(2, '0');

        return `${hrs}:${mins}:${remSecs}`;
    };

    const formatRupiah = (val: number) => 'Rp' + val.toLocaleString('id-ID');

    const handleCopy = (text: string, label: string) => {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            void navigator.clipboard.writeText(text);
            setCopiedText(label);
            setTimeout(() => setCopiedText(null), 2000);
        }
    };

    const handleSyncStatus = () => {
        if (isSyncing) {
            return;
        }

        setIsSyncing(true);
        setInlineNotice(null);
        router.post(
            syncPayment.url(order.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setIsSyncing(false),
            },
        );
    };

    const handleRetryPayment = () => {
        if (isRetrying) {
            return;
        }

        setIsRetrying(true);
        setInlineNotice(null);
        router.post(
            retryPayment.url(order.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setIsRetrying(false),
            },
        );
    };

    const handleSwitchChannel = (channelCode: string) => {
        if (
            switchingChannelCode !== null ||
            channelCode === payment.selectedChannelCode
        ) {
            setIsChannelPickerOpen(false);

            return;
        }

        setSwitchingChannelCode(channelCode);
        setInlineNotice(null);
        router.post(
            retryPayment.url(order.id),
            { payment_channel: channelCode },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSwitchingChannelCode(null);
                    setIsChannelPickerOpen(false);
                },
            },
        );
    };

    const handleSimulatePayment = (outcome: 'paid' | 'failed' | 'expired') => {
        if (simulatingOutcome !== null) {
            return;
        }

        setSimulatingOutcome(outcome);
        setInlineNotice(null);
        router.post(
            simulatePayment.url(order.id),
            { outcome },
            {
                preserveScroll: true,
                onFinish: () => setSimulatingOutcome(null),
            },
        );
    };

    const handleIframeModalOpenChange = (nextOpen: boolean) => {
        setIsIframeModalOpen(nextOpen);

        if (!nextOpen && order.status === 'pending_payment' && payment.canSyncStatus) {
            setInlineNotice(
                'Jendela pembayaran ditutup. Memeriksa status terbaru pesanan Anda...',
            );
            handleSyncStatus();
        }
    };

    const handleOpenPayment = async () => {
        if (payment.displayMode === 'redirect' && payment.redirectUrl) {
            window.location.href = payment.redirectUrl;

            return;
        }

        if (
            resolvePopupMode(payment.provider) === 'iframe' &&
            payment.redirectUrl
        ) {
            setInlineNotice(null);
            setIsIframeModalOpen(true);

            return;
        }

        if (!payment.clientToken && !payment.redirectUrl) {
            return;
        }

        setIsOpeningPayment(true);
        setInlineNotice(null);

        const result = await openPaymentPopup({
            provider: payment.provider,
            clientToken: payment.clientToken,
            redirectUrl: payment.redirectUrl,
            scriptUrl: paymentGateway.scriptUrl,
            clientKey: paymentGateway.clientKey,
            callbacks: {
                onOpened: () => {
                    setIsOpeningPayment(false);
                },
                onSuccess: () => {
                    setIsOpeningPayment(false);
                    setInlineNotice(
                        'Pembayaran diterima. Sedang memverifikasi status pesanan Anda...',
                    );
                    handleSyncStatus();
                },
                onPending: () => {
                    setIsOpeningPayment(false);
                    setInlineNotice(
                        'Instruksi pembayaran sudah dibuat. Segera selesaikan pembayaran lalu klik Cek Status Pembayaran jika diperlukan.',
                    );
                    handleSyncStatus();
                },
                onError: () => {
                    setIsOpeningPayment(false);
                    setInlineNotice(
                        'Pembayaran belum berhasil diproses. Anda dapat mencoba lagi atau memeriksa status pembayaran.',
                    );
                },
                onClose: () => {
                    setIsOpeningPayment(false);
                    setInlineNotice(
                        'Jendela pembayaran ditutup. Pesanan Anda tetap aman tersimpan dan dapat dilanjutkan kapan saja sebelum batas waktu berakhir.',
                    );
                },
            },
        });

        if (!result.opened) {
            setIsOpeningPayment(false);
            setInlineNotice(
                'Jendela pembayaran belum dapat dimuat karena koneksi lambat. Silakan klik Bayar Sekarang kembali beberapa saat lagi.',
            );

            return;
        }

        if (!result.managesLifecycle) {
            setIsOpeningPayment(false);
        }
    };

    const isCompletedOrProcessing =
        order.status === 'processing' ||
        order.status === 'shipped' ||
        order.status === 'completed';
    const isCancelled = order.status === 'cancelled';
    const isPending = order.status === 'pending_payment';
    const errorMessage = errors?.payment ?? null;

    return (
        <HomeLayout>
            <Head title={`Pembayaran ${order.orderNumber}`}>
                <meta
                    name="description"
                    content="Selesaikan pembayaran pesanan Kossuma Bogor."
                />
            </Head>

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href={customerOrdersIndex()}
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-gray-200 bg-white px-3.5 py-1.5 text-xs font-bold text-[#7D3394]"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Lihat Pesanan Saya</span>
                    </Link>

                    {!paymentGateway.isProduction &&
                        order.paymentMethod === 'online' && (
                            <span className="rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">
                                {paymentGateway.isSimulated
                                    ? 'Mode Simulasi Lokal'
                                    : 'Mode Uji Coba Sandbox'}
                            </span>
                        )}
                </div>

                {errorMessage && (
                    <div
                        data-test="payment-error-banner"
                        className="flex items-start gap-2.5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5 text-xs text-[#DC2626] sm:text-sm"
                    >
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>{errorMessage}</span>
                    </div>
                )}

                {inlineNotice && (
                    <div
                        data-test="payment-inline-notice"
                        className="flex items-start gap-2.5 rounded-2xl border border-[#E2C9EB] bg-[#F0E6F5]/60 px-4 py-3.5 text-xs text-[#632676] sm:text-sm"
                    >
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-[#7D3394]" />
                        <span>{inlineNotice}</span>
                    </div>
                )}

                {isCompletedOrProcessing && (
                    <section
                        data-test="payment-success-card"
                        className="flex flex-col items-center gap-5 rounded-2xl border border-gray-100 bg-white p-6 text-center shadow-xs sm:p-8"
                    >
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 text-[#059669]">
                            <CheckCircle2 className="h-10 w-10" />
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <h1 className="text-xl font-extrabold text-gray-900 sm:text-2xl">
                                {order.paymentMethod === 'cod'
                                    ? 'Pesanan COD Berhasil Dibuat!'
                                    : 'Pembayaran Berhasil!'}
                            </h1>
                            <p className="max-w-md text-sm text-gray-600">
                                {order.paymentMethod === 'cod'
                                    ? `Pesanan ${order.orderNumber} sudah diterima oleh tim Kossuma Bogor. Siapkan uang tunai sesuai total tagihan saat kurir tiba.`
                                    : `Terima kasih telah berbelanja di Kossuma Bogor. Pembayaran untuk pesanan ${order.orderNumber} sudah terverifikasi dan segera diproses.`}
                            </p>
                        </div>

                        <div className="flex w-full max-w-md flex-col gap-2 border-t border-gray-100 pt-4 text-xs sm:text-sm">
                            <div className="flex justify-between gap-4">
                                <span className="text-gray-500">
                                    Nomor Pesanan
                                </span>
                                <span className="font-bold text-gray-900 tabular-nums">
                                    {order.orderNumber}
                                </span>
                            </div>
                            <div className="flex justify-between gap-4">
                                <span className="text-gray-500">
                                    Metode Pembayaran
                                </span>
                                <span className="font-semibold text-gray-900">
                                    {order.paymentChannel}
                                </span>
                            </div>
                            {order.paidAtLabel && (
                                <div className="flex justify-between gap-4">
                                    <span className="text-gray-500">
                                        Waktu Pembayaran
                                    </span>
                                    <span className="font-medium text-gray-900">
                                        {order.paidAtLabel}
                                    </span>
                                </div>
                            )}
                            <div className="flex justify-between gap-4">
                                <span className="text-gray-500">
                                    Total Tagihan
                                </span>
                                <span className="font-extrabold text-[#DC2626] tabular-nums">
                                    {formatRupiah(order.totalAmount)}
                                </span>
                            </div>
                            <div className="flex justify-between gap-4">
                                <span className="text-gray-500">Status</span>
                                <span className="font-bold text-[#059669]">
                                    {order.paymentMethod === 'cod'
                                        ? `${order.statusLabel} (Bayar di Tempat)`
                                        : `Lunas • ${order.statusLabel}`}
                                </span>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-center gap-3 pt-2">
                            <Link
                                href={customerOrdersIndex()}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-5 py-3 text-sm font-bold text-white"
                            >
                                <ShoppingBag className="h-4 w-4" />
                                <span>Lihat Pesanan Saya</span>
                            </Link>
                            <Link
                                href={home()}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gray-100 px-5 py-3 text-sm font-semibold text-gray-700"
                            >
                                <Home className="h-4 w-4" />
                                <span>Kembali ke Beranda</span>
                            </Link>
                        </div>
                    </section>
                )}

                {isCancelled && (
                    <section
                        data-test="payment-cancelled-card"
                        className="flex flex-col items-center gap-5 rounded-2xl border border-gray-100 bg-white p-6 text-center shadow-xs sm:p-8"
                    >
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-red-50 text-[#DC2626]">
                            <XCircle className="h-10 w-10" />
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <h1 className="text-xl font-extrabold text-gray-900 sm:text-2xl">
                                Pembayaran Tidak Dilanjutkan
                            </h1>
                            <p className="max-w-md text-sm text-gray-600">
                                Pesanan{' '}
                                <strong className="text-gray-900">
                                    {order.orderNumber}
                                </strong>{' '}
                                telah dibatalkan.{' '}
                                {order.cancellationReason
                                    ? order.cancellationReason
                                    : 'Stok produk telah dikembalikan secara otomatis.'}
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center justify-center gap-3">
                            <Link
                                href={customerOrdersIndex()}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-5 py-3 text-sm font-bold text-white"
                            >
                                <span>Lihat Pesanan Saya</span>
                            </Link>
                            <Link
                                href={home()}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gray-100 px-5 py-3 text-sm font-semibold text-gray-700"
                            >
                                <Home className="h-4 w-4" />
                                <span>Kembali ke Beranda</span>
                            </Link>
                        </div>
                    </section>
                )}

                {isPending && (
                    <>
                        <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-4">
                                <div className="flex flex-col gap-0.5">
                                    <span className="text-xs text-gray-500">
                                        Nomor Pesanan
                                    </span>
                                    <span className="text-sm font-bold text-gray-900 tabular-nums">
                                        {order.orderNumber}
                                    </span>
                                </div>

                                {order.paymentDueAt && (
                                    <div className="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-800">
                                        <Clock className="h-4 w-4 shrink-0" />
                                        <span>
                                            {secondsLeft > 0
                                                ? `Selesaikan dalam ${formatCountdown(secondsLeft)}`
                                                : 'Batas waktu hampir habis'}
                                        </span>
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-col gap-0.5">
                                    <span className="text-xs text-gray-500">
                                        Total Tagihan
                                    </span>
                                    <span className="text-2xl font-extrabold text-[#DC2626] tabular-nums sm:text-3xl">
                                        {formatRupiah(order.totalAmount)}
                                    </span>
                                    {order.paymentDueAtLabel && (
                                        <span className="text-xs text-gray-500">
                                            Bayar sebelum{' '}
                                            {order.paymentDueAtLabel}
                                        </span>
                                    )}
                                </div>

                                <button
                                    type="button"
                                    onClick={() =>
                                        handleCopy(
                                            String(order.totalAmount),
                                            'nominal',
                                        )
                                    }
                                    className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-gray-200 px-3.5 py-2 text-xs font-bold text-gray-700"
                                >
                                    <Copy className="h-3.5 w-3.5" />
                                    <span>
                                        {copiedText === 'nominal'
                                            ? 'Nominal Tersalin'
                                            : 'Salin Nominal'}
                                    </span>
                                </button>
                            </div>
                        </section>

                        <section className="flex flex-col gap-5 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <div className="flex items-center gap-2.5 border-b border-gray-100 pb-3.5">
                                {order.paymentMethod === 'cod' ? (
                                    <Banknote className="h-5 w-5 text-[#7D3394]" />
                                ) : (
                                    <CreditCard className="h-5 w-5 text-[#7D3394]" />
                                )}
                                <div className="flex flex-col">
                                    <h1 className="text-base font-extrabold text-gray-900 sm:text-lg">
                                        {order.paymentChannel}
                                    </h1>
                                    <span className="text-xs text-gray-500">
                                        {payment.canSimulate
                                            ? 'Pilih hasil simulasi di bawah untuk menguji pembaruan status pesanan dan stok secara langsung'
                                            : order.paymentStatus === 'pending'
                                              ? 'Menunggu pembayaran diselesaikan pada kanal yang Anda pilih'
                                              : 'Pilih QRIS, Virtual Account Bank, e-Wallet, atau metode lain di halaman pembayaran'}
                                    </span>
                                </div>
                            </div>

                            {payment.canSimulate ? (
                                <div className="flex flex-col gap-3">
                                    <button
                                        type="button"
                                        disabled={simulatingOutcome !== null}
                                        data-test="simulate-payment-paid-button"
                                        onClick={() =>
                                            handleSimulatePayment('paid')
                                        }
                                        className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#7D3394] px-6 py-3.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {simulatingOutcome === 'paid' ? (
                                            <Loader2 className="h-4 w-4 animate-spin" />
                                        ) : (
                                            <CheckCircle2 className="h-4 w-4" />
                                        )}
                                        <span>
                                            {simulatingOutcome === 'paid'
                                                ? 'Memproses Simulasi...'
                                                : 'Simulasikan Pembayaran Berhasil'}
                                        </span>
                                    </button>

                                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        <button
                                            type="button"
                                            disabled={
                                                simulatingOutcome !== null
                                            }
                                            data-test="simulate-payment-failed-button"
                                            onClick={() =>
                                                handleSimulatePayment('failed')
                                            }
                                            className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-gray-100 px-4 py-3 text-xs font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
                                        >
                                            <XCircle className="h-4 w-4 text-[#DC2626]" />
                                            <span>
                                                Simulasikan Pembayaran Gagal
                                            </span>
                                        </button>

                                        <button
                                            type="button"
                                            disabled={
                                                simulatingOutcome !== null
                                            }
                                            data-test="simulate-payment-expired-button"
                                            onClick={() =>
                                                handleSimulatePayment('expired')
                                            }
                                            className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-gray-100 px-4 py-3 text-xs font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
                                        >
                                            <Clock className="h-4 w-4 text-amber-600" />
                                            <span>
                                                Simulasikan Pembayaran Kedaluwarsa
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            ) : payment.canPay &&
                              (payment.clientToken || payment.redirectUrl) ? (
                                <div className="flex flex-col gap-3">
                                    {payment.displayMode === 'redirect' &&
                                    payment.redirectUrl ? (
                                        <a
                                            href={payment.redirectUrl}
                                            data-test="open-payment-button"
                                            className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#7D3394] px-6 py-3.5 text-sm font-bold text-white"
                                        >
                                            <CreditCard className="h-4 w-4" />
                                            <span>Bayar Sekarang</span>
                                        </a>
                                    ) : (
                                        <button
                                            type="button"
                                            disabled={isOpeningPayment}
                                            data-test="open-payment-button"
                                            onClick={handleOpenPayment}
                                            className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#7D3394] px-6 py-3.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            {isOpeningPayment ? (
                                                <Loader2 className="h-4 w-4 animate-spin" />
                                            ) : (
                                                <CreditCard className="h-4 w-4" />
                                            )}
                                            <span>
                                                {isOpeningPayment
                                                    ? 'Membuka Jendela Pembayaran...'
                                                    : 'Bayar Sekarang'}
                                            </span>
                                        </button>
                                    )}

                                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        {payment.canSyncStatus && (
                                            <button
                                                type="button"
                                                disabled={isSyncing}
                                                data-test="sync-payment-status-button"
                                                onClick={handleSyncStatus}
                                                className={`inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-gray-100 px-4 py-3 text-xs font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm ${
                                                    paymentChannels.length <= 1
                                                        ? 'sm:col-span-2'
                                                        : ''
                                                }`}
                                            >
                                                <RefreshCw
                                                    className={`h-4 w-4 ${isSyncing ? 'animate-spin' : ''}`}
                                                />
                                                <span>
                                                    {isSyncing
                                                        ? 'Memeriksa Status...'
                                                        : 'Cek Status Pembayaran'}
                                                </span>
                                            </button>
                                        )}

                                        {paymentChannels.length > 1 && (
                                            <button
                                                type="button"
                                                disabled={
                                                    switchingChannelCode !==
                                                    null
                                                }
                                                data-test="toggle-switch-payment-channel"
                                                onClick={() =>
                                                    setIsChannelPickerOpen(
                                                        (prev) => !prev,
                                                    )
                                                }
                                                className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm"
                                            >
                                                <SlidersHorizontal className="h-4 w-4 text-[#7D3394]" />
                                                <span>
                                                    {isChannelPickerOpen
                                                        ? 'Tutup Pilihan Metode'
                                                        : 'Ganti Metode Pembayaran'}
                                                </span>
                                            </button>
                                        )}
                                    </div>

                                    {isChannelPickerOpen &&
                                        paymentChannels.length > 1 && (
                                            <div
                                                data-test="switch-payment-channel-panel"
                                                className="flex flex-col gap-3 border-t border-gray-100 pt-4"
                                            >
                                                <span className="text-xs font-semibold text-gray-600">
                                                    Pilih metode pembayaran baru
                                                    untuk pesanan ini:
                                                </span>
                                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                                    {paymentChannels.map(
                                                        (channel) => {
                                                            const isCurrent =
                                                                channel.code ===
                                                                payment.selectedChannelCode;
                                                            const isSwitchingThis =
                                                                switchingChannelCode ===
                                                                channel.code;

                                                            return (
                                                                <button
                                                                    key={
                                                                        channel.code
                                                                    }
                                                                    type="button"
                                                                    disabled={
                                                                        switchingChannelCode !==
                                                                        null
                                                                    }
                                                                    data-test={`switch-channel-${channel.code}`}
                                                                    onClick={() =>
                                                                        handleSwitchChannel(
                                                                            channel.code,
                                                                        )
                                                                    }
                                                                    className={`inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold disabled:cursor-not-allowed disabled:opacity-60 ${
                                                                        isCurrent
                                                                            ? 'border-[#7D3394] bg-[#F0E6F5] text-[#7D3394]'
                                                                            : 'border-gray-200 bg-white text-gray-800'
                                                                    }`}
                                                                >
                                                                    {isSwitchingThis && (
                                                                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                                                    )}
                                                                    <span className="truncate">
                                                                        {
                                                                            channel.label
                                                                        }
                                                                    </span>
                                                                </button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                </div>
                            ) : payment.canRetry ? (
                                <div className="flex flex-col gap-3">
                                    <p className="text-sm text-gray-600">
                                        {payment.failureReason ??
                                            'Sesi pembayaran belum siap atau koneksi sempat terputus. Pesanan Anda tetap tersimpan dan tidak akan terduplikasi.'}
                                    </p>
                                    <div className="flex flex-wrap gap-2.5">
                                        <button
                                            type="button"
                                            disabled={isRetrying}
                                            data-test="retry-payment-button"
                                            onClick={handleRetryPayment}
                                            className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#7D3394] px-5 py-3 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            {isRetrying ? (
                                                <Loader2 className="h-4 w-4 animate-spin" />
                                            ) : (
                                                <RefreshCw className="h-4 w-4" />
                                            )}
                                            <span>
                                                {isRetrying
                                                    ? 'Menyiapkan Pembayaran...'
                                                    : 'Coba Muat Ulang Pembayaran'}
                                            </span>
                                        </button>

                                        {payment.canSyncStatus && (
                                            <button
                                                type="button"
                                                disabled={isSyncing}
                                                onClick={handleSyncStatus}
                                                className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-gray-100 px-4 py-3 text-sm font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                <span>
                                                    Cek Status Pembayaran
                                                </span>
                                            </button>
                                        )}

                                        {paymentChannels.length > 1 && (
                                            <button
                                                type="button"
                                                disabled={
                                                    switchingChannelCode !==
                                                    null
                                                }
                                                data-test="toggle-switch-payment-channel"
                                                onClick={() =>
                                                    setIsChannelPickerOpen(
                                                        (prev) => !prev,
                                                    )
                                                }
                                                className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                <SlidersHorizontal className="h-4 w-4 text-[#7D3394]" />
                                                <span>
                                                    {isChannelPickerOpen
                                                        ? 'Tutup Pilihan Metode'
                                                        : 'Ganti Metode Pembayaran'}
                                                </span>
                                            </button>
                                        )}
                                    </div>

                                    {isChannelPickerOpen &&
                                        paymentChannels.length > 1 && (
                                            <div
                                                data-test="switch-payment-channel-panel"
                                                className="flex flex-col gap-3 border-t border-gray-100 pt-4"
                                            >
                                                <span className="text-xs font-semibold text-gray-600">
                                                    Pilih metode pembayaran baru
                                                    untuk pesanan ini:
                                                </span>
                                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                                    {paymentChannels.map(
                                                        (channel) => {
                                                            const isCurrent =
                                                                channel.code ===
                                                                payment.selectedChannelCode;
                                                            const isSwitchingThis =
                                                                switchingChannelCode ===
                                                                channel.code;

                                                            return (
                                                                <button
                                                                    key={
                                                                        channel.code
                                                                    }
                                                                    type="button"
                                                                    disabled={
                                                                        switchingChannelCode !==
                                                                        null
                                                                    }
                                                                    data-test={`switch-channel-${channel.code}`}
                                                                    onClick={() =>
                                                                        handleSwitchChannel(
                                                                            channel.code,
                                                                        )
                                                                    }
                                                                    className={`inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2.5 text-xs font-semibold disabled:cursor-not-allowed disabled:opacity-60 ${
                                                                        isCurrent
                                                                            ? 'border-[#7D3394] bg-[#F0E6F5] text-[#7D3394]'
                                                                            : 'border-gray-200 bg-white text-gray-800'
                                                                    }`}
                                                                >
                                                                    {isSwitchingThis && (
                                                                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                                                    )}
                                                                    <span className="truncate">
                                                                        {
                                                                            channel.label
                                                                        }
                                                                    </span>
                                                                </button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                </div>
                            ) : (
                                <p className="text-sm text-gray-600">
                                    Menunggu pembaruan status pembayaran. Anda
                                    dapat menutup halaman ini dan melanjutkannya
                                    kapan saja dari menu Pesanan Saya.
                                </p>
                            )}

                            <p className="border-t border-gray-100 pt-3 text-xs leading-relaxed text-gray-500">
                                Jika Anda sudah membayar lewat m-Banking atau
                                e-Wallet lalu menutup browser, status pesanan
                                akan diperbarui otomatis oleh sistem Kossuma
                                Bogor.
                            </p>
                        </section>
                    </>
                )}

                {/* Ringkasan Item Pesanan */}
                <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                    <h2 className="text-base font-bold text-gray-900">
                        Ringkasan Pesanan
                    </h2>

                    <div className="flex flex-col gap-3 border-t border-gray-100 pt-3">
                        {order.items.map((item) => (
                            <div
                                key={item.id}
                                className="flex items-start justify-between gap-4 text-xs sm:text-sm"
                            >
                                <div className="flex flex-col gap-0.5">
                                    <span className="text-gray-900">
                                        {item.productName}
                                    </span>
                                    <span className="text-xs text-gray-500">
                                        {item.quantity} ×{' '}
                                        {formatRupiah(item.price)}
                                        {item.unitLabel
                                            ? ` • ${item.unitLabel}`
                                            : ''}
                                    </span>
                                </div>
                                <span className="shrink-0 font-semibold text-gray-900 tabular-nums">
                                    {formatRupiah(item.subtotal)}
                                </span>
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-col gap-2 border-t border-gray-100 pt-3 text-xs sm:text-sm">
                        <div className="flex justify-between text-gray-600">
                            <span>Subtotal Produk</span>
                            <span className="font-medium text-gray-900 tabular-nums">
                                {formatRupiah(order.subtotal)}
                            </span>
                        </div>
                        <div className="flex justify-between text-gray-600">
                            <span>Pengiriman ({order.shippingCourier})</span>
                            <span className="font-medium text-gray-900 tabular-nums">
                                {order.shippingFee === 0
                                    ? 'Gratis'
                                    : formatRupiah(order.shippingFee)}
                            </span>
                        </div>
                        {order.discountAmount > 0 && (
                            <div className="flex justify-between text-gray-600">
                                <span>Potongan Voucher</span>
                                <span className="font-semibold text-[#059669] tabular-nums">
                                    -{formatRupiah(order.discountAmount)}
                                </span>
                            </div>
                        )}
                        <div className="flex justify-between text-gray-600">
                            <span>Biaya Layanan</span>
                            <span className="font-medium text-gray-900 tabular-nums">
                                {formatRupiah(order.serviceFee)}
                            </span>
                        </div>
                        <div className="flex justify-between border-t border-gray-100 pt-2.5 text-sm font-extrabold sm:text-base">
                            <span className="text-gray-900">Total Tagihan</span>
                            <span className="text-[#DC2626] tabular-nums">
                                {formatRupiah(order.totalAmount)}
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            {payment.redirectUrl &&
                resolvePopupMode(payment.provider) === 'iframe' && (
                    <PaymentIframeModal
                        open={isIframeModalOpen}
                        onOpenChange={handleIframeModalOpenChange}
                        provider={payment.provider}
                        paymentUrl={payment.redirectUrl}
                        orderNumber={order.orderNumber}
                        channelLabel={order.paymentChannel}
                        countdownLabel={
                            order.paymentDueAt && secondsLeft > 0
                                ? formatCountdown(secondsLeft)
                                : null
                        }
                    />
                )}
        </HomeLayout>
    );
}
