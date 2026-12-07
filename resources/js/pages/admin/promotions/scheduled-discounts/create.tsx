import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { dashboard } from '@/routes/admin';
import { create, index } from '@/routes/admin/scheduled-discounts';
import { ScheduledDiscountForm } from './components/scheduled-discount-form';
import type { ScheduledDiscountFormOptions } from './types';

interface Props {
    options: ScheduledDiscountFormOptions;
}

export default function AdminScheduledDiscountsCreate({ options }: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Diskon Terjadwal', href: index() },
            { title: 'Tambah Promo', href: create() },
        ],
    });

    return (
        <>
            <Head title="Tambah Diskon Terjadwal - Kossuma Bogor" />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 sm:p-6">
                <div className="flex items-start justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-xl font-bold tracking-tight text-gray-900 sm:text-2xl">
                            Tambah Diskon Terjadwal
                        </h1>
                        <p className="text-sm text-gray-500">
                            Atur jadwal hari, jam aktif, dan produk yang
                            mendapat potongan otomatis.
                        </p>
                    </div>

                    <Link
                        href={index()}
                        className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl bg-gray-100 px-3.5 py-2 text-xs font-semibold text-gray-700 sm:text-sm"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        <span>Kembali</span>
                    </Link>
                </div>

                <ScheduledDiscountForm options={options} />
            </div>
        </>
    );
}
