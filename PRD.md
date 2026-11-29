# Product Requirements Document (PRD): Kossuma E-Commerce Platform

| Metadata | Detail |
| :--- | :--- |
| **Nama Proyek** | Kossuma E-Commerce Platform |
| **Versi Dokumen** | 1.0.0 |
| **Status** | Approved for Development |
| **Target Pembaca** | Pengelola Koperasi (Head Office), Product Manager, Engineer, QA |
| **Dokumen Pendukung** | [TDD.md](TDD.md) (Spesifikasi Teknis & Arsitektur) • [DESIGN.md](DESIGN.md) (Panduan Desain UI/UX) |

---

## 1. Ringkasan Eksekutif & Visi Produk

**Kossuma E-Commerce Platform** adalah platform belanja online resmi milik **Kossuma** yang dikelola secara terpusat (*single-store*) oleh **Head Office Kossuma**. Seluruh katalog produk, persediaan stok, harga, promosi, pemrosesan pesanan, pengiriman kurir, komunikasi pelanggan, hingga pelaporan operasional dan keuangan ditangani langsung oleh **Head Office**.

Tujuan utama platform ini adalah menghadirkan proses jual-beli yang sederhana, transparan, dan terpercaya bagi dua kelompok pengguna utama:

1. **Pelanggan (Customer):** Menikmati pengalaman belanja yang mudah dipahami, status ketersediaan barang yang jelas (*Stok Tersedia* dan *Pre-order*), pilihan pengiriman cepat yang terintegrasi, pembayaran digital yang aman, pelacakan pesanan, chat langsung ke Head Office, serta jaminan purnajual (pengembalian barang/retur) dan ulasan.
2. **Head Office (Admin Kossuma):** Memiliki kendali penuh atas seluruh operasional dari satu dasbor terpusat — mulai dari pengelolaan kategori dan katalog produk, program diskon hari tertentu dan voucher, pemrosesan pesanan dan penjemputan kurir, layanan chat pelanggan, penanganan retur, moderasi ulasan, hingga laporan operasional dan keuangan menyeluruh.

---

## 2. Peran Pengguna & Matriks Kapabilitas

Platform memiliki dua peran utama dengan batas tanggung jawab yang jelas:

| Kapabilitas Utama | Pelanggan (Customer) | Head Office (Admin Kossuma) |
| :--- | :---: | :---: |
| Menjelajahi katalog, mencari, dan menyaring produk | Ya | Ya |
| Mengelola profil pribadi dan daftar alamat pengiriman | Ya | Tidak (kecuali akun pelanggan) |
| Menambahkan barang ke keranjang, checkout, pilih kurir, pakai voucher, & bayar | Ya | Tidak (kecuali akun pelanggan) |
| Memantau riwayat pesanan & melacak pengiriman | Ya | Ya (Seluruh Pesanan) |
| Mengelola kategori, produk, stok, harga, diskon, & status Pre-order | Tidak | Ya (Kendali Penuh) |
| Mengelola kampanye Diskon Hari Tertentu & Voucher | Tidak | Ya (Kendali Penuh) |
| Memproses pesanan masuk, panggil kurir, & cetak invoice | Tidak | Ya |
| Komunikasi langsung melalui Chat (Pelanggan ↔ Head Office) | Ya | Ya |
| Pengembalian Barang (Retur) & Resolusi | Mengajukan & kirim bukti | Meninjau, memutuskan, & memproses refund/tukar |
| Ulasan & Penilaian Produk | Memberi rating & ulasan | Membalas & memoderasi ulasan |
| Dashboard & Laporan Operasional / Keuangan Menyeluruh | Riwayat belanja pribadi | Ya (Penjualan, Produk, Kategori, Pelanggan, SLA, Ulasan, & Ekspor) |

---

## 3. Ruang Lingkup Fitur (High-Level Functional Requirements)

