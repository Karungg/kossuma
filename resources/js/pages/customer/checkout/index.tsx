import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Banknote,
    CheckCircle2,
    CreditCard,
    Landmark,
    Loader2,
    MapPin,
    Plus,
    QrCode,
    Receipt,
    ShieldCheck,
    ShoppingBag,
    Ticket,
    Truck,
    Wallet,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { HomeLayout } from '@/layouts/home-layout';
import { cart, home, login } from '@/routes';
import { store as checkoutStore } from '@/routes/checkout';
import { rates as calculateShippingRates } from '@/routes/checkout/shipping';
import { validate as validateVoucher } from '@/routes/checkout/vouchers';
import { index as customerSettingsIndex } from '@/routes/customer/settings';
import type {
    CheckoutAddress,
    CheckoutCalculation,
    CheckoutItem,
    PaymentChannelOption,
    PaymentGatewayConfig,
    PaymentMethodType,
    ShippingOption,
    VoucherOption,
} from './types';

interface CheckoutPageProps {
    addresses?: CheckoutAddress[];
    items?: CheckoutItem[];
    calculation?: CheckoutCalculation;
    shippingOptions?: ShippingOption[];
    vouchers?: VoucherOption[];
    serviceFee?: number;
    idempotencyKey?: string;
    paymentGateway?: PaymentGatewayConfig;
    paymentChannels?: PaymentChannelOption[];
}

function readXsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function calculateVoucherOptionDiscount(
    voucher: VoucherOption | null,
    itemsSubtotal: number,
    shippingFee: number,
): number {
    if (!voucher || itemsSubtotal < voucher.minPurchase) {
        return 0;
    }

    const targetAmount =
        voucher.targetType === 'shipping_cost' ? shippingFee : itemsSubtotal;

    if (targetAmount <= 0 || voucher.discountValue <= 0) {
        return 0;
    }

    if (voucher.discountType === 'percentage') {
        const raw = Math.floor(
            (targetAmount * Math.min(100, voucher.discountValue)) / 100,
        );
        const capped =
            voucher.maxDiscountAmount && voucher.maxDiscountAmount > 0
                ? Math.min(raw, voucher.maxDiscountAmount)
                : raw;

        return Math.min(targetAmount, Math.max(0, capped));
    }

    return Math.min(targetAmount, Math.max(0, voucher.discountValue));
}

