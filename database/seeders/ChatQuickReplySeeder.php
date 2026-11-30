<?php

namespace Database\Seeders;

use App\Models\Chat\ChatQuickReply;
use Illuminate\Database\Seeder;

class ChatQuickReplySeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            // Quick chat untuk Customer
            [
                'audience' => ChatQuickReply::AUDIENCE_CUSTOMER,
                'label' => 'Tanya jadwal kirim pesanan',
                'body' => 'Assalamu\'alaikum Admin, pesanan saya kira-kira kapan dikirim ya?',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_CUSTOMER,
                'label' => 'Cek produk siap kirim hari ini',
                'body' => 'Halo Admin, apakah produk ini siap kirim hari ini untuk area Kota Bogor?',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_CUSTOMER,
                'label' => 'Ambil langsung di gerai',
                'body' => 'Admin, apakah pesanan saya bisa diambil langsung di gerai koperasi hari ini?',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_CUSTOMER,
                'label' => 'Cara penyajian frozen food',
                'body' => 'Halo Admin, bagaimana saran penyimpanan dan penyajian produk frozen food-nya ya?',
                'sort_order' => 4,
                'is_active' => true,
            ],

            // Quick chat untuk Admin
            [
                'audience' => ChatQuickReply::AUDIENCE_ADMIN,
                'label' => 'Pesanan sedang disiapkan',
                'body' => 'Wa\'alaikumussalam Kak, terima kasih sudah memesan di Kossuma Bogor. Pesanan Kakak sedang kami siapkan dan segera diserahkan ke kurir hari ini ya.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_ADMIN,
                'label' => 'Produk siap kirim hari ini',
                'body' => 'Halo Kak, stok produk tersebut tersedia dan siap Kirim Hari yang Sama untuk area Kota Bogor jika pembayaran masuk sebelum jam 15.00 WIB.',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_ADMIN,
                'label' => 'Siap diambil di gerai',
                'body' => 'Pesanan Kakak sudah siap diambil di Gerai Kossuma Bogor (Jl. Pajajaran No. 42, Baranangsiang) pada jam layanan Senin–Sabtu pukul 08.00–17.00 WIB ya Kak.',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_ADMIN,
                'label' => 'Saran penyajian frozen food',
                'body' => 'Untuk produk frozen food, cukup diamkan di suhu ruang sebelum digoreng atau dimasak agar matang merata dan rasanya tetap lezat ya Kak.',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'audience' => ChatQuickReply::AUDIENCE_ADMIN,
                'label' => 'Penutup ramah',
                'body' => 'Terima kasih sudah menghubungi Kossuma Bogor Kak. Jika masih ada yang ingin ditanyakan, silakan kirim pesan lagi ya.',
                'sort_order' => 5,
                'is_active' => true,
            ],
        ];

        foreach ($defaults as $item) {
            ChatQuickReply::query()->firstOrCreate(
                [
                    'audience' => $item['audience'],
                    'label' => $item['label'],
                ],
                $item,
            );
        }
    }
}
