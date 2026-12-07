# Progress & Audit Proyek — Kossuma E-Commerce Platform

> **Panduan Audit Inkremental untuk AI Sesi Berikutnya:**
> Baca `Commit Terakhir Diaudit` di bawah, jalankan `git log <commit>..HEAD --stat`, audit ulang hanya modul yang berubah, lalu perbarui tabel ringkasan, checklist 4-layer, dan *AI Next-Task Queue* di dokumen ini.

---

## 1. Metadata Audit

| Metadata | Detail |
| :--- | :--- |
| **Tanggal Audit** | 7 Desember 2026 |
| **Branch** | `feat/phase-1-addresses-office-settings-maps` |
| **Commit Terakhir Diaudit** | `bf3ce43` *(+ perubahan working tree: Fase 2 selesai 100%)* |
| **Dokumen Acuan** | [PRD.md](PRD.md) (Bab 3 & Bab 7: Fase 1–6) • [TDD.md](TDD.md) • [DESIGN.md](DESIGN.md) |
| **Status Test Terakhir** | `php artisan test --compact`: **167 passed / 167 tests (2.080 assertions)** • PHPStan Fase 2 Promotion & Checkout: **0 errors** • `npm run types:check` & `npm run build`: **Lulus** |

---

## 2. Ringkasan Progres per Fase

| Fase | Fokus | Selesai (`[x]`) | Parsial (`[-]`) | Belum (`[ ]`) | Estimasi % | Status |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| **Fase 1** | Fondasi, Akun, Alamat, & Identitas Visual | 4 | 0 | 0 | **100%** | Selesai |
| **Fase 2** | Katalog Produk, Kategori, & Promosi | 5 | 0 | 0 | **100%** | Selesai |
| **Fase 3** | Keranjang, Pengiriman Kurir, & Pembayaran Digital | 3 | 1 | 0 | **85%** | Hampir Selesai |
| **Fase 4** | Pemrosesan Pesanan, Retur, & Ulasan | 0 | 3 | 1 | **55%** | Berjalan |
| **Fase 5** | Layanan Chat Langsung (Pelanggan ↔ Head Office) | 0 | 1 | 0 | **90%** | Hampir Selesai |
| **Fase 6** | Dashboard, Laporan Operasional, & Buku Besar | 2 | 0 | 1 | **70%** | Berjalan |
| **Total** | **Keseluruhan Platform (21 Item Fitur)** | **14** | **5** | **2** | **~84%** | **Aktif Berkembang** |

---

## 3. Checklist Detail per Fase (Penilaian 4-Layer)

Legenda 4-layer: **`DB`** (Migrasi/Skema) | **`BE`** (Model, Service/Contract, Controller, Route, Policy) | **`FE`** (Halaman Inertia & Komponen) | **`Test`** (Pest Feature Test).
Simbol: `✓` Lengkap • `~` Parsial/Hardcoded • `✗` Belum Ada • `N/A` Tidak Berlaku.

