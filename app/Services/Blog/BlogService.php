<?php

namespace App\Services\Blog;

use App\Contracts\Blog\BlogServiceInterface;

class BlogService implements BlogServiceInterface
{
    public function getCategories(): array
    {
        return [
            'Semua',
            'Kabar Koperasi',
            'Tips Dapur',
            'Resep Praktis',
            'Kegiatan',
        ];
    }

    public function getAllArticles(): array
    {
        return [
            [
                'id' => '1',
                'slug' => 'rahasia-ayam-ungkep-lengkuas-khas-bogor',
                'title' => 'Rahasia Ayam Ungkep Lengkuas Khas Bogor: Bumbu Rempah Meresap Hingga Tulang',
                'excerpt' => 'Mengintip rahasia dapur Kossuma Bogor dalam mempertahankan resep turun-temurun lengkuas parut segar tanpa pengawet buatan.',
                'category' => 'Resep Praktis',
                'author' => 'Tim Dapur Kossuma Bogor',
                'date' => '12 Des 2026',
                'readTime' => '4 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Ayam ungkep lengkuas menjadi salah satu lauk favorit keluarga karena kepraktisannya disimpan di kulkas dan cita rasanya yang gurih hangat saat digoreng.',
                        ],
                    ],
                    [
                        'heading' => 'Pemilihan Rempah Segar',
                        'paragraphs' => [
                            'Di dapur Kossuma Bogor, kunci utama kelezatannya ada pada pemilihan lengkuas muda yang diparut memanjang serta perpaduan kunyit, ketumbar sangrai, dan daun salam segar.',
                            'Seluruh bumbu diracik setiap hari produksi tanpa menggunakan pengawet maupun pewarna tambahan.',
                        ],
                    ],
                    [
                        'heading' => 'Cara Memasak yang Disarankan',
                        'paragraphs' => [
                            'Proses ungkep dilakukan dengan api kecil agar bumbu meresap perlahan tanpa membuat daging hancur. Sebelum digoreng atau dipanggang di air fryer, diamkan di suhu ruang sekitar 15–20 menit agar bagian dalam matang merata.',
                        ],
                    ],
                ],
            ],
            [
                'id' => '2',
                'slug' => 'tips-menyimpan-frozen-food-halal',
                'title' => 'Tips Menyimpan Frozen Food Halal Agar Nutrisi & Kelezatan Tetap Terjaga',
                'excerpt' => 'Panduan praktis menjaga suhu freezer optimal, cara mendiamkan di suhu ruang sebelum digoreng atau dimasak, serta teknik menggoreng risol mayo.',
                'category' => 'Tips Dapur',
                'author' => 'Tim Mutu Kossuma Bogor',
                'date' => '08 Des 2026',
                'readTime' => '3 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Makanan beku rumahan tanpa pengawet membutuhkan penanganan suhu yang konsisten agar tekstur dan rasanya tetap seperti baru dibuat.',
                        ],
                    ],
                    [
                        'heading' => 'Jaga Kestabilan Suhu Freezer',
                        'paragraphs' => [
                            'Pastikan freezer berada pada suhu stabil di bawah -18°C dan hindari membekukan kembali produk yang sudah dicairkan seluruhnya. Ambil seperlunya saja untuk sekali masak.',
                        ],
                    ],
                    [
                        'heading' => 'Persiapan Sebelum Digoreng',
                        'paragraphs' => [
                            'Saat akan memasak risol mayo atau sosis solo, diamkan di suhu ruang sebelum digoreng/dimasak selama 10–15 menit lalu gunakan api sedang agar kulit luar renyah dan isian tidak pecah.',
                        ],
                    ],
                ],
            ],
            [
                'id' => '3',
                'slug' => 'komitmen-standar-halal-higienitas-pangan',
                'title' => 'Komitmen Kossuma Bogor Menjaga Standar Halal & Higienitas Pangan Keluarga',
                'excerpt' => 'Kualitas pangan keluarga berawal dari jaminan kehalalan bahan baku. Simak bagaimana seleksi bahan dan pengolahan higienis dijalankan setiap hari.',
                'category' => 'Kabar Koperasi',
                'author' => 'Pengurus Kossuma Bogor',
                'date' => '01 Des 2026',
                'readTime' => '5 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Bagi Kossuma Bogor, kehalalan dan kebersihan bukan sekadar label, melainkan amanah yang dijaga sejak pembelian bahan baku hingga pesanan sampai di tangan pembeli.',
                        ],
                    ],
                    [
                        'heading' => 'Seleksi Bahan & Peralatan Dapur',
                        'paragraphs' => [
                            'Setiap produsen anggota menggunakan bahan bersertifikat halal yang jelas sumbernya, memisahkan peralatan dapur khusus produksi, serta melakukan pencatatan tanggal produksi pada setiap kemasan.',
                            'Dengan sistem satu pintu di gerai Kossuma Bogor, pembeli dapat memesan beragam produk sekaligus dengan jaminan mutu yang seragam.',
                        ],
                    ],
                ],
            ],
            [
                'id' => '4',
                'slug' => 'menu-bekal-praktis-15-menit',
                'title' => 'Menu Bekal Praktis 15 Menit untuk Anak Sekolah dan Pekerja',
                'excerpt' => 'Kombinasi lauk siap masak dan camilan gurih dari freezer untuk menyiapkan bekal pagi tanpa terburu-buru.',
                'category' => 'Resep Praktis',
                'author' => 'Tim Dapur Kossuma Bogor',
                'date' => '25 Nov 2026',
                'readTime' => '3 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Menyiapkan bekal sehat di pagi hari sering terasa menantang saat waktu terbatas. Stok lauk ungkep dan camilan beku bisa menghemat waktu persiapan hingga separuhnya.',
                        ],
                    ],
                    [
                        'heading' => 'Persiapan Malam Sebelumnya',
                        'paragraphs' => [
                            'Pindahkan porsi yang dibutuhkan ke rak kulkas bagian bawah (chiller). Pagi harinya, cukup goreng sebentar atau panaskan dengan sedikit minyak.',
                            'Tambahkan sayur rebus singkat atau irisan buah segar agar komposisi gizi keluarga tetap seimbang.',
                        ],
                    ],
                ],
            ],
            [
                'id' => '5',
                'slug' => 'bazar-pangan-halal-pelatihan-pengemasan',
                'title' => 'Bazar Pangan Halal & Pelatihan Pengemasan Anggota Koperasi Kota Bogor',
                'excerpt' => 'Rangkaian kegiatan bersama anggota untuk meningkatkan standar kemasan vakum dan kebersihan dapur produksi rumahan.',
                'category' => 'Kegiatan',
                'author' => 'Humas Kossuma Bogor',
                'date' => '18 Nov 2026',
                'readTime' => '4 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Akhir pekan lalu, pengurus Kossuma Bogor mengadakan pelatihan pengemasan vakum dan tata kelola stok bagi para anggota produsen kuliner.',
                        ],
                    ],
                    [
                        'heading' => 'Peningkatan Daya Simpan Alami',
                        'paragraphs' => [
                            'Dengan teknik penyegelan kedap udara yang tepat, daya simpan olahan bumbu dan lauk beku meningkat alami tanpa perlu tambahan bahan pengawet.',
                            'Kegiatan ini juga dirangkaikan dengan bazar pangan halal yang disambut hangat oleh warga sekitar Kota Bogor.',
                        ],
                    ],
                ],
            ],
            [
                'id' => '6',
                'slug' => 'mengenal-layanan-kirim-hari-yang-sama-bogor',
                'title' => 'Mengenal Layanan Kirim Hari yang Sama untuk Area Kota Bogor',
                'excerpt' => 'Cara kerja pengantaran cepat agar produk dingin dan kue basah tiba di rumah dalam kondisi segar.',
                'category' => 'Kabar Koperasi',
                'author' => 'Tim Operasional Kossuma',
                'date' => '10 Nov 2026',
                'readTime' => '2 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Untuk menjaga kesegaran produk dingin dan kue basah, pesanan yang masuk pada jam operasional Senin–Sabtu sebelum pukul 15.00 WIB dapat diproses untuk Kirim Hari yang Sama di area Kota Bogor.',
                        ],
                    ],
                    [
                        'heading' => 'Opsi Ambil di Gerai & Pre-order',
                        'paragraphs' => [
                            'Pembeli juga dapat memilih opsi ambil langsung di gerai apabila ingin menyesuaikan jam pengambilan sendiri tanpa ongkos kirim.',
                            'Jika membutuhkan jumlah besar untuk acara pengajian atau arisan, gunakan produk berlabel Pre-order atau hubungi admin lewat fitur chat.',
                        ],
                    ],
                ],
            ],
            [
                'id' => '7',
                'slug' => 'cara-mengatur-isi-freezer-rumah',
                'title' => 'Cara Mengatur Isi Freezer Rumah Agar Produk Mudah Ditemukan & Tidak Bau',
                'excerpt' => 'Trik sederhana mengelompokkan lauk matang, daging bumbu, dan kue beku menggunakan wadah tertutup.',
                'category' => 'Tips Dapur',
                'author' => 'Tim Mutu Kossuma Bogor',
                'date' => '02 Nov 2026',
                'readTime' => '3 mnt baca',
                'imageUrl' => null,
                'sections' => [
                    [
                        'paragraphs' => [
                            'Freezer yang rapi membantu menjaga kualitas makanan sekaligus menghemat listrik karena pintu tidak perlu dibuka terlalu lama saat mencari bahan.',
                        ],
                    ],
                    [
                        'heading' => 'Pengelompokan Berdasarkan Jenis',
                        'paragraphs' => [
                            'Kelompokkan isi freezer berdasarkan jenis: bagian atas untuk kue dan camilan siap goreng, bagian tengah untuk lauk ungkep, dan bagian bawah untuk bahan mentah.',
                            'Tempelkan catatan tanggal masuk pada setiap kemasan agar stok lama selalu dimasak lebih dulu.',
                        ],
                    ],
                ],
            ],
        ];
    }

    public function findBySlug(string $slug): ?array
    {
        foreach ($this->getAllArticles() as $article) {
            if ($article['slug'] === $slug) {
                return $article;
            }
        }

        return null;
    }

    public function getRelatedArticles(string $currentSlug, int $limit = 3): array
    {
        $related = array_values(array_filter(
            $this->getAllArticles(),
            static fn (array $article): bool => $article['slug'] !== $currentSlug,
        ));

        return array_slice($related, 0, $limit);
    }
}