### 3.1. Katalog, Kategori, & Pengelolaan Produk
- **Kategori Terstruktur:** Produk dikelompokkan dalam kategori yang mudah dikenali (misalnya *Frozen Food*, *Lauk Siap Masak*, *Kue & Camilan*, *Sambal & Bumbu*) dan dikelola langsung oleh Head Office.
- **Pencarian & Filter Katalog:** Pelanggan dapat mencari produk berdasarkan kata kunci, menyaring berdasarkan kategori, rentang harga, ketersediaan (*Stok Tersedia* atau *Pre-order*), produk terlaris/sedang diskon, serta mengurutkan hasil pencarian.
- **Manajemen Produk Terpusat:** Head Office mengelola seluruh informasi produk (nama, deskripsi, foto galeri, komposisi & saran penyajian, harga, harga diskon, berat/satuan, stok, serta penanda *Pilihan Kami* / *Produk Terlaris*).
- **Ketersediaan Stok Tersedia & Pre-order:** Head Office dapat menetapkan produk sebagai siap kirim (*Stok Tersedia*) atau pesanan khusus (*Pre-order [X] hari*). Untuk produk pre-order, sistem menampilkan estimasi jadwal pengiriman secara transparan kepada pelanggan.

### 3.2. Promosi: Diskon Hari Tertentu & Voucher
- **Diskon Hari Tertentu:** Head Office dapat menjadwalkan promo otomatis pada hari atau tanggal tertentu (misalnya *Jumat Berkah* atau *Promo Gajian*) pada jam aktif tertentu, sehingga harga produk terpotong otomatis di katalog tanpa perlu kode manual.
- **Voucher Belanja:** Pelanggan dapat memasukkan kode voucher pada halaman checkout untuk mendapatkan potongan persentase (dengan batas maksimal), potongan nominal tetap, atau potongan ongkos kirim sesuai syarat minimal belanja, masa berlaku, dan kuota pemakaian.

### 3.3. Profil Pelanggan, Daftar Alamat, Keranjang, & Checkout Terpadu
- **Profil & Multi-Alamat:** Pelanggan dapat menyimpan lebih dari satu alamat pengiriman (Rumah, Kantor, dll.), menandai alamat utama, serta menentukan titik lokasi dan patokan kurir.
- **Keranjang Belanja Ringkas:** Pelanggan mengumpulkan produk dalam satu keranjang terpadu. Halaman keranjang berfokus pada pengelolaan daftar barang, jumlah beli, diskon produk yang berlaku, dan estimasi subtotal menuju checkout.
- **Checkout Terpadu:** Seluruh barang dikirim dari lokasi pusat Head Office Kossuma sehingga satu kali checkout menghasilkan satu pesanan terpadu dengan satu pilihan kurir, satu ongkos kirim, satu voucher, dan satu transaksi pembayaran.

### 3.4. Pembayaran Digital
- **Metode Pembayaran Lengkap:** Terintegrasi dengan gerbang pembayaran **Midtrans** untuk mendukung QRIS, Virtual Account Bank, E-Wallet, dan Kartu Kredit/Debit, serta opsi Bayar di Tempat (COD) apabila diaktifkan oleh Head Office.
- **Status Pembayaran Otomatis:** Pembayaran yang berhasil otomatis meneruskan pesanan ke antrean pemrosesan Head Office, sementara pesanan yang kedaluwarsa atau dibatalkan otomatis mengembalikan stok produk dan kuota voucher.

### 3.5. Pengiriman Terintegrasi & Lacak Pengiriman
- **Pilihan Layanan Pengiriman:** Mendukung layanan kurir **Paxel** (termasuk *Kirim Hari yang Sama* & pengiriman produk beku), **Lalamove**, **GoSend** (Instan & *Kirim Hari yang Sama*), serta opsi **Ambil di Gerai** Kossuma.
- **Perhitungan Ongkir Otomatis:** Ongkos kirim dihitung secara langsung dari lokasi gerai/gudang Head Office ke alamat tujuan pelanggan saat checkout.
- **Panggil Kurir & Pelacakan:** Head Office dapat memesan penjemputan kurir (*Panggil Kurir*) dan menerbitkan resi, sedangkan pelanggan dapat memantau perkembangan status pengiriman hingga paket diterima.

