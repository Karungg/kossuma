import { Tag } from 'lucide-react';
import type { ReportCategoriesData } from '../types';

type Props = {
    data: ReportCategoriesData;
};

function formatRupiah(value: number): string {
    return 'Rp' + value.toLocaleString('id-ID');
}

export function ReportCategoriesTab({ data }: Props) {
    const { summary, categories } = data;

    return (
        <div className="flex flex-col gap-6">
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                    <span className="text-xs text-gray-500">
                        Total Kategori
                    </span>
                    <p className="mt-1 text-xl font-extrabold text-[#7D3394]">
                        {summary.total_categories.toLocaleString('id-ID')}
                    </p>
                </div>
                <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                    <span className="text-xs text-gray-500">
                        Kategori Bertransaksi
                    </span>
                    <p className="mt-1 text-xl font-extrabold text-emerald-700">
                        {summary.active_categories_count.toLocaleString(
                            'id-ID',
                        )}
                    </p>
                </div>
                <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                    <span className="text-xs text-gray-500">
                        Total Produk Katalog
                    </span>
                    <p className="mt-1 text-xl font-extrabold text-gray-900">
                        {summary.total_products.toLocaleString('id-ID')}
                    </p>
                </div>
                <div className="rounded-2xl border border-gray-100 bg-white p-4 shadow-xs">
                    <span className="text-xs text-gray-500">
                        Total Omzet Kategori
                    </span>
                    <p className="mt-1 text-xl font-extrabold text-[#DC2626]">
                        {formatRupiah(summary.total_revenue)}
                    </p>
                </div>
            </div>

            <section className="rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6">
                <div className="mb-4 flex items-center gap-2">
                    <Tag className="h-4 w-4 text-[#7D3394]" />
                    <div>
                        <h2 className="text-base font-bold text-gray-900">
                            Kontribusi Penjualan per Kategori
                        </h2>
                        <p className="text-xs text-gray-500">
                            Distribusi pesanan, unit terjual, dan omzet per
                            kategori produk Kossuma Bogor
                        </p>
                    </div>
                </div>

                {categories.length === 0 ? (
                    <p className="py-6 text-center text-sm text-gray-500">
                        Belum ada data kategori produk pada periode ini.
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] border-collapse text-left text-xs sm:text-sm">
                            <thead>
                                <tr className="border-b border-gray-200 text-xs text-gray-600">
                                    <th className="py-3 pr-3 font-semibold">
                                        Kategori
                                    </th>
                                    <th className="px-3 py-3 text-right font-semibold">
                                        Jumlah Produk
                                    </th>
                                    <th className="px-3 py-3 text-right font-semibold">
                                        Pesanan
                                    </th>
                                    <th className="px-3 py-3 text-right font-semibold">
                                        Unit Terjual
                                    </th>
                                    <th className="px-3 py-3 text-right font-semibold">
                                        Kontribusi
                                    </th>
                                    <th className="py-3 pl-3 text-right font-semibold">
                                        Omzet
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 font-normal">
                                {categories.map((category) => (
                                    <tr
                                        key={category.id}
                                        className="text-gray-700"
                                    >
                                        <td className="py-3 pr-3 text-gray-900">
                                            {category.name}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            {category.products_count.toLocaleString(
                                                'id-ID',
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            {category.orders_count.toLocaleString(
                                                'id-ID',
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            {category.items_sold.toLocaleString(
                                                'id-ID',
                                            )}{' '}
                                            unit
                                        </td>
                                        <td className="px-3 py-3 text-right text-gray-600">
                                            {category.revenue_share}%
                                        </td>
                                        <td className="py-3 pl-3 text-right font-bold text-[#DC2626]">
                                            {formatRupiah(category.revenue)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </div>
    );
}
