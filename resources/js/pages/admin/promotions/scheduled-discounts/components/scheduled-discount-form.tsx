import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import {
    index,
    store,
    update,
} from '@/routes/admin/scheduled-discounts';
import type {
    ScheduledDiscountDetail,
    ScheduledDiscountFormOptions,
    ScheduledDiscountSelectedProduct,
} from '../types';

interface ScheduledDiscountFormProps {
    discount?: ScheduledDiscountDetail;
    options: ScheduledDiscountFormOptions;
}

function defaultStartsAt(): string {
    const date = new Date();
    date.setMinutes(0, 0, 0);

    return date.toISOString().slice(0, 16);
}

function defaultEndsAt(): string {
    const date = new Date();
    date.setMonth(date.getMonth() + 1);
    date.setHours(23, 59, 0, 0);

    return date.toISOString().slice(0, 16);
}

export function ScheduledDiscountForm({
    discount,
    options,
}: ScheduledDiscountFormProps) {
    const isEdit = discount !== undefined;
    const [specificDateInput, setSpecificDateInput] = useState('');
    const [productSearch, setProductSearch] = useState('');

    const { data, setData, post, put, processing, errors } = useForm({
        name: discount?.name ?? '',
        discount_type: discount?.discountType ?? ('percentage' as 'percentage' | 'fixed_amount'),
        discount_value: discount ? String(discount.discountValue) : '10',
        max_discount_amount: discount?.maxDiscountAmount
            ? String(discount.maxDiscountAmount)
            : '',
        applicable_days: discount?.applicableDays ?? ['Friday'],
        specific_dates: discount?.specificDates ?? ([] as string[]),
        start_time: discount?.startTime ?? '00:00',
        end_time: discount?.endTime ?? '23:59',
        starts_at: discount?.startsAt ?? defaultStartsAt(),
        ends_at: discount?.endsAt ?? defaultEndsAt(),
        is_active: discount?.isActive ?? true,
        products: (discount?.products ?? []) as ScheduledDiscountSelectedProduct[],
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

    const handleAddSpecificDate = () => {
        const trimmed = specificDateInput.trim();
        if (!trimmed || data.specific_dates.includes(trimmed)) {
            return;
        }
        setData('specific_dates', [...data.specific_dates, trimmed]);
        setSpecificDateInput('');
    };

    const handleToggleProduct = (productId: number) => {
        const exists = data.products.some((p) => p.product_id === productId);
        if (exists) {
            setData(
                'products',
                data.products.filter((p) => p.product_id !== productId),
            );
        } else {
            setData('products', [
                ...data.products,
                { product_id: productId, quota_limit: null },
            ]);
        }
    };

    const handleQuotaChange = (productId: number, value: string) => {
        const parsed = value.trim() === '' ? null : Number.parseInt(value, 10);
        setData(
            'products',
            data.products.map((item) =>
                item.product_id === productId
                    ? {
                          ...item,
                          quota_limit:
                              parsed !== null && Number.isFinite(parsed)
                                  ? parsed
                                  : null,
                      }
                    : item,
            ),
        );
    };

    const filteredProducts = options.products.filter((product) => {
        const q = productSearch.trim().toLowerCase();
        if (q === '') {
            return true;
        }

        return (
            product.name.toLowerCase().includes(q) ||
            (product.sku ?? '').toLowerCase().includes(q)
        );
    });

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (isEdit) {
            put(update.url(discount.id));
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
                    Informasi Kampanye Promo
                </h2>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5 sm:col-span-2">
                        <label
                            htmlFor="sd-name"
                            className="text-sm font-medium text-gray-800"
                        >
                            Nama Kampanye
                        </label>
                        <input
                            id="sd-name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                            placeholder="Contoh: Promo Jumat Berkah"
                            data-test="scheduled-discount-name-input"
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="sd-type"
                            className="text-sm font-medium text-gray-800"
                        >
                            Jenis Potongan
                        </label>
                        <select
                            id="sd-type"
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
                            <option value="percentage">Persentase (%)</option>
                            <option value="fixed_amount">
                                Nominal Tetap (Rp)
                            </option>
                        </select>
                        <InputError message={errors.discount_type} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="sd-value"
                            className="text-sm font-medium text-gray-800"
                        >
                            {data.discount_type === 'percentage'
                                ? 'Besar Potongan (%)'
                                : 'Besar Potongan (Rp)'}
                        </label>
                        <input
                            id="sd-value"
                            type="number"
                            min={1}
                            max={
                                data.discount_type === 'percentage'
                                    ? 99
                                    : 100000000
                            }
                            value={data.discount_value}
                            onChange={(e) =>
                                setData('discount_value', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                        />
                        <InputError message={errors.discount_value} />
                    </div>

                    {data.discount_type === 'percentage' && (
                        <div className="flex flex-col gap-1.5 sm:col-span-2">
                            <label
                                htmlFor="sd-max-discount"
                                className="text-sm font-medium text-gray-800"
                            >
                                Batas Maksimal Potongan (Rp, Opsional)
                            </label>
                            <input
                                id="sd-max-discount"
                                type="number"
                                min={100}
                                value={data.max_discount_amount}
                                onChange={(e) =>
                                    setData(
                                        'max_discount_amount',
                                        e.target.value,
                                    )
                                }
                                placeholder="Kosongkan jika tanpa batas maksimal"
                                className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                            />
                            <InputError message={errors.max_discount_amount} />
                        </div>
                    )}
                </div>
            </section>

            <section className="flex flex-col gap-4 border-t border-gray-100 pt-5">
                <h2 className="text-base font-bold text-gray-900">
                    Jadwal &amp; Periode Aktif (WIB)
                </h2>

                <div className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-gray-800">
                        Hari Aktif Setiap Pekan
                    </span>
                    <div className="flex flex-wrap gap-2">
                        {options.days.map((day) => {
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
                    <InputError message={errors.applicable_days} />
                </div>

                <div className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-gray-800">
                        Tanggal Khusus Tambahan (Opsional)
                    </span>
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="date"
                            value={specificDateInput}
                            onChange={(e) =>
                                setSpecificDateInput(e.target.value)
                            }
                            className="h-10 rounded-xl border border-gray-200 px-3 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <button
                            type="button"
                            onClick={handleAddSpecificDate}
                            className="inline-flex h-10 cursor-pointer items-center gap-1 rounded-xl bg-gray-100 px-3.5 text-xs font-semibold text-gray-700"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            <span>Tambah Tanggal</span>
                        </button>
                    </div>
                    {data.specific_dates.length > 0 && (
                        <div className="flex flex-wrap gap-2 pt-1">
                            {data.specific_dates.map((date) => (
                                <span
                                    key={date}
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-[#E2C9EB] bg-[#F0E6F5] px-2.5 py-1 text-xs font-medium text-[#7D3394]"
                                >
                                    <span>{date}</span>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setData(
                                                'specific_dates',
                                                data.specific_dates.filter(
                                                    (d) => d !== date,
                                                ),
                                            )
                                        }
                                        className="cursor-pointer text-[#7D3394]"
                                        aria-label={`Hapus tanggal ${date}`}
                                    >
                                        <Trash2 className="h-3 w-3" />
                                    </button>
                                </span>
                            ))}
                        </div>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="sd-start-time"
                            className="text-sm font-medium text-gray-800"
                        >
                            Jam Mulai Aktif
                        </label>
                        <input
                            id="sd-start-time"
                            type="time"
                            value={data.start_time}
                            onChange={(e) =>
                                setData('start_time', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.start_time} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="sd-end-time"
                            className="text-sm font-medium text-gray-800"
                        >
                            Jam Selesai Aktif
                        </label>
                        <input
                            id="sd-end-time"
                            type="time"
                            value={data.end_time}
                            onChange={(e) =>
                                setData('end_time', e.target.value)
                            }
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.end_time} />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <label
                            htmlFor="sd-starts-at"
                            className="text-sm font-medium text-gray-800"
                        >
                            Periode Mulai
                        </label>
                        <input
                            id="sd-starts-at"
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
                            htmlFor="sd-ends-at"
                            className="text-sm font-medium text-gray-800"
                        >
                            Periode Berakhir
                        </label>
                        <input
                            id="sd-ends-at"
                            type="datetime-local"
                            value={data.ends_at}
                            onChange={(e) => setData('ends_at', e.target.value)}
                            required
                            className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:outline-none"
                        />
                        <InputError message={errors.ends_at} />
                    </div>
                </div>
            </section>

            <section className="flex flex-col gap-4 border-t border-gray-100 pt-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-base font-bold text-gray-900">
                            Produk yang Mendapat Promo ({data.products.length}{' '}
                            dipilih)
                        </h2>
                        <p className="text-xs text-gray-500">
                            Centang produk dan isi batas kuota unit bila
                            diperlukan.
                        </p>
                    </div>
                    <input
                        type="text"
                        value={productSearch}
                        onChange={(e) => setProductSearch(e.target.value)}
                        placeholder="Cari nama produk atau SKU..."
                        className="h-9 w-full rounded-xl border border-gray-200 px-3 text-xs text-gray-900 focus:border-[#7D3394] focus:outline-none sm:w-64"
                    />
                </div>

                <InputError message={errors.products} />

                <div className="max-h-72 divide-y divide-gray-100 overflow-y-auto rounded-xl border border-gray-200">
                    {filteredProducts.map((product) => {
                        const selectedEntry = data.products.find(
                            (item) => item.product_id === product.id,
                        );
                        const isChecked = selectedEntry !== undefined;

                        return (
                            <div
                                key={product.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-3.5 py-2.5"
                            >
                                <label className="flex flex-1 cursor-pointer items-center gap-2.5">
                                    <input
                                        type="checkbox"
                                        checked={isChecked}
                                        onChange={() =>
                                            handleToggleProduct(product.id)
                                        }
                                        className="h-4 w-4 cursor-pointer rounded accent-[#7D3394]"
                                    />
                                    <div className="flex flex-col">
                                        <span className="text-sm font-medium text-gray-900">
                                            {product.name}
                                        </span>
                                        <span className="text-xs text-gray-500">
                                            {'Rp' +
                                                product.price.toLocaleString(
                                                    'id-ID',
                                                )}{' '}
                                            • Stok {product.stock}
                                            {product.sku
                                                ? ` • ${product.sku}`
                                                : ''}
                                        </span>
                                    </div>
                                </label>

                                {isChecked && (
                                    <div className="flex items-center gap-2">
                                        <label
                                            htmlFor={`quota-${product.id}`}
                                            className="text-xs text-gray-500"
                                        >
                                            Kuota:
                                        </label>
                                        <input
                                            id={`quota-${product.id}`}
                                            type="number"
                                            min={1}
                                            value={
                                                selectedEntry.quota_limit ?? ''
                                            }
                                            onChange={(e) =>
                                                handleQuotaChange(
                                                    product.id,
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Bebas"
                                            className="h-8 w-24 rounded-lg border border-gray-200 px-2 text-xs text-gray-900 focus:border-[#7D3394] focus:outline-none"
                                        />
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            </section>

            <label className="flex cursor-pointer items-center gap-2.5 border-t border-gray-100 pt-4 text-sm text-gray-800">
                <input
                    type="checkbox"
                    checked={data.is_active}
                    onChange={(e) => setData('is_active', e.target.checked)}
                    className="h-4 w-4 cursor-pointer rounded accent-[#7D3394]"
                />
                <span>Aktifkan kampanye promo ini</span>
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
                    data-test="scheduled-discount-save-button"
                    className="cursor-pointer rounded-xl bg-[#7D3394] px-5 py-2.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {processing ? 'Menyimpan...' : 'Simpan Promo'}
                </button>
            </div>
        </form>
    );
}
