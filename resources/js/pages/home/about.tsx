import { Head, Link } from '@inertiajs/react';
import { HomeLayout } from '@/layouts/home-layout';
import { home } from '@/routes';
import {
    ArrowLeft,
    Award,
    HeartHandshake,
    ShieldCheck,
    ShoppingBag,
    Users,
} from 'lucide-react';

export default function About() {
    return (
        <HomeLayout>
            <Head title="Tentang Kami - Kossuma Bogor">
                <meta
                    name="description"
                    content="Tentang Kossuma Bogor — Koperasi Usaha Persaudaraan Muslimah penyedia produk pangan halal, higienis, dan praktis di Kota Bogor."
                />
            </Head>

            <div className="mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 py-6 sm:px-6 lg:px-8">
                {/* Navigation Bar */}
                <div className="flex items-center justify-between rounded-xl border border-gray-100 bg-white px-4 py-3 shadow-2xs">
                    <Link
                        href={home()}
                        className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Kembali ke Katalog</span>
                    </Link>
                    <span className="text-xs font-semibold text-gray-500">
                        Tentang Kossuma Bogor
                    </span>
                </div>

                {/* Editorial Hero Section */}
                <section className="flex flex-col items-center gap-8 rounded-2xl border border-gray-100 bg-white p-8 shadow-xs sm:p-12 lg:flex-row lg:gap-12">
                    <div className="flex flex-1 flex-col gap-4">
                        <h1 className="text-2xl leading-tight font-extrabold tracking-tight text-gray-900 sm:text-4xl">
                            Menghadirkan Kuliner Halal &amp; Praktis dari
                            Kossuma Bogor
                        </h1>
                        <p className="text-sm leading-relaxed text-gray-600 sm:text-base">
                            Kossuma Bogor hadir sebagai Koperasi Usaha
                            Persaudaraan Muslimah di Kota Hujan yang menyediakan
                            produk pangan halal, lezat, higienis, serta praktis
                            untuk keluarga. Seluruh katalog produk dikelola
                            langsung oleh Kossuma Bogor mulai dari pengawasan
                            mutu, standar kehalalan, hingga pengemasan dan
                            pengiriman.
                        </p>
                    </div>

                    <div className="flex aspect-[4/3] w-full shrink-0 flex-col items-center justify-center gap-2 overflow-hidden rounded-2xl border border-gray-100 bg-gray-100 p-6 text-center text-gray-400 lg:w-96">
                        <Users className="h-10 w-10 text-gray-300" />
                        <span className="text-xs font-semibold text-gray-500">
                            Dokumentasi Kossuma Bogor
                        </span>
                        <span className="text-[11px] text-gray-400">
                            Koperasi Usaha Persaudaraan Muslimah Bogor
                        </span>
                    </div>
                </section>

                {/* 4 Core Pillars */}
                <section className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="flex flex-col gap-2.5 rounded-xl border border-gray-100 bg-white p-5 shadow-2xs">
                        <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#F0E6F5] text-[#7D3394]">
                            <ShieldCheck className="h-5 w-5" />
                        </div>
                        <h3 className="text-sm font-bold text-gray-900">
                            100% Halal Terverifikasi
                        </h3>
                        <p className="text-xs leading-relaxed text-gray-500">
                            Seluruh bahan baku dan proses produksi dipastikan
                            memenuhi standar syariat halal BPJPH dan MUI.
                        </p>
                    </div>

                    <div className="flex flex-col gap-2.5 rounded-xl border border-gray-100 bg-white p-5 shadow-2xs">
                        <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#F0E6F5] text-[#7D3394]">
                            <HeartHandshake className="h-5 w-5" />
                        </div>
                        <h3 className="text-sm font-bold text-gray-900">
                            Kemandirian Koperasi
                        </h3>
                        <p className="text-xs leading-relaxed text-gray-500">
                            Dibangun dengan semangat kekeluargaan koperasi
                            muslimah untuk menghadirkan produk pangan amanah di
                            Kota Bogor.
                        </p>
                    </div>

                    <div className="flex flex-col gap-2.5 rounded-xl border border-gray-100 bg-white p-5 shadow-2xs">
                        <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#F0E6F5] text-[#7D3394]">
                            <Award className="h-5 w-5" />
                        </div>
                        <h3 className="text-sm font-bold text-gray-900">
                            Pilihan Higienis &amp; Bermutu
                        </h3>
                        <p className="text-xs leading-relaxed text-gray-500">
                            Setiap kemasan frozen food dan kuliner melewati uji
                            rasa, higienitas, dan daya simpan pangan aman.
                        </p>
                    </div>

                    <div className="flex flex-col gap-2.5 rounded-xl border border-gray-100 bg-white p-5 shadow-2xs">
                        <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#F0E6F5] text-[#7D3394]">
                            <ShoppingBag className="h-5 w-5" />
                        </div>
                        <h3 className="text-sm font-bold text-gray-900">
                            Belanja Praktis Terpadu
                        </h3>
                        <p className="text-xs leading-relaxed text-gray-500">
                            Seluruh produk dikelola langsung oleh Kossuma Bogor
                            sehingga pesanan lebih mudah diproses dan dikirim
                            dalam satu paket.
                        </p>
                    </div>
                </section>
            </div>
        </HomeLayout>
    );
}
