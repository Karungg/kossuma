import { Link, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { index, store, update } from '@/routes/admin/vouchers';
import type { VoucherDetail } from '../types';

interface VoucherFormProps {
    voucher?: VoucherDetail;
}

const DAY_OPTIONS = [
    { value: 'Monday', label: 'Senin' },
    { value: 'Tuesday', label: 'Selasa' },
    { value: 'Wednesday', label: 'Rabu' },
    { value: 'Thursday', label: 'Kamis' },
    { value: 'Friday', label: 'Jumat' },
    { value: 'Saturday', label: 'Sabtu' },
    { value: 'Sunday', label: 'Minggu' },
];

function defaultStartsAt(): string {
    const date = new Date();
    date.setMinutes(0, 0, 0);

    return date.toISOString().slice(0, 16);
}

function defaultExpiresAt(): string {
    const date = new Date();
    date.setMonth(date.getMonth() + 1);
    date.setHours(23, 59, 0, 0);

    return date.toISOString().slice(0, 16);
}

export function VoucherForm({ voucher }: VoucherFormProps) {
    const isEdit = voucher !== undefined;

    const { data, setData, post, put, processing, errors } = useForm({
        code: voucher?.code ?? '',
        name: voucher?.name ?? '',
        description: voucher?.description ?? '',
        target_type:
            voucher?.targetType ??
            ('product_price' as 'product_price' | 'shipping_cost'),
        discount_type:
            voucher?.discountType ??
            ('fixed_amount' as 'percentage' | 'fixed_amount'),
        discount_value: voucher ? String(voucher.discountValue) : '10000',
        min_purchase_amount: voucher ? String(voucher.minPurchaseAmount) : '30000',
        max_discount_amount: voucher?.maxDiscountAmount
            ? String(voucher.maxDiscountAmount)
            : '',
        applicable_days: voucher?.applicableDays ?? ([] as string[]),
        usage_limit: voucher?.usageLimit ? String(voucher.usageLimit) : '',
        per_user_limit: voucher ? String(voucher.perUserLimit) : '1',
        starts_at: voucher?.startsAt ?? defaultStartsAt(),
        expires_at: voucher?.expiresAt ?? defaultExpiresAt(),
        is_active: voucher?.isActive ?? true,
    });

    const toggleDay = (dayValue: string) => {
        const exists = data.applicable_days.includes(dayValue);
        setData(
            'applicable_days',
            exists
                ? data.applicable_days.filter((d) => d !== dayValue)
                : [...data.applicable_days, dayValue],
        );
    };

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (isEdit) {
            put(update.url(voucher.id));
        } else {
            post(store.url());
        }
    };

    return (
        <form
            onSubmit={handleSubmit}
            className="flex flex-col gap-6 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6"
        >
            <section className="flex flex-col gap-4">
                <h2 className="text-base font-bold text-gray-900">
                    Detail Voucher
                </h2>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-code"
                            className="text-sm font-medium text-gray-800"
                        >
                            Kode Voucher
                        </label>
                        <input
                            id="voucher-code"
                            type="text"
                            value={data.code}
                            onChange={(e) =>
                                setData('code', e.target.value.toUpperCase())
                            }
                            required
                            placeholder="Contoh: KOSSUMAHEMAT"
                            data-test="voucher-code-input"
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm font-semibold text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                        />
                        <InputError message={errors.code} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-name"
                            className="text-sm font-medium text-gray-800"
                        >
                            Judul Voucher
                        </label>
                        <input
                            id="voucher-name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                            placeholder="Contoh: Potongan Belanja Rp10.000"
                            data-test="voucher-name-input"
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="flex flex-col gap-1.5 sm:col-span-2">
                        <label
                            htmlFor="voucher-description"
                            className="text-sm font-medium text-gray-800"
                        >
                            Keterangan Singkat (Opsional)
                        </label>
                        <input
                            id="voucher-description"
                            type="text"
                            value={data.description}
                            onChange={(e) =>
                                setData('description', e.target.value)
                            }
                            placeholder="Contoh: Berlaku untuk seluruh produk pangan Kossuma Bogor"
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                        />
                        <InputError message={errors.description} />
                    </div>
                </div>
            </section>

            <section className="flex flex-col gap-4 border-t border-gray-100 pt-5">
                <h2 className="text-base font-bold text-gray-900">
                    Nilai &amp; Syarat Potongan
                </h2>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-target"
                            className="text-sm font-medium text-gray-800"
                        >
                            Target Potongan
                        </label>
                        <select
                            id="voucher-target"
                            value={data.target_type}
                            onChange={(e) =>
                                setData(
                                    'target_type',
                                    e.target.value as
                                        | 'product_price'
                                        | 'shipping_cost',
                                )
                            }
                            className="h-11 w-full cursor-pointer rounded-xl border border-gray-200 bg-white px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        >
                            <option value="product_price">
                                Potongan Belanja
                            </option>
                            <option value="shipping_cost">
                                Potongan Ongkos Kirim
                            </option>
                        </select>
                        <InputError message={errors.target_type} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-type"
                            className="text-sm font-medium text-gray-800"
                        >
                            Jenis Potongan
                        </label>
                        <select
                            id="voucher-type"
                            value={data.discount_type}
                            onChange={(e) =>
                                setData(
                                    'discount_type',
                                    e.target.value as
                                        | 'percentage'
                                        | 'fixed_amount',
                                )
                            }
                            className="h-11 w-full cursor-pointer rounded-xl border border-gray-200 bg-white px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        >
                            <option value="fixed_amount">
                                Nominal Tetap (Rp)
                            </option>
                            <option value="percentage">Persentase (%)</option>
                        </select>
                        <InputError message={errors.discount_type} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-value"
                            className="text-sm font-medium text-gray-800"
                        >
                            {data.discount_type === 'percentage'
                                ? 'Besar Potongan (%)'
                                : 'Besar Potongan (Rp)'}
                        </label>
                        <input
                            id="voucher-value"
                            type="number"
                            min={1}
                            max={
                                data.discount_type === 'percentage'
                                    ? 100
                                    : 100000000
                            }
                            value={data.discount_value}
                            onChange={(e) =>
                                setData('discount_value', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.discount_value} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-min"
                            className="text-sm font-medium text-gray-800"
                        >
                            Minimal Belanja (Rp)
                        </label>
                        <input
                            id="voucher-min"
                            type="number"
                            min={0}
                            value={data.min_purchase_amount}
                            onChange={(e) =>
                                setData('min_purchase_amount', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.min_purchase_amount} />
                    </div>

                    {data.discount_type === 'percentage' && (
                        <div className="flex flex-col gap-1.5 sm:col-span-2">
                            <label
                                htmlFor="voucher-max-discount"
                                className="text-sm font-medium text-gray-800"
                            >
                                Batas Maksimal Potongan (Rp, Opsional)
                            </label>
                            <input
                                id="voucher-max-discount"
                                type="number"
                                min={100}
                                value={data.max_discount_amount}
                                onChange={(e) =>
                                    setData(
                                        'max_discount_amount',
                                        e.target.value,
                                    )
                                }
                                placeholder="Contoh: 20000"
                                className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                            />
                            <InputError message={errors.max_discount_amount} />
                        </div>
                    )}
                </div>
            </section>

            <section className="flex flex-col gap-4 border-t border-gray-100 pt-5">
                <h2 className="text-base font-bold text-gray-900">
                    Kuota &amp; Masa Berlaku
                </h2>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-usage-limit"
                            className="text-sm font-medium text-gray-800"
                        >
                            Kuota Total (Kosongkan jika tak terbatas)
                        </label>
                        <input
                            id="voucher-usage-limit"
                            type="number"
                            min={1}
                            value={data.usage_limit}
                            onChange={(e) =>
                                setData('usage_limit', e.target.value)
                            }
                            placeholder="Contoh: 100"
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.usage_limit} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-per-user"
                            className="text-sm font-medium text-gray-800"
                        >
                            Batas Pemakaian per Pelanggan
                        </label>
                        <input
                            id="voucher-per-user"
                            type="number"
                            min={1}
                            max={100}
                            value={data.per_user_limit}
                            onChange={(e) =>
                                setData('per_user_limit', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.per_user_limit} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-starts-at"
                            className="text-sm font-medium text-gray-800"
                        >
                            Mulai Berlaku
                        </label>
                        <input
                            id="voucher-starts-at"
                            type="datetime-local"
                            value={data.starts_at}
                            onChange={(e) =>
                                setData('starts_at', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.starts_at} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="voucher-expires-at"
                            className="text-sm font-medium text-gray-800"
                        >
                            Berakhir Pada
                        </label>
                        <input
                            id="voucher-expires-at"
                            type="datetime-local"
                            value={data.expires_at}
                            onChange={(e) =>
                                setData('expires_at', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.expires_at} />
                    </div>
                </div>

                <div className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-gray-800">
                        Hari Khusus Berlaku (Kosongkan untuk berlaku setiap
                        hari)
                    </span>
                    <div className="flex flex-wrap gap-2">
                        {DAY_OPTIONS.map((day) => {
                            const selected = data.applicable_days.includes(
                                day.value,
                            );

                            return (
                                <button
                                    key={day.value}
                                    type="button"
                                    onClick={() => toggleDay(day.value)}
                                    className={`cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold ${
                                        selected
                                            ? 'border-[#E2C9EB] bg-[#F0E6F5] text-[#7D3394]'
                                            : 'border-gray-200 bg-white text-gray-700'
                                    }`}
                                >
                                    {day.label}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </section>

            <label className="flex cursor-pointer items-center gap-2.5 border-t border-gray-100 pt-4 text-sm text-gray-800">
                <input
                    type="checkbox"
                    checked={data.is_active}
                    onChange={(e) => setData('is_active', e.target.checked)}
                    className="h-4 w-4 cursor-pointer rounded accent-[#7D3394]"
                />
                <span>Aktifkan voucher ini</span>
            </label>

            <div className="flex items-center justify-end gap-2.5 border-t border-gray-100 pt-4">
                <Link
                    href={index()}
                    className="cursor-pointer rounded-xl bg-gray-100 px-4 py-2.5 text-sm font-semibold text-gray-700"
                >
                    Batal
                </Link>
                <button
                    type="submit"
                    disabled={processing}
                    data-test="voucher-save-button"
                    className="cursor-pointer rounded-xl bg-[#7D3394] px-5 py-2.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {processing ? 'Menyimpan...' : 'Simpan Voucher'}
                </button>
            </div>
        </form>
    );
}