### Fase 1 — Fondasi, Akun, & Identitas Visual
- [x] **Autentikasi, RBAC UUID (`Admin` / `Customer`), 2FA, & Passkeys** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `database/migrations/*users*|*passkeys*|*two_factor*|*permission*`, `app/Models/User.php`, `Role.php`, `Permission.php`, `resources/js/pages/auth/*`, `settings/*`, `tests/Feature/Auth/*`, `PermissionUuidTest.php`.
- [x] **Identitas Visual `DESIGN.md`, Storefront Shell, & Halaman Informasi** — `DB N/A | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `resources/css/app.css`, `resources/js/app.tsx`, `resources/js/layouts/home-layout.tsx`, `auth/auth-simple-layout.tsx`, `resources/js/pages/home/about.tsx`, `blog.tsx`, `home-faq-section.tsx`, `errors/show.tsx`, `HandleErrorResponseTest.php`.
- [x] **Profil Pelanggan & Multi-Alamat Pengiriman (dengan Pin Peta Leaflet + OSM)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_22_000001_create_user_addresses_table.php` (`province_name`, `city_name`, `district_name`, `postal_code`, `full_address`, `courier_notes`, `latitude`, `longitude`, `is_default`), `UserAddress.php`, `UserAddressPolicy.php`, `CustomerAddressService.php`, `CustomerProfileService.php`, `CustomerAddressController.php`, `NominatimGeocodingService.php`, `LocationLookupController.php`, `components/maps/location-picker-map.tsx`, `pages/customer/settings/components/address-form-dialog.tsx`, `addresses-tab.tsx`, `pages/customer/checkout/index.tsx`, `CustomerProfileTest.php`, `CustomerAddressTest.php`, `LocationLookupTest.php`.
- [x] **Pengaturan Gerai & Titik Jemput Head Office (`office_settings`)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_12_07_000001_create_office_settings_table.php`, `OfficeSetting.php`, `OfficeSettingPolicy.php`, `OfficeSettingFactory.php`, `OfficeSettingSeeder.php`, `OfficeSettingServiceInterface.php`, `OfficeSettingService.php`, `UpdateOfficeSettingRequest.php`, `AdminOfficeSettingController.php`, `routes/office/office.php`, `CheckoutService.php` (integrasi opsi `pickup` & `shipping_address_snapshot`), `pages/admin/office-settings/index.tsx`, `components/app-sidebar.tsx`, `AdminOfficeSettingTest.php`.

### Fase 2 — Katalog Produk, Kategori, & Promosi
- [x] **Manajemen Kategori Head Office (CRUD, Hapus Massal, Ekspor Latar Belakang)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_18_101844_create_categories_table.php`, `Category.php`, `CategoryService.php`, `CategoryQueuedExportProvider.php`, `CategoryController.php`, `routes/category/category.php`, `pages/admin/categories/*`, `CategoryTest.php`.
- [x] **Manajemen Produk Terpusat (Galeri WebP, Pre-order, SKU, Pilihan Kami, Dimensi Paket, Impor XLSX, Ekspor)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_18_101846_create_products_table.php` (`sku`, `is_best_seller`, `length_cm`, `width_cm`, `height_cm`, `views_count`), `2026_11_18_101847_create_product_images_table.php`, `Product.php`, `ProductFactory.php`, `StoreProductRequest.php`, `UpdateProductRequest.php`, `ProductService.php`, `ProductImageOptimizationService.php`, `ProductImportHandler.php`, `ProductController.php`, `pages/admin/products/components/product-form.tsx`, `AdminProductTest.php`, `ProductImageTest.php`.
- [x] **Katalog Beranda, Detail Produk, Pencarian, Filter Lanjutan, & Sortir** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `HomeController.php`, `ProductService.php` (filter `category`, `search`, `availability`, `min_price`, `max_price`, `best_seller`, `on_discount`, `sort`, serta `views_count` & harga promo efektif `PricingEngineService`), `pages/home/index.tsx`, `pages/products/components/product-info-panel.tsx`, `HomeCatalogTest.php`.
- [x] **Diskon Hari Tertentu (`scheduled_discounts` & `PricingEngineService`)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_12_07_000002_create_promotion_tables.php`, `DiscountType.php`, `ScheduledDiscount.php`, `ScheduledDiscountPolicy.php`, `ScheduledDiscountFactory.php`, `PromotionSeeder.php`, `PricingEngineServiceInterface.php`, `PricingEngineService.php`, `ScheduledDiscountServiceInterface.php`, `ScheduledDiscountService.php`, `AdminScheduledDiscountController.php`, `StoreScheduledDiscountRequest.php`, `UpdateScheduledDiscountRequest.php`, `routes/promotion/promotion.php`, integrasi `ProductService`/`CartService`/`CheckoutService`, `pages/admin/promotions/scheduled-discounts/*`, `components/app-sidebar.tsx`, `ScheduledDiscountTest.php`.
- [x] **Voucher Belanja Dinamis (`vouchers` & `voucher_usages`)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_12_07_000002_create_promotion_tables.php`, `VoucherTargetType.php`, `Voucher.php`, `VoucherUsage.php`, `VoucherPolicy.php`, `VoucherFactory.php`, `PromotionSeeder.php`, `VoucherServiceInterface.php`, `VoucherService.php` (`lockForUpdate()` redeem & idempotent restore), `AdminVoucherController.php`, `CheckoutVoucherController.php` (`POST /checkout/vouchers/validate`), `StoreVoucherRequest.php`, `UpdateVoucherRequest.php`, `ValidateVoucherRequest.php`, `CheckoutService.php`, `AdminOrderService.php`, `pages/admin/promotions/vouchers/*`, `pages/customer/checkout/index.tsx`, `VoucherTest.php`, `MidtransCheckoutTest.php`.

### Fase 3 — Keranjang, Pengiriman Kurir, & Pembayaran Digital
- [x] **Keranjang Belanja Terpadu (Database, Guest Merge, & Stepper Stok)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_21_000001_create_carts_table.php`, `Cart.php`, `CartItem.php`, `CartService.php`, `CartController.php`, `routes/cart/cart.php`, `pages/customer/cart/index.tsx`, `CartTest.php`.
- [x] **Checkout Terpadu, Penguncian Stok Atomik, Idempotency, Pre-order Dispatch, & Auto-Expire Cron** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_22_000002_create_orders_tables.php`, `2026_12_01_000001_add_midtrans_payment_tables_and_columns.php`, `2026_12_05_000001_refactor_orders_and_payment_attempts_for_gateway_abstraction.php`, `2026_12_07_000002_create_promotion_tables.php` (`has_preorder`, `estimated_dispatch_date`, `voucher_id`, `voucher_code`, `order_items.scheduled_discount_id`), `CheckoutService.php`, `CheckoutController.php`, `ExpireUnpaidOrdersCommand.php`, `routes/console.php`, `pages/customer/checkout/index.tsx`, `MidtransCheckoutTest.php`, `ScheduledDiscountTest.php`, `VoucherTest.php`.
- [x] **Pembayaran Digital (Midtrans Snap & Core API + Abstraksi Gateway + Mock Dev + COD)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `config/payment.php`, `PaymentAttempt.php`, `PaymentWebhookLog.php`, `PaymentGatewayInterface.php`, `PaymentGatewayManager.php`, `MidtransGateway.php`, `MockPaymentGateway.php`, `PaymentController.php`, `PaymentWebhookController.php`, `routes/api.php`, `routes/payment/payment.php`, `pages/customer/payment/index.tsx`, `MidtransCheckoutTest.php`, `PaymentGatewayTest.php`.
  - **Catatan Operasional:** Menunggu approval kredensial Midtrans aktif; alur end-to-end sudah dapat diuji secara penuh melalui `PAYMENT_GATEWAY=mock` (diblokir otomatis di `production`). Pencatatan buku besar `financial_ledgers` otomatis saat `paid` masuk celah Fase 6.
- [-] **Pengiriman Kurir Terintegrasi (Paxel, Lalamove, GoSend) & Hitung Ongkir Otomatis** — `DB ✗ | BE ~ | FE ~ | Test ~`
  - **Bukti:** `CheckoutService::SHIPPING_OPTIONS` (`sameday` Rp12.000, `instant` Rp20.000, `pickup` Rp0), `pages/customer/checkout/index.tsx`.
  - **Celah (`PRD 3.5`, `TDD 4.3`):** Tarif pengiriman masih **100% flat hardcoded**. Belum ada `ShippingProviderInterface`, `ShippingAggregatorService`, driver `PaxelDriver`/`LalamoveDriver`/`GoSendDriver`, endpoint XHR hitung ongkir dari koordinat Head Office → Customer, webhook `POST /api/webhooks/shipping/{provider}`, serta kolom `orders.shipping_booking_id` & `orders.tracking_url`.

### Fase 4 — Pemrosesan Pesanan, Retur, & Ulasan
- [-] **Manajemen Pesanan Admin (Daftar, Detail, Konfirmasi, Resi, Catatan Internal, Invoice PDF, Ekspor)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_22_100001_add_admin_operational_tables_and_columns.php`, `OrderInternalNote.php`, `AdminOrderService.php`, `AdminOrderController.php`, `routes/order/order.php`, `pages/admin/orders/index.tsx`, `show.tsx`, `AdminOrderTest.php`.
  - **Celah (`PRD 3.5`, `TDD 4.2`):** Aksi kirim (`POST /admin/orders/{order}/ship`) masih berupa input kurir & nomor resi **manual**, belum terhubung ke aksi **Panggil Kurir** otomatis via API ekspedisi (`createBooking()`). Selain itu, filter `payment_method` pada `ExportOrderRequest` & toolbar Admin Orders masih menggunakan `['qris', 'bank_transfer', 'cod']` dan belum mencakup `'online'`.
- [-] **Riwayat Pesanan, Pelacakan, Batal, Konfirmasi Diterima, & Beli Lagi (Pelanggan)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `CustomerOrderService.php`, `CustomerOrderController.php`, `routes/customer/account.php`, `pages/customer/orders/index.tsx`, `CustomerOrderTest.php`.
  - **Celah (`PRD 3.5`):** Riwayat pelacakan (`order_status_histories`) baru diperbarui secara manual oleh Admin/sistem—belum menerima pembaruan status real-time dari webhook kurir maupun menampilkan `tracking_url` live driver.
- [ ] **Pengembalian Barang (Retur) & Resolusi (Customer + Head Office)** — `DB ✗ | BE ✗ | FE ✗ | Test ✗`
  - **Celah (`PRD 3.7 & 4.2`, `TDD 2.3 D.1 & 4.4`):** Belum ada tabel `return_requests` & `return_request_items`, enum/model/service/controller/rute (`/customer/orders/{order}/returns`, `/admin/returns`), unggah bukti foto/video, maupun UI keputusan Head Office (Refund/Tukar Barang).
- [-] **Ulasan & Penilaian Pelanggan + Moderasi Admin** — `DB ~ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_18_101848_create_product_reviews_table.php`, `2026_11_22_100002_add_moderation_columns_to_product_reviews_table.php`, `ProductReview.php`, `CustomerOrderService::submitItemReview()`, `AdminReviewService.php`, `AdminReviewController.php`, `routes/review/review.php`, `pages/admin/reviews/index.tsx`, `pages/products/components/product-reviews.tsx`, `CustomerOrderTest.php`, `AdminReviewTest.php`.
  - **Celah (`PRD 3.8`):** Submit rating 1–5, komentar, recalculation `products.rating_avg`, balasan resmi, dan moderasi sembunyikan sudah jalan penuh, tetapi **belum mendukung unggah foto produk** pada ulasan pelanggan.

### Fase 5 — Layanan Chat Langsung (Pelanggan ↔ Head Office)
- [-] **Ruang Chat Dua Arah (`usePoll`), Lampiran Foto, Referensi Pesanan, Quick Replies, & Floating Widget** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `2026_11_30_000001_create_chat_tables.php`, `Conversation.php`, `Message.php`, `ChatQuickReply.php`, `ChatService.php`, `CustomerChatController.php`, `AdminChatController.php`, `routes/chat/chat.php`, `pages/customer/chat/index.tsx`, `pages/admin/chat/index.tsx`, `ChatTest.php`.
  - **Celah (`PRD 3.6`, `TDD 2.3 D.3`):** Tabel `messages` baru mendukung `attached_order_id` (referensi **pesanan**), belum memiliki kolom `attached_product_id` (referensi **produk** dari halaman detail produk ke ruang chat).

### Fase 6 — Dashboard & Laporan Operasional Menyeluruh
- [x] **Dashboard Operasional Harian (`/admin/dashboard`)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `AdminDashboardService.php`, `AdminDashboardController.php`, `routes/dashboard/dashboard.php`, `pages/admin/dashboard/index.tsx`, `DashboardTest.php`.
- [x] **Laporan Operasional & Keuangan Terpusat (`/admin/reports`) & Ekspor Latar Belakang (PDF, XLSX Multi-Sheet, CSV)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
  - **Bukti:** `AdminReportService.php`, `ReportPeriodResolver.php`, `AdminReportExportService.php`, `AdminReportController.php`, `routes/report/report.php`, `NotificationService.php`, `NotificationController.php`, `routes/notification/notification.php`, `pages/admin/reports/index.tsx`, `AdminReportTest.php`, `NotificationTest.php`.
  - **Catatan Penyelarasan:** Filter `payment_method` pada `ExportAdminReportRequest` & `AdminReportService` masih memakai daftar lama `['qris', 'bank_transfer', 'cod']` dan perlu ditambah `'online'`.
- [ ] **Buku Besar Keuangan (`financial_ledgers` & `/admin/finance`)** — `DB ✗ | BE ✗ | FE ✗ | Test ✗`
  - **Celah (`TDD 1.3 A.1, 2.3 D.4, & 4.2`):** Belum ada tabel `financial_ledgers`, pencatatan mutasi `Credit`/`Debit` otomatis saat pembayaran `paid` atau `refund`, rute `/admin/finance`, maupun halaman buku besar Admin.

---

## 4. Deviasi Arsitektur & Fitur Tambahan (Di Luar / Berevolusi dari PRD & TDD v1.0.0)

1. **Abstraksi Payment Gateway Bebas Vendor Lock-In (Melampaui `TDD.md`):**
   - `TDD.md` masih menulis `MidtransService`, `orders.midtrans_*`, dan `POST /api/webhooks/midtrans`.
   - Implementasi aktual telah berevolusi ke **Ports & Adapters**: `config/payment.php`, `PaymentGatewayInterface`, `PaymentGatewayManager`, `MidtransGateway` (mendukung *Multiple Server Keys*, `Signature Secret Key`, 3DS, & diagnostik `401`/`403`), `MockPaymentGateway` (khusus dev/staging), tabel `payment_attempts` & `payment_webhook_logs`, kolom netral `orders.payment_provider`/`payment_reference`/`provider_transaction_id`/`payment_redirect_url`, serta rute universal `POST /api/webhooks/payments/{provider}`.
2. **Fitur Tambahan pada Modul Chat:**
   - Penambahan `FloatingChatWidget` di storefront, manajemen *Quick Replies* berbasis database (`chat_quick_replies`), serta opsi sembunyikan nama admin saat membalas pelanggan.
3. **Pengayaan Storefront & Infrastruktur:**
   - Seksi FAQ vertikal di beranda (`home-faq-section.tsx`), pipeline optimasi gambar WebP (`ProductImageOptimizationService`), cron penjadwalan pembatalan otomatis `orders:expire-unpaid` tiap 5 menit, dan konfigurasi Docker production.
4. **Ketidakselarasan Filter `payment_method` di Admin:**
   - Checkout baru menyimpan `payment_method = 'online' | 'cod'`, sedangkan validasi/filter di `ExportOrderRequest`, `ExportAdminReportRequest`, `AdminOrderService`, dan `AdminReportService` masih menggunakan `['qris', 'bank_transfer', 'cod']`.

---

## 5. AI Next-Task Queue (Prioritas Kerja Berikutnya)

> Di sesi berikutnya, cukup instruksikan: ***"Kerjakan Prioritas #1 dari @PROGRESS.md"*** (atau nomor prioritas yang diinginkan).

1. **Prioritas #1 — Penyelarasan Filter `payment_method = 'online'` di Admin Orders, Reports, & Dashboard**
   - **Alasan:** *Quick win* lintas-modul agar seluruh pesanan pembayaran online baru (`Midtrans` / `Mock`) muncul akurat pada filter, grafik, dan ekspor Admin.
   - **Referensi:** `PRD.md` Bab 3.9 • `TDD.md` Bab 4.5 (`AdminOrderService`, `AdminReportService`, `ExportOrderRequest`, `ExportAdminReportRequest`).
2. **Prioritas #2 — Integrasi Multi-Kurir Real (Paxel, Lalamove, GoSend) & Tombol Panggil Kurir**
   - **Alasan:** Seluruh fondasi prasyarat (`office_settings`, koordinat `user_addresses`, & dimensi paket produk) kini 100% selesai! Siap mengganti tarif flat hardcoded di `CheckoutService::SHIPPING_OPTIONS` dengan `ShippingProviderInterface`, `ShippingAggregatorService`, XHR hitung ongkir (`useHttp`), aksi **Panggil Kurir** (`createBooking`), kolom `shipping_booking_id`/`tracking_url`, dan webhook `POST /api/webhooks/shipping/{provider}`.
   - **Referensi:** `PRD.md` Bab 3.5 • `TDD.md` Bab 1.3 A.3, 2.3 C.2, & 4.3.
3. **Prioritas #3 — Modul Pengembalian Barang (Retur) & Resolusi (`return_requests`)**
   - **Alasan:** Menutup celah terbesar Fase 4: pengajuan retur pelanggan dengan unggah bukti foto/video (`Refund` / `Exchange`), state machine persetujuan/penolakan Head Office di `/admin/returns`, hingga pencatatan resolusi.
   - **Referensi:** `PRD.md` Bab 3.7 & 4.2 • `TDD.md` Bab 1.3 A.1, 2.3 D.1, & 4.4.
4. **Prioritas #4 — Buku Besar Keuangan (`financial_ledgers`) & Penutup Gap Kecil Fase 4–5**
   - **Alasan:** Menuntaskan Fase 4, 5, dan 6 menuju 100%: tabel `financial_ledgers` + mutasi otomatis saat `paid`/`refund` + halaman `/admin/finance`, unggah foto ulasan pelanggan (`product_reviews`), dan lampiran referensi produk di chat (`messages.attached_product_id`).
   - **Referensi:** `PRD.md` Bab 3.6, 3.8, 3.9 • `TDD.md` Bab 1.3 A.1, 2.3 D.3, & D.4.