### 3.6. Layanan Chat Langsung (Pelanggan ↔ Head Office)
- Pelanggan dapat menghubungi langsung tim Head Office untuk menanyakan stok, saran penyajian, status pesanan, atau kendala lainnya.
- Percakapan mendukung teks, lampiran foto, referensi produk atau pesanan, serta penanda pesan belum dibaca.

### 3.7. Pengembalian Barang (Retur) & Resolusi
- Untuk pesanan yang sudah diterima dalam masa garansi, pelanggan dapat mengajukan **Pengembalian Barang (Retur)** apabila barang rusak, salah kirim, kurang, kedaluwarsa, atau tidak sesuai deskripsi, disertai unggahan bukti foto/video.
- Pelanggan memilih solusi yang diharapkan (**Pengembalian Dana** atau **Tukar Barang Baru**).
- **Head Office** meninjau bukti dan memutuskan persetujuan atau penolakan secara langsung, kemudian menindaklanjuti pengembalian dana atau pengiriman barang pengganti hingga kasus selesai.

### 3.8. Ulasan & Penilaian Pelanggan
- Setelah pesanan selesai, pelanggan dapat memberikan rating bintang (1–5), komentar, dan foto produk.
- Rating pelanggan otomatis memperbarui nilai rata-rata produk. Head Office dapat membalas ulasan pelanggan dan memoderasi ulasan yang tidak sesuai ketentuan.

### 3.9. Dashboard Operasional & Laporan Menyeluruh
- **Dashboard Harian:** Memberikan gambaran cepat kondisi operasional hari ini (antrean pesanan perlu diproses, stok menipis/habis, ulasan belum dibalas, tren penjualan, dan aktivitas terbaru).
- **Laporan Operasional & Keuangan Terpusat:** Head Office dapat memantau keseluruhan operasional lintas periode menggunakan filter **Harian**, **Bulanan**, **Kuartal Fiskal Indonesia (Q1–Q4)**, **Tahunan**, dan **Rentang Tanggal Kustom**, dilengkapi perbandingan terhadap periode sebelumnya maupun tahun lalu (*YoY*).
- **Cakupan Analitik Laporan:** Meliputi ringkasan keuangan (omzet kotor, pendapatan bersih, diskon, ongkir, biaya layanan, pesanan batal/refund), rekap penjualan per periode, performa produk (terlaris, belum terjual, stok kritis), kontribusi per kategori, retensi pelanggan (baru vs berulang), kecepatan pemenuhan pesanan, alasan pembatalan, dan kualitas ulasan.
- **Ekspor Laporan:** Mendukung ekspor ke format **PDF** (siap cetak/rapat), **Excel (.xlsx)** multi-sheet, dan **CSV** secara asinkron di latar belakang dengan pemberitahuan siap unduh.

---

## 4. Alur Perjalanan Pengguna (High-Level User Journeys)

### 4.1. Alur Belanja hingga Pesanan Selesai
1. **Eksplorasi:** Pelanggan mencari produk di beranda/katalog, melihat detail produk (harga, stok/pre-order, komposisi, ulasan), lalu menambahkannya ke keranjang.
2. **Checkout & Pembayaran:** Pelanggan menuju halaman checkout, memilih alamat pengiriman, memilih kurir dan ongkos kirim, menerapkan voucher (opsional), lalu menyelesaikan pembayaran.
3. **Pemrosesan oleh Head Office:** Setelah pembayaran terkonfirmasi, Head Office menerima notifikasi pesanan baru, mengemas barang, dan menekan **Panggil Kurir** untuk mengirim paket.
4. **Penerimaan & Ulasan:** Pelanggan memantau status pengiriman hingga paket tiba, mengonfirmasi pesanan selesai, dan memberikan ulasan produk.

### 4.2. Alur Pengembalian Barang (Retur)
1. **Pengajuan:** Pelanggan mengajukan retur pada pesanan yang telah diterima dengan memilih alasan, solusi (refund/tukar), dan melampirkan bukti foto/video.
2. **Peninjauan Head Office:** Head Office memeriksa bukti klaim dan memutuskan apakah pengajuan disetujui atau ditolak beserta catatan alasan.
3. **Penyelesaian:** Bila disetujui, pelanggan mengirim kembali barang (jika diperlukan), lalu Head Office menyelesaikan pengembalian dana atau mengirimkan barang pengganti.

