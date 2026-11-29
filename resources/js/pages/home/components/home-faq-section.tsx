import { ChevronDown } from 'lucide-react';
import { useState } from 'react';

interface FaqItem {
    id: string;
    question: string;
    answer: string;
}

const FAQ_ITEMS: FaqItem[] = [
    {
        id: 'shipping',
        question: 'Apa saja pilihan pengiriman yang tersedia di Kossuma Bogor?',
        answer: 'Tersedia 3 pilihan: Kirim Hari yang Sama (estimasi tiba 3–6 jam dengan tarif Rp12.000 oleh kurir koperasi), Kirim Instan (estimasi 1–2 jam dengan tarif Rp20.000), serta Ambil Sendiri di Koperasi secara gratis (Rp0) di Jl. Pajajaran No. 42, Kel. Baranangsiang, Kec. Bogor Timur, Kota Bogor pada jam layanan Senin–Sabtu pukul 08.00–17.00 WIB.',
    },
    {
        id: 'payment',
        question: 'Metode pembayaran apa saja yang bisa digunakan?',
        answer: 'Anda dapat membayar menggunakan QRIS Instan, Transfer Virtual Account Bank (seperti BSI dan BCA), atau Bayar di Tempat (COD).',
    },
    {
        id: 'preorder',
        question: 'Apa bedanya produk Siap Kirim dan Pre-order?',
        answer: 'Produk Siap Kirim memiliki stok tersedia dan dapat langsung diproses pada hari yang sama. Produk bertanda Pre-order (misalnya Pre-order 2 hari) dibuat segar sesuai pesanan dan dikirim mengikuti estimasi hari persiapan yang tertera pada produk.',
    },
    {
        id: 'frozen-serving',
        question: 'Bagaimana jaminan halal dan cara menyajikan produk frozen food?',
        answer: 'Seluruh produk dikelola langsung oleh Kossuma Bogor dengan bahan baku halal, segar, dan higienis. Untuk olahan frozen food, cukup diamkan di suhu ruang sebelum digoreng atau dimasak agar matang merata.',
    },
    {
        id: 'order-tracking',
        question: 'Bagaimana cara memantau status pesanan atau menghubungi admin?',
        answer: 'Setelah login, Anda dapat melihat status pesanan dan riwayat pengiriman kapan saja melalui menu Pesanan Saya. Jika membutuhkan bantuan lebih lanjut, hubungi layanan pelanggan Kossuma Bogor melalui WhatsApp di +62 812-8900-5544 atau email salam@kossumabogor.id.',
    },
];

export function HomeFaqSection() {
    const [openId, setOpenId] = useState<string | null>(FAQ_ITEMS[0].id);

    const toggleItem = (id: string) => {
        setOpenId((prev) => (prev === id ? null : id));
    };

    return (
        <section className="flex flex-col gap-4 border-t border-gray-200/70 pt-6 pb-2">
            <div className="flex flex-col gap-1">
                <h2 className="text-lg font-bold tracking-tight text-gray-900 sm:text-xl">
                    Pertanyaan yang Sering Diajukan
                </h2>
                <p className="text-xs leading-relaxed text-gray-500 sm:text-sm">
                    Jawaban cepat seputar pengiriman, pembayaran, produk
                    pre-order, dan layanan Kossuma Bogor.
                </p>
            </div>

            <div className="rounded-2xl border border-gray-100 bg-white px-5 py-2 shadow-xs sm:px-6">
                <div className="divide-y divide-gray-100">
                    {FAQ_ITEMS.map((item) => {
                        const isOpen = openId === item.id;

                        return (
                            <div key={item.id} className="py-1">
                                <button
                                    type="button"
                                    aria-expanded={isOpen}
                                    onClick={() => toggleItem(item.id)}
                                    className="flex w-full cursor-pointer items-center justify-between gap-4 py-3.5 text-left focus:outline-none"
                                >
                                    <span className="text-sm font-semibold text-gray-900">
                                        {item.question}
                                    </span>
                                    <ChevronDown
                                        className={`h-4 w-4 shrink-0 text-gray-400 transition-transform duration-200 ${
                                            isOpen ? 'rotate-180 text-[#7D3394]' : ''
                                        }`}
                                    />
                                </button>

                                {isOpen && (
                                    <p className="pb-4 text-xs leading-relaxed text-gray-600 sm:text-sm">
                                        {item.answer}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}