export default function CheckoutPage({
    addresses = [],
    items = [],
    calculation: serverCalculation,
    shippingOptions = [],
    vouchers = [],
    serviceFee = 1000,
    idempotencyKey = '',
    paymentGateway = {
        driver: 'online',
        label: 'Pembayaran Online',
        displayMode: 'popup',
        configured: false,
        isProduction: false,
        isSimulated: false,
        clientKey: null,
        scriptUrl: null,
    },
    paymentChannels = [],
}: CheckoutPageProps) {
    const { auth } = usePage().props as unknown as {
        auth?: { user?: { name: string } | null };
    };
    const isAuthenticated = Boolean(auth?.user);
    const defaultAddress =
        addresses.find((address) => address.isDefault) ?? addresses[0] ?? null;

    const [selectedAddressId, setSelectedAddressId] = useState<string | null>(
        defaultAddress?.id ?? null,
    );
    const [isAddressListOpen, setIsAddressListOpen] = useState(false);
    const [shippingOptionsState, setShippingOptionsState] =
        useState<ShippingOption[]>(shippingOptions);
    const [isLoadingRates, setIsLoadingRates] = useState(false);
    const [shippingRateError, setShippingRateError] = useState<string | null>(
        null,
    );
    const [selectedShippingId, setSelectedShippingId] = useState(
        shippingOptions[0]?.id ?? 'pickup:store',
    );
    const [selectedVoucher, setSelectedVoucher] =
        useState<VoucherOption | null>(null);
    const [voucherCodeInput, setVoucherCodeInput] = useState('');
    const [voucherMessage, setVoucherMessage] = useState<{
        tone: 'success' | 'error';
        text: string;
    } | null>(null);
    const [isValidatingVoucher, setIsValidatingVoucher] = useState(false);
    const [paymentMethod, setPaymentMethod] = useState<PaymentMethodType>(
        paymentGateway.configured ? 'online' : 'cod',
    );
    const hasSpecificChannels =
        paymentGateway.configured &&
        !paymentGateway.isSimulated &&
        paymentChannels.length > 0;
    const defaultChannelCode = hasSpecificChannels
        ? (paymentChannels.find(
              (channel) => channel.group === 'virtual_account',
          )?.code ??
          paymentChannels[0]?.code ??
          null)
        : null;
    const [selectedChannelCode, setSelectedChannelCode] = useState<
        string | null
    >(defaultChannelCode);
    const [note, setNote] = useState('');
    const submitLockRef = useRef(false);
    const rateRequestIdRef = useRef(0);

    const form = useForm({
        idempotency_key: idempotencyKey,
        user_address_id: defaultAddress ? Number(defaultAddress.id) : null,
        shipping_method: shippingOptions[0]?.id ?? 'pickup:store',
        voucher_code: null as string | null,
        payment_method: (paymentGateway.configured
            ? 'online'
            : 'cod') as PaymentMethodType,
        payment_channel: defaultChannelCode as string | null,
        customer_note: '',
    });

    const qrisChannels = useMemo(
        () => paymentChannels.filter((channel) => channel.group === 'qris'),
        [paymentChannels],
    );
    const virtualAccountChannels = useMemo(
        () =>
            paymentChannels.filter(
                (channel) => channel.group === 'virtual_account',
            ),
        [paymentChannels],
    );
    const ewalletChannels = useMemo(
        () => paymentChannels.filter((channel) => channel.group === 'ewallet'),
        [paymentChannels],
    );

    const formatRupiah = (val: number) => 'Rp' + val.toLocaleString('id-ID');

    const selectedAddress =
        addresses.find((address) => address.id === selectedAddressId) ??
        defaultAddress;
    const selectedShipping =
        shippingOptionsState.find((option) => option.id === selectedShippingId) ??
        shippingOptionsState[0] ??
        null;

    const handleSelectAddress = async (addressId: string) => {
        setSelectedAddressId(addressId);
        setIsAddressListOpen(false);

        if (!isAuthenticated || items.length === 0) {
            return;
        }

        const currentRequestId = ++rateRequestIdRef.current;
        setIsLoadingRates(true);
        setShippingRateError(null);

        try {
            const response = await fetch(calculateShippingRates.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                body: JSON.stringify({
                    user_address_id: Number(addressId),
                }),
            });

            if (currentRequestId !== rateRequestIdRef.current) {
                return;
            }

            if (!response.ok) {
                setShippingRateError(
                    'Gagal memuat tarif pengiriman terbaru. Anda tetap dapat memilih Ambil Sendiri di Koperasi.',
                );
                return;
            }

            const payload = (await response.json()) as {
                shippingOptions?: ShippingOption[];
            };

            if (
                Array.isArray(payload.shippingOptions) &&
                payload.shippingOptions.length > 0
            ) {
                const nextOptions = payload.shippingOptions;
                setShippingOptionsState(nextOptions);
                setSelectedShippingId((prev) =>
                    nextOptions.some((option) => option.id === prev)
                        ? prev
                        : nextOptions[0].id,
                );
            }
        } catch {
            if (currentRequestId === rateRequestIdRef.current) {
                setShippingRateError(
                    'Koneksi terganggu saat menghitung ongkos kirim. Silakan coba lagi.',
                );
            }
        } finally {
            if (currentRequestId === rateRequestIdRef.current) {
                setIsLoadingRates(false);
            }
        }
    };

    const calculation = useMemo(() => {
        const itemsSubtotal = items.reduce(
            (sum, item) => sum + item.price * item.quantity,
            0,
        );
        const productDiscount = items.reduce(
            (sum, item) =>
                sum +
                (item.originalPrice && item.originalPrice > item.price
                    ? (item.originalPrice - item.price) * item.quantity
                    : 0),
            0,
        );
        const originalItemsTotal = itemsSubtotal + productDiscount;
        const shippingFee =
            items.length > 0 && selectedShipping ? selectedShipping.price : 0;

        const voucherDiscount = calculateVoucherOptionDiscount(
            selectedVoucher,
            itemsSubtotal,
            shippingFee,
        );

        const activeServiceFee = items.length > 0 ? serviceFee : 0;
        const grandTotal = Math.max(
            0,
            itemsSubtotal + shippingFee - voucherDiscount + activeServiceFee,
        );

        return {
            originalItemsTotal,
            productDiscount,
            itemsSubtotal,
            shippingFee,
            voucherDiscount,
            serviceFee: activeServiceFee,
            grandTotal,
        };
    }, [items, selectedShipping, selectedVoucher, serviceFee]);

    const handleApplyVoucherCode = async (
        event?: React.FormEvent<HTMLFormElement>,
    ) => {
        event?.preventDefault();

        const normalizedCode = voucherCodeInput.trim().toUpperCase();

        if (!normalizedCode) {
            setVoucherMessage({
                tone: 'error',
                text: 'Masukkan kode voucher terlebih dahulu.',
            });
            return;
        }

        if (!isAuthenticated) {
            setVoucherMessage({
                tone: 'error',
                text: 'Silakan masuk ke akun Anda terlebih dahulu untuk memakai kode voucher.',
            });
            return;
        }

        setIsValidatingVoucher(true);
        setVoucherMessage(null);

        try {
            const response = await fetch(validateVoucher.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                body: JSON.stringify({
                    voucher_code: normalizedCode,
                    shipping_method: selectedShipping?.id ?? 'pickup:store',
                    user_address_id: selectedAddress
                        ? Number(selectedAddress.id)
                        : null,
                }),
            });

            const payload = (await response.json()) as {
                voucher?: VoucherOption;
                discountAmount?: number;
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!response.ok || !payload.voucher) {
                const firstError =
                    payload.errors?.voucher_code?.[0] ??
                    payload.message ??
                    'Kode voucher tidak dapat digunakan.';
                setVoucherMessage({
                    tone: 'error',
                    text: firstError,
                });
                return;
            }

            setSelectedVoucher(payload.voucher);
            setVoucherCodeInput(payload.voucher.code);
            setVoucherMessage({
                tone: 'success',
                text: `Voucher ${payload.voucher.code} berhasil diterapkan.`,
            });
        } catch {
            setVoucherMessage({
                tone: 'error',
                text: 'Gagal memeriksa kode voucher. Coba lagi sebentar.',
            });
        } finally {
            setIsValidatingVoucher(false);
        }
    };

    const requiresAddress = selectedShipping
        ? selectedShipping.id !== 'pickup:store'
        : true;
    const hasBlockingStockIssue = Boolean(
        serverCalculation?.hasBlockingSelectionIssue ||
            items.some((item) => item.exceedsStock),
    );
    const canSubmit =
        isAuthenticated &&
        items.length > 0 &&
        Boolean(selectedShipping) &&
        !isLoadingRates &&
        !hasBlockingStockIssue &&
        (!requiresAddress || Boolean(selectedAddress)) &&
        (paymentMethod === 'cod' ||
            (paymentGateway.configured &&
                (!hasSpecificChannels || Boolean(selectedChannelCode)))) &&
        !form.processing;

    const formErrors = Object.values(form.errors).filter(
        (msg): msg is string => typeof msg === 'string' && msg.length > 0,
    );

    const handlePayNow = () => {
        if (!canSubmit || !selectedShipping || submitLockRef.current) {
            return;
        }

        submitLockRef.current = true;
        form.transform(() => ({
            idempotency_key: idempotencyKey,
            user_address_id: selectedAddress ? Number(selectedAddress.id) : null,
            shipping_method: selectedShipping.id,
            voucher_code:
                selectedVoucher &&
                calculation.itemsSubtotal >= selectedVoucher.minPurchase
                    ? selectedVoucher.code
                    : null,
            payment_method: paymentMethod,
            payment_channel:
                paymentMethod === 'online' && hasSpecificChannels
                    ? selectedChannelCode
                    : null,
            customer_note: note.trim(),
        }));

        form.post(checkoutStore.url(), {
            preserveScroll: true,
            onFinish: () => {
                submitLockRef.current = false;
            },
        });
    };

    return (
        <HomeLayout>
            <Head title="Checkout Pesanan">
                <meta
                    name="description"
                    content="Pilih alamat pengiriman, kurir, voucher, dan metode pembayaran untuk pesanan Kossuma Bogor."
                />
            </Head>
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-100 bg-white px-4 py-3">
                    <div className="flex min-w-0 items-center gap-3">
                        <Link
                            href={cart()}
                            className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            <span>Kembali ke Keranjang</span>
                        </Link>

                        <nav
                            aria-label="Breadcrumb"
                            className="hidden items-center gap-2 text-xs text-gray-500 md:flex"
                        >
                            <span className="text-gray-300">/</span>
                            <Link href={home()} className="cursor-pointer">
                                Beranda
                            </Link>
                            <span className="text-gray-300">/</span>
                            <Link href={cart()} className="cursor-pointer">
                                Keranjang
                            </Link>
                            <span className="text-gray-300">/</span>
                            <span className="font-semibold text-gray-900">
                                Checkout
                            </span>
                        </nav>
                    </div>
                </div>

                <h1 className="text-xl font-extrabold tracking-tight text-[#1F2937] sm:text-2xl">
                    Checkout Pesanan
                </h1>

                {formErrors.length > 0 && (
                    <div
                        data-test="checkout-error-alert"
                        className="flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm text-[#DC2626]"
                    >
                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" />
                        <div className="flex flex-col gap-1">
                            <span className="font-bold">
                                Pesanan belum dapat diproses
                            </span>
                            <ul className="list-disc space-y-0.5 pl-4 text-xs sm:text-sm">
                                {formErrors.map((message, index) => (
                                    <li key={index}>{message}</li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}

                {Boolean(serverCalculation?.priceChangedCount) && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800 sm:text-sm">
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                        <span>
                            Ada penyesuaian harga terbaru pada produk di
                            keranjang Anda. Total tagihan di bawah sudah
                            menggunakan harga terbaru.
                        </span>
                    </div>
                )}

                <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                    <div className="flex flex-col gap-5 lg:col-span-8">
                        {/* 1. Alamat Pengiriman */}
                        <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <MapPin className="h-5 w-5 text-[#7D3394]" />
                                    <h2 className="text-base font-bold text-gray-900">
                                        Alamat Pengiriman
                                    </h2>
                                </div>
                                <div className="flex items-center gap-2">
                                    {addresses.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setIsAddressListOpen(
                                                    (prev) => !prev,
                                                )
                                            }
                                            className="cursor-pointer rounded-lg bg-[#F0E6F5] px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                                        >
                                            {isAddressListOpen
                                                ? 'Tutup Pilihan'
                                                : 'Ganti Alamat'}
                                        </button>
                                    )}
                                    {isAuthenticated && (
                                        <Link
                                            href={customerSettingsIndex({
                                                query: { tab: 'addresses' },
                                            })}
                                            data-test="checkout-manage-addresses-link"
                                            className="cursor-pointer rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-semibold text-gray-700"
                                        >
                                            Kelola Alamat
                                        </Link>
                                    )}
                                </div>
                            </div>

                            {selectedAddress ? (
                                <div className="flex flex-col gap-1 border-t border-gray-100 pt-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-bold text-gray-900">
                                            {selectedAddress.recipientName}
                                        </span>
                                        <span className="text-xs text-gray-400">
                                            •
                                        </span>
                                        <span className="text-xs font-semibold text-[#7D3394]">
                                            {selectedAddress.label}
                                        </span>
                                        {selectedAddress.isDefault && (
                                            <span className="rounded bg-[#F0E6F5] px-2 py-0.5 text-[10px] font-bold text-[#7D3394]">
                                                Alamat Utama
                                            </span>
                                        )}
                                    </div>
                                    <span className="text-xs text-gray-600">
                                        {selectedAddress.phone}
                                    </span>
                                    <p className="pt-0.5 text-xs leading-relaxed text-gray-700 sm:text-sm">
                                        {selectedAddress.fullAddress},{' '}
                                        {selectedAddress.districtName},{' '}
                                        {selectedAddress.cityName},{' '}
                                        {selectedAddress.provinceName}
                                        {selectedAddress.postalCode
                                            ? ` ${selectedAddress.postalCode}`
                                            : ''}
                                    </p>
                                    {selectedAddress.courierNotes && (
                                        <span className="text-xs text-gray-500">
                                            Patokan:{' '}
                                            {selectedAddress.courierNotes}
                                        </span>
                                    )}
                                </div>
                            ) : (
                                <div className="flex flex-col items-start gap-3 border-t border-gray-100 pt-3">
                                    <p className="text-xs text-gray-600 sm:text-sm">
                                        {isAuthenticated
                                            ? 'Anda belum memiliki alamat pengiriman tersimpan. Tambahkan alamat terlebih dahulu di Pengaturan Akun, atau pilih Ambil Sendiri di Koperasi.'
                                            : 'Masuk ke akun Anda untuk memilih alamat pengiriman dan melanjutkan pesanan.'}
                                    </p>
                                    <Link
                                        href={
                                            isAuthenticated
                                                ? customerSettingsIndex({
                                                      query: {
                                                          tab: 'addresses',
                                                      },
                                                  })
                                                : login()
                                        }
                                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#7D3394] px-4 py-2 text-xs font-bold text-white"
                                    >
                                        <Plus className="h-3.5 w-3.5" />
                                        <span>
                                            {isAuthenticated
                                                ? 'Tambah Alamat Pengiriman'
                                                : 'Masuk Sekarang'}
                                        </span>
                                    </Link>
                                </div>
                            )}

                            {isAddressListOpen && addresses.length > 1 && (
                                <div className="flex flex-col gap-2 border-t border-gray-100 pt-3">
                                    <span className="text-xs font-semibold text-gray-600">
                                        Pilih alamat tersimpan:
                                    </span>
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {addresses.map((addr) => {
                                            const isSelected =
                                                addr.id === selectedAddress?.id;

                                            return (
                                                <button
                                                    key={addr.id}
                                                    type="button"
                                                    onClick={() => {
                                                        void handleSelectAddress(
                                                            addr.id,
                                                        );
                                                    }}
                                                    className={`flex cursor-pointer flex-col gap-1 rounded-xl border p-3 text-left ${
                                                        isSelected
                                                            ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                            : 'border-gray-200 bg-white'
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between">
                                                        <span className="text-xs font-bold text-[#7D3394]">
                                                            {addr.label}
                                                            {addr.isDefault
                                                                ? ' • Utama'
                                                                : ''}
                                                        </span>
                                                        {isSelected && (
                                                            <CheckCircle2 className="h-4 w-4 text-[#7D3394]" />
                                                        )}
                                                    </div>
                                                    <span className="text-xs font-bold text-gray-900">
                                                        {addr.recipientName}
                                                    </span>
                                                    <span className="line-clamp-2 text-xs text-gray-600">
                                                        {addr.fullAddress},{' '}
                                                        {addr.districtName}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </section>

                        {/* 2. Daftar Produk & Pengiriman */}
                        <section className="flex flex-col gap-5 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <div className="flex items-center gap-2 border-b border-gray-100 pb-3">
                                <ShoppingBag className="h-5 w-5 text-[#7D3394]" />
                                <h2 className="text-base font-bold text-gray-900">
                                    Pesanan Produk &amp; Pengiriman
                                </h2>
                            </div>

                            {items.length === 0 ? (
                                <div className="flex flex-col items-center gap-3 py-6 text-center">
                                    <p className="text-sm text-gray-600">
                                        Belum ada produk terpilih di keranjang
                                        Anda untuk di-checkout.
                                    </p>
                                    <div className="flex flex-wrap items-center justify-center gap-2.5">
                                        <Link
                                            href={cart()}
                                            className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-4 py-2.5 text-xs font-bold text-white"
                                        >
                                            <span>Buka Keranjang</span>
                                        </Link>
                                        <Link
                                            href={home()}
                                            className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gray-100 px-4 py-2.5 text-xs font-semibold text-gray-700"
                                        >
                                            <span>Kembali ke Beranda</span>
                                        </Link>
                                    </div>
                                </div>
                            ) : (
                                <>
                                    <div className="flex flex-col gap-4">
                                        {items.map((item) => (
                                            <div
                                                key={item.id}
                                                data-test={`checkout-item-${item.productId}`}
                                                className="flex items-start justify-between gap-4"
                                            >
                                                <div className="flex items-start gap-3">
                                                    <div className="h-16 w-16 shrink-0 overflow-hidden rounded-lg bg-gray-100">
                                                        {item.imageUrl ? (
                                                            <img
                                                                src={
                                                                    item.imageUrl
                                                                }
                                                                alt={item.name}
                                                                className="h-full w-full object-cover"
                                                            />
                                                        ) : (
                                                            <div className="h-full w-full bg-gray-100" />
                                                        )}
                                                    </div>
                                                    <div className="flex flex-col gap-1">
                                                        <span className="text-sm font-medium text-gray-900">
                                                            {item.name}
                                                        </span>
                                                        <span className="text-xs text-gray-500">
                                                            {item.variant} •{' '}
                                                            {item.quantity}{' '}
                                                            barang
                                                        </span>
                                                        {item.exceedsStock && (
                                                            <span className="text-xs font-semibold text-[#DC2626]">
                                                                Stok tersisa{' '}
                                                                {item.stock}.
                                                                Sesuaikan jumlah
                                                                di keranjang.
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="flex shrink-0 flex-col items-end">
                                                    <span className="text-sm font-bold text-gray-900 tabular-nums">
                                                        {formatRupiah(
                                                            item.price *
                                                                item.quantity,
                                                        )}
                                                    </span>
                                                    {item.originalPrice &&
                                                        item.originalPrice >
                                                            item.price && (
                                                            <span className="text-xs text-gray-400 line-through tabular-nums">
                                                                {formatRupiah(
                                                                    item.originalPrice *
                                                                        item.quantity,
                                                                )}
                                                            </span>
                                                        )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="flex flex-col gap-1.5 border-t border-gray-100 pt-4">
                                        <label
                                            htmlFor="checkout-note"
                                            className="text-xs font-semibold text-gray-700"
                                        >
                                            Catatan Pesanan (Opsional)
                                        </label>
                                        <input
                                            id="checkout-note"
                                            type="text"
                                            maxLength={500}
                                            value={note}
                                            onChange={(e) =>
                                                setNote(e.target.value)
                                            }
                                            placeholder="Misal: Minta kirim dalam keadaan beku, saus dipisah"
                                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-xs focus:border-[#7D3394] focus:outline-none sm:text-sm"
                                        />
                                    </div>

                                    <div className="flex flex-col gap-2.5 border-t border-gray-100 pt-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <Truck className="h-4 w-4 text-[#7D3394]" />
                                                <span className="text-sm font-bold text-gray-900">
                                                    Pilih Metode Pengiriman
                                                </span>
                                            </div>
                                            {isLoadingRates && (
                                                <span className="inline-flex items-center gap-1.5 text-xs text-gray-500">
                                                    <Loader2 className="h-3.5 w-3.5 animate-spin text-[#7D3394]" />
                                                    <span>
                                                        Menghitung ongkos kirim...
                                                    </span>
                                                </span>
                                            )}
                                        </div>

                                        {shippingRateError && (
                                            <p className="text-xs text-amber-700">
                                                {shippingRateError}
                                            </p>
                                        )}

                                        {isLoadingRates ? (
                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                {[0, 1, 2].map((index) => (
                                                    <div
                                                        key={index}
                                                        className="h-24 animate-pulse rounded-xl bg-gray-100"
                                                    />
                                                ))}
                                            </div>
                                        ) : (
                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                {shippingOptionsState.map(
                                                    (opt) => {
                                                        const isSelected =
                                                            opt.id ===
                                                            selectedShipping?.id;
                                                        return (
                                                            <button
                                                                key={opt.id}
                                                                type="button"
                                                                data-test={`shipping-option-${opt.id}`}
                                                                onClick={() =>
                                                                    setSelectedShippingId(
                                                                        opt.id,
                                                                    )
                                                                }
                                                                className={`flex cursor-pointer flex-col justify-between gap-2 rounded-xl border p-3.5 text-left ${
                                                                    isSelected
                                                                        ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                                        : 'border-gray-200 bg-white'
                                                                }`}
                                                            >
                                                                <div className="flex flex-col gap-0.5">
                                                                    <span className="text-xs font-bold text-gray-900 sm:text-sm">
                                                                        {
                                                                            opt.name
                                                                        }
                                                                    </span>
                                                                    <span className="text-[11px] text-gray-500">
                                                                        {
                                                                            opt.estimate
                                                                        }
                                                                        {typeof opt.distanceKm ===
                                                                            'number' &&
                                                                        opt.distanceKm >
                                                                            0
                                                                            ? ` • ${opt.distanceKm} km`
                                                                            : ''}
                                                                    </span>
                                                                    {opt.description && (
                                                                        <span className="line-clamp-2 pt-0.5 text-[11px] text-gray-400">
                                                                            {
                                                                                opt.description
                                                                            }
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <span className="text-xs font-extrabold text-[#7D3394] tabular-nums sm:text-sm">
                                                                    {opt.price ===
                                                                    0
                                                                        ? 'Gratis'
                                                                        : formatRupiah(
                                                                              opt.price,
                                                                          )}
                                                                </span>
                                                            </button>
                                                        );
                                                    },
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </>
                            )}
                        </section>

                        {items.length > 0 && (
                            <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Ticket className="h-5 w-5 text-[#7D3394]" />
                                        <h2 className="text-base font-bold text-gray-900">
                                            Voucher &amp; Promo Tersedia
                                        </h2>
                                    </div>
                                    {selectedVoucher && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setSelectedVoucher(null);
                                                setVoucherCodeInput('');
                                                setVoucherMessage(null);
                                            }}
                                            className="cursor-pointer text-xs font-semibold text-[#DC2626]"
                                        >
                                            Hapus Voucher
                                        </button>
                                    )}
                                </div>

                                <form
                                    onSubmit={(event) =>
                                        void handleApplyVoucherCode(event)
                                    }
                                    className="flex flex-col gap-2 sm:flex-row"
                                >
                                    <input
                                        type="text"
                                        value={voucherCodeInput}
                                        onChange={(event) =>
                                            setVoucherCodeInput(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Masukkan kode voucher"
                                        data-test="checkout-voucher-code-input"
                                        className="h-10 flex-1 rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 placeholder:text-gray-400 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                    />
                                    <button
                                        type="submit"
                                        disabled={isValidatingVoucher}
                                        data-test="checkout-voucher-apply-button"
                                        className="inline-flex h-10 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#F0E6F5] px-4 text-xs font-bold text-[#7D3394] disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        {isValidatingVoucher && (
                                            <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                        )}
                                        <span>Terapkan</span>
                                    </button>
                                </form>

                                {voucherMessage && (
                                    <p
                                        data-test="checkout-voucher-message"
                                        className={`text-xs ${
                                            voucherMessage.tone === 'error'
                                                ? 'text-[#DC2626]'
                                                : 'text-emerald-700'
                                        }`}
                                    >
                                        {voucherMessage.text}
                                    </p>
                                )}

                                {vouchers.length > 0 && (
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {vouchers.map((voucher) => {
                                            const isSelected =
                                                selectedVoucher?.code ===
                                                voucher.code;
                                            const isEligible =
                                                calculation.itemsSubtotal >=
                                                voucher.minPurchase;

                                            return (
                                                <button
                                                    key={voucher.id}
                                                    type="button"
                                                    disabled={!isEligible}
                                                    onClick={() => {
                                                        if (isSelected) {
                                                            setSelectedVoucher(
                                                                null,
                                                            );
                                                            setVoucherCodeInput(
                                                                '',
                                                            );
                                                            setVoucherMessage(
                                                                null,
                                                            );
                                                        } else {
                                                            setSelectedVoucher(
                                                                voucher,
                                                            );
                                                            setVoucherCodeInput(
                                                                voucher.code,
                                                            );
                                                            setVoucherMessage(
                                                                null,
                                                            );
                                                        }
                                                    }}
                                                    className={`flex cursor-pointer items-start justify-between gap-2 rounded-xl border p-3.5 text-left disabled:cursor-not-allowed disabled:opacity-50 ${
                                                        isSelected
                                                            ? 'border-[#7D3394] bg-[#F0E6F5]/50'
                                                            : 'border-gray-200 bg-white'
                                                    }`}
                                                >
                                                    <div className="flex flex-col gap-1">
                                                        <span className="text-xs font-bold text-[#7D3394]">
                                                            {voucher.code}
                                                        </span>
                                                        <span className="text-xs font-bold text-gray-900 sm:text-sm">
                                                            {voucher.title}
                                                        </span>
                                                        <span className="text-[11px] text-gray-500">
                                                            {
                                                                voucher.description
                                                            }
                                                        </span>
                                                    </div>
                                                    {isSelected && (
                                                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[#7D3394]" />
                                                    )}
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                            </section>
                        )}

                        {/* 4. Metode Pembayaran */}
                        <section className="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <ShieldCheck className="h-5 w-5 text-[#7D3394]" />
                                    <h2 className="text-base font-bold text-gray-900">
                                        Metode Pembayaran
                                    </h2>
                                </div>
                                {paymentGateway.configured &&
                                    !paymentGateway.isProduction && (
                                        <span className="rounded-lg bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800">
                                            {paymentGateway.isSimulated
                                                ? 'Mode Simulasi Lokal'
                                                : 'Mode Uji Coba Sandbox'}
                                        </span>
                                    )}
                            </div>

                            <div className="flex flex-col gap-4">
                                {hasSpecificChannels ? (
                                    <>
                                        {qrisChannels.length > 0 && (
                                            <div className="flex flex-col gap-2">
                                                <span className="text-xs font-semibold text-gray-500">
                                                    QRIS (Scan Instan)
                                                </span>
                                                {qrisChannels.map((channel) => {
                                                    const isSelected =
                                                        paymentMethod ===
                                                            'online' &&
                                                        selectedChannelCode ===
                                                            channel.code;

                                                    return (
                                                        <button
                                                            key={channel.code}
                                                            type="button"
                                                            data-test={`payment-channel-${channel.code}`}
                                                            onClick={() => {
                                                                setPaymentMethod(
                                                                    'online',
                                                                );
                                                                setSelectedChannelCode(
                                                                    channel.code,
                                                                );
                                                            }}
                                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-4 text-left ${
                                                                isSelected
                                                                    ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                                    : 'border-gray-200 bg-white'
                                                            }`}
                                                        >
                                                            <span
                                                                className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border ${
                                                                    isSelected
                                                                        ? 'border-[#7D3394]'
                                                                        : 'border-gray-300'
                                                                }`}
                                                            >
                                                                {isSelected && (
                                                                    <span className="h-2 w-2 rounded-full bg-[#7D3394]" />
                                                                )}
                                                            </span>
                                                            <QrCode className="mt-0.5 h-5 w-5 shrink-0 text-[#7D3394]" />
                                                            <div className="flex flex-col gap-0.5">
                                                                <span className="text-sm font-bold text-gray-900">
                                                                    {
                                                                        channel.label
                                                                    }
                                                                </span>
                                                                <span className="text-xs text-gray-500">
                                                                    {
                                                                        channel.description
                                                                    }
                                                                </span>
                                                            </div>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        )}

                                        {virtualAccountChannels.length > 0 && (
                                            <div className="flex flex-col gap-2.5 border-t border-gray-100 pt-4">
                                                <div className="flex items-center gap-1.5">
                                                    <Landmark className="h-4 w-4 text-[#7D3394]" />
                                                    <span className="text-xs font-semibold text-gray-500">
                                                        Virtual Account Bank
                                                    </span>
                                                </div>
                                                <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                                    {virtualAccountChannels.map(
                                                        (channel) => {
                                                            const isSelected =
                                                                paymentMethod ===
                                                                    'online' &&
                                                                selectedChannelCode ===
                                                                    channel.code;

                                                            return (
                                                                <button
                                                                    key={
                                                                        channel.code
                                                                    }
                                                                    type="button"
                                                                    data-test={`payment-channel-${channel.code}`}
                                                                    onClick={() => {
                                                                        setPaymentMethod(
                                                                            'online',
                                                                        );
                                                                        setSelectedChannelCode(
                                                                            channel.code,
                                                                        );
                                                                    }}
                                                                    className={`flex cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-3 text-left ${
                                                                        isSelected
                                                                            ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                                            : 'border-gray-200 bg-white'
                                                                    }`}
                                                                >
                                                                    <span
                                                                        className={`flex h-4 w-4 shrink-0 items-center justify-center rounded-full border ${
                                                                            isSelected
                                                                                ? 'border-[#7D3394]'
                                                                                : 'border-gray-300'
                                                                        }`}
                                                                    >
                                                                        {isSelected && (
                                                                            <span className="h-2 w-2 rounded-full bg-[#7D3394]" />
                                                                        )}
                                                                    </span>
                                                                    <span className="truncate text-sm font-semibold text-gray-900">
                                                                        {
                                                                            channel.shortLabel
                                                                        }
                                                                    </span>
                                                                </button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                                {paymentMethod === 'online' &&
                                                    virtualAccountChannels.some(
                                                        (channel) =>
                                                            channel.code ===
                                                            selectedChannelCode,
                                                    ) && (
                                                        <p className="text-xs text-gray-500">
                                                            {
                                                                virtualAccountChannels.find(
                                                                    (channel) =>
                                                                        channel.code ===
                                                                        selectedChannelCode,
                                                                )?.description
                                                            }
                                                        </p>
                                                    )}
                                            </div>
                                        )}

                                        {ewalletChannels.length > 0 && (
                                            <div className="flex flex-col gap-2.5 border-t border-gray-100 pt-4">
                                                <div className="flex items-center gap-1.5">
                                                    <Wallet className="h-4 w-4 text-[#7D3394]" />
                                                    <span className="text-xs font-semibold text-gray-500">
                                                        Dompet Digital
                                                    </span>
                                                </div>
                                                <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                                    {ewalletChannels.map(
                                                        (channel) => {
                                                            const isSelected =
                                                                paymentMethod ===
                                                                    'online' &&
                                                                selectedChannelCode ===
                                                                    channel.code;

                                                            return (
                                                                <button
                                                                    key={
                                                                        channel.code
                                                                    }
                                                                    type="button"
                                                                    data-test={`payment-channel-${channel.code}`}
                                                                    onClick={() => {
                                                                        setPaymentMethod(
                                                                            'online',
                                                                        );
                                                                        setSelectedChannelCode(
                                                                            channel.code,
                                                                        );
                                                                    }}
                                                                    className={`flex cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-3 text-left ${
                                                                        isSelected
                                                                            ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                                            : 'border-gray-200 bg-white'
                                                                    }`}
                                                                >
                                                                    <span
                                                                        className={`flex h-4 w-4 shrink-0 items-center justify-center rounded-full border ${
                                                                            isSelected
                                                                                ? 'border-[#7D3394]'
                                                                                : 'border-gray-300'
                                                                        }`}
                                                                    >
                                                                        {isSelected && (
                                                                            <span className="h-2 w-2 rounded-full bg-[#7D3394]" />
                                                                        )}
                                                                    </span>
                                                                    <span className="truncate text-sm font-semibold text-gray-900">
                                                                        {
                                                                            channel.shortLabel
                                                                        }
                                                                    </span>
                                                                </button>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                                {paymentMethod === 'online' &&
                                                    ewalletChannels.some(
                                                        (channel) =>
                                                            channel.code ===
                                                            selectedChannelCode,
                                                    ) && (
                                                        <p className="text-xs text-gray-500">
                                                            {
                                                                ewalletChannels.find(
                                                                    (channel) =>
                                                                        channel.code ===
                                                                        selectedChannelCode,
                                                                )?.description
                                                            }
                                                        </p>
                                                    )}
                                            </div>
                                        )}

                                        <div className="border-t border-gray-100 pt-4">
                                            <button
                                                type="button"
                                                data-test="payment-method-cod"
                                                onClick={() =>
                                                    setPaymentMethod('cod')
                                                }
                                                className={`flex w-full cursor-pointer items-start gap-3 rounded-xl border p-4 text-left ${
                                                    paymentMethod === 'cod'
                                                        ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                        : 'border-gray-200 bg-white'
                                                }`}
                                            >
                                                <span
                                                    className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border ${
                                                        paymentMethod === 'cod'
                                                            ? 'border-[#7D3394]'
                                                            : 'border-gray-300'
                                                    }`}
                                                >
                                                    {paymentMethod ===
                                                        'cod' && (
                                                        <span className="h-2 w-2 rounded-full bg-[#7D3394]" />
                                                    )}
                                                </span>
                                                <Banknote className="mt-0.5 h-5 w-5 shrink-0 text-[#7D3394]" />
                                                <div className="flex flex-col gap-0.5">
                                                    <span className="text-sm font-bold text-gray-900">
                                                        Bayar di Tempat (COD)
                                                    </span>
                                                    <span className="text-xs text-gray-500">
                                                        Siapkan uang tunai saat
                                                        kurir tiba mengantarkan
                                                        pesanan
                                                    </span>
                                                </div>
                                            </button>
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            disabled={!paymentGateway.configured}
                                            data-test="payment-method-online"
                                            onClick={() =>
                                                setPaymentMethod('online')
                                            }
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-4 text-left disabled:cursor-not-allowed disabled:opacity-50 ${
                                                paymentMethod === 'online'
                                                    ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                    : 'border-gray-200 bg-white'
                                            }`}
                                        >
                                            <span
                                                className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border ${
                                                    paymentMethod === 'online'
                                                        ? 'border-[#7D3394]'
                                                        : 'border-gray-300'
                                                }`}
                                            >
                                                {paymentMethod === 'online' && (
                                                    <span className="h-2 w-2 rounded-full bg-[#7D3394]" />
                                                )}
                                            </span>
                                            <CreditCard className="mt-0.5 h-5 w-5 shrink-0 text-[#7D3394]" />
                                            <div className="flex flex-col gap-0.5">
                                                <span className="text-sm font-bold text-gray-900">
                                                    Pembayaran Online
                                                </span>
                                                <span className="text-xs text-gray-500">
                                                    {paymentGateway.configured
                                                        ? paymentGateway.isSimulated
                                                            ? 'Gunakan simulasi pembayaran lokal untuk menguji alur lunas, gagal, atau kedaluwarsa secara langsung.'
                                                            : 'QRIS, Virtual Account Bank (BCA, Mandiri, BRI, BNI, BSI), dan metode aktif lainnya dengan verifikasi otomatis.'
                                                        : 'Pembayaran online sedang belum aktif. Silakan gunakan Bayar di Tempat (COD).'}
                                                </span>
                                            </div>
                                        </button>

                                        <button
                                            type="button"
                                            data-test="payment-method-cod"
                                            onClick={() =>
                                                setPaymentMethod('cod')
                                            }
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-4 text-left ${
                                                paymentMethod === 'cod'
                                                    ? 'border-[#7D3394] bg-[#F0E6F5]/40'
                                                    : 'border-gray-200 bg-white'
                                            }`}
                                        >
                                            <span
                                                className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border ${
                                                    paymentMethod === 'cod'
                                                        ? 'border-[#7D3394]'
                                                        : 'border-gray-300'
                                                }`}
                                            >
                                                {paymentMethod === 'cod' && (
                                                    <span className="h-2 w-2 rounded-full bg-[#7D3394]" />
                                                )}
                                            </span>
                                            <Banknote className="mt-0.5 h-5 w-5 shrink-0 text-[#7D3394]" />
                                            <div className="flex flex-col gap-0.5">
                                                <span className="text-sm font-bold text-gray-900">
                                                    Bayar di Tempat (COD)
                                                </span>
                                                <span className="text-xs text-gray-500">
                                                    Siapkan uang tunai saat
                                                    kurir tiba mengantarkan
                                                    pesanan
                                                </span>
                                            </div>
                                        </button>
                                    </>
                                )}
                            </div>
                        </section>
                    </div>

                    {/* Kolom Kanan (4 kolom Sticky): Ringkasan Tagihan */}
                    <div className="lg:sticky lg:top-[132px] lg:col-span-4">
                        <div className="flex flex-col gap-5 rounded-2xl border border-gray-100 bg-white p-6 shadow-xs">
                            <h2 className="flex items-center justify-between text-lg font-bold text-gray-900">
                                <span>Ringkasan Tagihan</span>
                                <Receipt className="h-5 w-5 text-[#7D3394]" />
                            </h2>

                            <div className="flex flex-col gap-2.5 text-sm">
                                <div className="flex items-center justify-between text-gray-600">
                                    <span>Subtotal Harga Barang</span>
                                    <span className="font-semibold text-gray-900 tabular-nums">
                                        {formatRupiah(
                                            calculation.itemsSubtotal,
                                        )}
                                    </span>
                                </div>

                                <div className="flex items-center justify-between text-gray-600">
                                    <span>
                                        Ongkos Kirim ({selectedShipping.name})
                                    </span>
                                    <span className="font-semibold text-gray-900 tabular-nums">
                                        {calculation.shippingFee === 0
                                            ? 'Gratis'
                                            : formatRupiah(
                                                  calculation.shippingFee,
                                              )}
                                    </span>
                                </div>

                                {calculation.voucherDiscount > 0 && (
                                    <div className="flex items-center justify-between text-gray-600">
                                        <span>
                                            Potongan Voucher (
                                            {selectedVoucher?.code})
                                        </span>
                                        <span className="font-semibold text-[#059669] tabular-nums">
                                            -
                                            {formatRupiah(
                                                calculation.voucherDiscount,
                                            )}
                                        </span>
                                    </div>
                                )}

                                <div className="flex items-center justify-between text-gray-600">
                                    <span>Biaya Layanan</span>
                                    <span className="font-semibold text-gray-900 tabular-nums">
                                        {formatRupiah(calculation.serviceFee)}
                                    </span>
                                </div>

                                <div className="my-1 h-px bg-gray-100" />

                                <div className="flex items-baseline justify-between pt-1">
                                    <span className="text-base font-extrabold text-gray-900">
                                        Total Tagihan
                                    </span>
                                    <span className="text-xl font-extrabold tracking-tight text-[#DC2626] tabular-nums sm:text-2xl">
                                        {formatRupiah(calculation.grandTotal)}
                                    </span>
                                </div>
                            </div>

                            {!isAuthenticated ? (
                                <Link
                                    href={login()}
                                    className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#7D3394] px-6 py-3.5 text-sm font-bold text-white"
                                >
                                    <span>Masuk untuk Melanjutkan</span>
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    disabled={!canSubmit}
                                    data-test="checkout-submit-button"
                                    onClick={handlePayNow}
                                    className="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#7D3394] px-6 py-3.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {form.processing && (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    )}
                                    <span>
                                        {form.processing
                                            ? 'Memproses Pesanan...'
                                            : paymentMethod === 'cod'
                                              ? 'Buat Pesanan COD'
                                              : 'Bayar Sekarang'}
                                    </span>
                                </button>
                            )}

                            <p className="text-center text-[11px] leading-relaxed text-gray-500">
                                {paymentMethod === 'online'
                                    ? 'Pesanan Anda terlindungi dari klik ganda. Batas waktu pembayaran 24 jam setelah pesanan dibuat.'
                                    : 'Pesanan COD langsung diteruskan ke tim Kossuma Bogor untuk disiapkan.'}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </HomeLayout>
    );
}