---

## 5. Prinsip Pengalaman Pengguna & Standar Visual

Seluruh antarmuka platform Kossuma wajib mengutamakan kesederhanaan, keramahan bahasa, dan kemudahan pakai bagi semua kalangan pengguna (termasuk ibu rumah tangga dan pengguna awam):
- **Bahasa Indonesia Sehari-hari:** Menggunakan istilah yang akrab dan konsisten (*Pilihan Kami*, *Kirim Hari yang Sama*, *Pre-order [X] hari*, *Panggil Kurir*, *Kabar & Tips*).
- **Bersih & Fokus (*Anti-TMI*):** Setiap halaman hanya menampilkan informasi yang dibutuhkan pada tahapan tersebut (misalnya halaman autentikasi bersih tanpa distraksi belanja, dan halaman keranjang fokus pada barang & subtotal).
- **Standar Desain Lengkap:** Seluruh rincian identitas visual, warna merek (`#7D3394` & `#DC2626`), tipografi (tanpa huruf kapital semua/`uppercase`), spacing, dan komponen antarmuka mengacu penuh pada [DESIGN.md](DESIGN.md).

---

## 6. Kebutuhan Non-Fungsional (High-Level)

1. **Keamanan & Privasi:** Pemisahan hak akses ketat antara Pelanggan dan Head Office; setiap pelanggan hanya dapat melihat data pribadi, alamat, pesanan, dan percakapannya sendiri; seluruh transaksi pembayaran dan notifikasi kurir terverifikasi secara aman.
2. **Keandalan Transaksi & Stok:** Sistem mencegah penjualan melebihi stok tersedia (*overselling*) saat banyak pelanggan berbelanja bersamaan dan menjamin perhitungan nominal Rupiah yang presisi.
3. **Performa & Responsivitas:** Halaman katalog dan transaksi cepat diakses di jaringan seluler maupun desktop, serta tampil rapi dari layar ponsel hingga komputer meja. Proses ekspor laporan besar tidak menghambat aktivitas pengguna di halaman.

---

## 7. Fase Peluncuran Produk (High-Level Roadmap)

1. **Fase 1 — Fondasi, Akun, & Identitas Visual:** Autentikasi pelanggan & Head Office, pengelolaan profil dan daftar alamat pengiriman, serta penerapan standar visual Kossuma.
2. **Fase 2 — Katalog Produk, Kategori, & Promosi:** Manajemen kategori dan katalog produk oleh Head Office (termasuk status Pre-order & diskon), program Diskon Hari Tertentu, Voucher, serta pencarian dan filter katalog.
3. **Fase 3 — Keranjang, Pengiriman Kurir, & Pembayaran Midtrans:** Keranjang terpadu, perhitungan ongkos kirim dari Head Office (Paxel, Lalamove, GoSend, Ambil di Gerai), checkout terpadu, dan pembayaran digital Midtrans.
4. **Fase 4 — Pemrosesan Pesanan, Retur, & Ulasan:** Pengelolaan pesanan masuk dan penjemputan kurir oleh Head Office, pelacakan pengiriman, pengajuan dan resolusi retur, serta ulasan dan moderasi penilaian pelanggan.
5. **Fase 5 — Layanan Chat Langsung:** Ruang percakapan dua arah antara Pelanggan dan Head Office terkait produk dan pesanan.
6. **Fase 6 — Dashboard & Laporan Operasional Menyeluruh:** Laporan operasional dan keuangan terpusat dengan filter periode lengkap (Harian, Bulanan, Kuartal Q1–Q4, Tahunan, Rentang Tanggal) serta ekspor latar belakang PDF, CSV, dan XLSX.

> Seluruh rincian arsitektur teknis, struktur kode, skema database, diagram alur sistem, kontrak integrasi pihak ketiga, peta rute, dan strategi pengujian otomatis terdokumentasi lengkap pada [TDD.md](TDD.md).
