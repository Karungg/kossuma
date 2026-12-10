# Progress & Audit Proyek — Kossuma E-Commerce Platform

> **Panduan Audit Inkremental untuk AI Sesi Berikutnya:**
> Baca `Commit Terakhir Diaudit` di bawah, jalankan `git log <commit>..HEAD --stat`, audit ulang hanya modul yang berubah, lalu perbarui tabel ringkasan, checklist 4-layer, dan _AI Next-Task Queue_ di dokumen ini.

---

## 1. Metadata Audit

| Metadata                    | Detail                                                                                                                                                               |
| :-------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Tanggal Audit**           | 10 Desember 2026                                                                                                                                                     |
| **Branch**                  | `main`                                                                                                                                                               |
| **Commit Terakhir Diaudit** | `007a509` _(+ perubahan working tree: Fase 5 selesai 100% — Lampiran Referensi Produk pada Chat `messages.attached_product_id`)_                                     |
| **Dokumen Acuan**           | [PRD.md](PRD.md) (Bab 3 & Bab 7: Fase 1–6) • [TDD.md](TDD.md) • [DESIGN.md](DESIGN.md)                                                                               |
| **Status Test Terakhir**    | `php artisan test --compact`: **179 passed / 179 tests (2.362 assertions)** • PHPStan Fase 5 Chat: **0 errors** • `npm run types:check` & `npm run build`: **Lulus** |

---

## 2. Ringkasan Progres per Fase

| Fase       | Fokus                                             | Selesai (`[x]`) | Parsial (`[-]`) | Belum (`[ ]`) | Estimasi % | Status             |
| :--------- | :------------------------------------------------ | :-------------: | :-------------: | :-----------: | :--------: | :----------------- |
| **Fase 1** | Fondasi, Akun, Alamat, & Identitas Visual         |        4        |        0        |       0       |  **100%**  | Selesai            |
| **Fase 2** | Katalog Produk, Kategori, & Promosi               |        5        |        0        |       0       |  **100%**  | Selesai            |
| **Fase 3** | Keranjang, Pengiriman Kurir, & Pembayaran Digital |        4        |        0        |       0       |  **100%**  | Selesai            |
| **Fase 4** | Pemrosesan Pesanan, Retur, & Ulasan               |        4        |        0        |       0       |  **100%**  | Selesai            |
| **Fase 5** | Layanan Chat Langsung (Pelanggan ↔ Head Office)   |        1        |        0        |       0       |  **100%**  | Selesai            |
| **Fase 6** | Dashboard, Laporan Operasional, & Buku Besar      |        2        |        0        |       1       |  **70%**   | Berjalan           |
| **Total**  | **Keseluruhan Platform (21 Item Fitur)**          |     **20**      |      **0**      |     **1**     |  **~97%**  | **Hampir Rampung** |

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
- [x] **Pengiriman Kurir Terintegrasi (Abstraksi Vendor-Agnostik KiriminAja + Mock Dev + Ambil di Koperasi) & Hitung Ongkir Otomatis** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `config/shipping.php`, `.env.example`, `2026_11_22_000002_create_orders_tables.php` (`shipping_provider`, `shipping_courier_code`, `shipping_service_code`, `shipping_booking_id`, `tracking_url`), `2026_12_08_000001_create_shipping_webhook_logs_table.php`, `ShippingEventStatus.php`, `ShippingGatewayException.php`, `ShippingWebhookLog.php`, `ShippingGatewayInterface.php`, `ShippingServiceInterface.php`, `ShippingGatewayManager.php`, `KiriminAjaGateway.php`, `MockShippingGateway.php`, `ShippingService.php`, `ShippingQuoteRequest.php`, `ShippingRateData.php`, `ShippingBookingPayload.php`, `ShippingBookingResult.php`, `NormalizedShippingEvent.php`, `CalculateShippingRatesRequest.php`, `CheckoutShippingController.php` (`POST /checkout/shipping/rates`), `ShippingWebhookController.php` (`POST /api/webhooks/shipping/{provider}`), `CheckoutService.php`, `CheckoutVoucherController.php`, `AdminOrderService.php` (`bookCourier()`), `AdminOrderController.php` (`POST /admin/orders/{order}/book-courier`), `pages/customer/checkout/index.tsx`, `pages/admin/orders/show.tsx`, `pages/admin/orders/components/order-actions-card.tsx`, `pages/customer/orders/components/order-tracking-dialog.tsx`, `ShippingGatewayTest.php`.
    - **Catatan Operasional:** Siap produksi dengan `SHIPPING_GATEWAY=kiriminaja` (+ `KIRIMINAJA_API_KEY` & `KIRIMINAJA_WEBHOOK_SECRET`) dan dapat diuji lokal secara penuh melalui `SHIPPING_GATEWAY=mock` (jarak Haversine + berat volumetrik, otomatis diblokir di `production`). Opsi `pickup:store` (Ambil Sendiri di Koperasi, Rp0) bersifat vendor-independen dan tetap tersedia jika gateway eksternal sedang gangguan.

### Fase 4 — Pemrosesan Pesanan, Retur, & Ulasan

- [x] **Manajemen Pesanan Admin (Daftar, Detail, Konfirmasi, Panggil Kurir, Resi, Catatan Internal, Invoice PDF, Ekspor)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `2026_11_22_100001_add_admin_operational_tables_and_columns.php`, `OrderInternalNote.php`, `AdminOrderService.php` (termasuk `bookCourier()`, pembatalan booking otomatis, & filter `payment_method = 'online'`), `ExportOrderRequest.php`, `AdminOrderController.php` (`POST /admin/orders/{order}/book-courier`), `routes/order/order.php`, `pages/admin/orders/index.tsx`, `show.tsx`, `order-actions-card.tsx`, `order-index-toolbar.tsx`, `AdminOrderTest.php`, `ShippingGatewayTest.php`.
- [x] **Riwayat Pesanan, Pelacakan Live Webhook, Batal, Konfirmasi Diterima, & Beli Lagi (Pelanggan)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `CustomerOrderService.php` (`shippingProvider`, `shippingBookingId`, `trackingUrl`, `latestReturn`, `canRequestReturn`), `CustomerOrderController.php`, `ShippingService::handleGatewayWebhook()`, `routes/customer/account.php`, `routes/api.php`, `pages/customer/orders/index.tsx`, `pages/customer/orders/components/order-card.tsx`, `order-tracking-dialog.tsx`, `CustomerOrderTest.php`, `ShippingGatewayTest.php`.
- [x] **Pengembalian Barang (Retur) & Resolusi (Customer + Head Office)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `config/order.php`, `2026_12_10_000001_create_return_requests_tables.php`, `ReturnReasonCategory.php`, `ReturnResolutionType.php`, `ReturnStatus.php`, `ReturnRequest.php`, `ReturnRequestItem.php`, `ReturnRequestFactory.php`, `ReturnRequestItemFactory.php`, `ReturnRequestPolicy.php`, `OrderPolicy::requestReturn()`, `ReturnOrderServiceInterface.php`, `ReturnOrderService.php`, `ReturnRequestSubmittedNotification.php`, `ReturnRequestUpdatedNotification.php`, `StoreReturnRequest.php`, `SubmitReturnShipmentRequest.php`, `ApproveReturnRequest.php`, `RejectReturnRequest.php`, `ResolveReturnRequest.php`, `CustomerReturnController.php`, `AdminReturnController.php`, `routes/return/return.php`, `routes/customer/account.php`, `pages/customer/orders/components/order-return-dialog.tsx`, `pages/customer/returns/index.tsx`, `pages/admin/returns/index.tsx`, `pages/admin/returns/show.tsx`, `components/app-sidebar.tsx`, `ReturnOrderTest.php`.
- [x] **Ulasan & Penilaian Pelanggan (Rating, Komentar, & Unggah Foto WebP) + Moderasi Admin** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `2026_11_18_101848_create_product_reviews_table.php` (`photos`), `2026_11_22_100002_add_moderation_columns_to_product_reviews_table.php`, `ProductReview.php` (`resolvePhotoUrls()`), `ProductImageOptimizationService.php`, `StoreOrderReviewRequest.php`, `CustomerOrderService::submitItemReview()`, `ProductService.php`, `AdminReviewService.php`, `AdminReviewController.php`, `routes/review/review.php`, `pages/customer/orders/components/order-review-dialog.tsx`, `pages/products/components/product-reviews.tsx`, `pages/admin/reviews/components/review-table.tsx`, `CustomerOrderTest.php`, `AdminReviewTest.php`.

### Fase 5 — Layanan Chat Langsung (Pelanggan ↔ Head Office)

- [x] **Ruang Chat Dua Arah (`usePoll`), Lampiran Foto, Referensi Pesanan & Produk, Quick Replies, & Floating Widget** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `2026_11_30_000001_create_chat_tables.php` (`attached_order_id`, `attached_product_id`), `Conversation.php`, `Message.php`, `ChatQuickReply.php`, `ChatServiceInterface.php`, `ChatService.php` (integrasi `PricingEngineServiceInterface` & pencarian produk/SKU di inbox), `SendCustomerMessageRequest.php`, `CustomerChatController.php`, `AdminChatController.php`, `routes/chat/chat.php`, `components/chat/chat-product-context-card.tsx`, `chat-message-list.tsx`, `chat-composer.tsx`, `floating-chat-widget.tsx`, `pages/products/components/purchase-action-pod.tsx`, `pages/customer/chat/index.tsx`, `pages/admin/chat/index.tsx`, `ChatTest.php`.

### Fase 6 — Dashboard & Laporan Operasional Menyeluruh

- [x] **Dashboard Operasional Harian (`/admin/dashboard`)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `AdminDashboardService.php`, `AdminDashboardController.php`, `routes/dashboard/dashboard.php`, `pages/admin/dashboard/index.tsx`, `DashboardTest.php`.
- [x] **Laporan Operasional & Keuangan Terpusat (`/admin/reports`) & Ekspor Latar Belakang (PDF, XLSX Multi-Sheet, CSV)** — `DB ✓ | BE ✓ | FE ✓ | Test ✓`
    - **Bukti:** `AdminReportService.php` (sudah mendukung `payment_method = 'online'`), `ReportPeriodResolver.php`, `AdminReportExportService.php`, `ExportAdminReportRequest.php`, `AdminReportController.php`, `routes/report/report.php`, `NotificationService.php`, `NotificationController.php`, `routes/notification/notification.php`, `pages/admin/reports/index.tsx`, `AdminReportTest.php`, `NotificationTest.php`.
- [ ] **Buku Besar Keuangan (`financial_ledgers` & `/admin/finance`)** — `DB ✗ | BE ✗ | FE ✗ | Test ✗`
    - **Celah (`TDD 1.3 A.1, 2.3 D.4, & 4.2`):** Belum ada tabel `financial_ledgers`, pencatatan mutasi `Credit`/`Debit` otomatis saat pembayaran `paid` atau `refund`, rute `/admin/finance`, maupun halaman buku besar Admin.

---

## 4. Deviasi Arsitektur & Fitur Tambahan (Di Luar / Berevolusi dari PRD & TDD v1.0.0)

1. **Abstraksi Payment Gateway Bebas Vendor Lock-In (Melampaui `TDD.md`):**
    - `TDD.md` masih menulis `MidtransService`, `orders.midtrans_*`, dan `POST /api/webhooks/midtrans`.
    - Implementasi aktual telah berevolusi ke **Ports & Adapters**: `config/payment.php`, `PaymentGatewayInterface`, `PaymentGatewayManager`, `MidtransGateway` (mendukung _Multiple Server Keys_, `Signature Secret Key`, 3DS, & diagnostik `401`/`403`), `MockPaymentGateway` (khusus dev/staging), tabel `payment_attempts` & `payment_webhook_logs`, kolom netral `orders.payment_provider`/`payment_reference`/`provider_transaction_id`/`payment_redirect_url`, serta rute universal `POST /api/webhooks/payments/{provider}`.
2. **Abstraksi Shipping Gateway Bebas Vendor Lock-In (Melampaui `TDD.md`):**
    - Selaras dengan arsitektur Payment Gateway, integrasi ekspedisi tidak mengunci ke satu API kurir tunggal, melainkan memakai **Canonical Ports & Adapters**: `config/shipping.php`, `ShippingGatewayInterface`, `ShippingGatewayManager`, adapter utama `KiriminAjaGateway` (cakupan GoSend, Paxel, JNE, J&T, SiCepat via satu integrasi), `MockShippingGateway` (simulasi dev Haversine + volumetrik, otomatis diblokir di `production`), tabel `shipping_webhook_logs`, kolom netral `orders.shipping_provider`/`shipping_courier_code`/`shipping_service_code`/`shipping_booking_id`/`tracking_url`, serta rute universal `POST /api/webhooks/shipping/{provider}`. Berpindah vendor di masa depan cukup menambah 1 class adapter dan mengubah `SHIPPING_GATEWAY` di `.env` tanpa merombak database, checkout, maupun UI.
3. **Fitur Tambahan pada Modul Chat:**
    - Penambahan `FloatingChatWidget` di storefront, manajemen _Quick Replies_ berbasis database (`chat_quick_replies`), serta opsi sembunyikan nama admin saat membalas pelanggan.
4. **Pengayaan Storefront & Infrastruktur:**
    - Seksi FAQ vertikal di beranda (`home-faq-section.tsx`), pipeline optimasi gambar WebP (`ProductImageOptimizationService`, digunakan bersama oleh Produk, Foto Ulasan, & Bukti Retur), cron penjadwalan pembatalan otomatis `orders:expire-unpaid` tiap 5 menit, dan konfigurasi Docker production.

---

## 5. AI Next-Task Queue (Prioritas Kerja Berikutnya)

> Di sesi berikutnya, cukup instruksikan: **_"Kerjakan Prioritas #1 dari @PROGRESS.md"_** (atau nomor prioritas yang diinginkan).

1. **Prioritas #1 — Penuntasan Fase 6: Buku Besar Keuangan (`financial_ledgers` & `/admin/finance`)**
    - **Alasan:** Menuntaskan **Fase 6 → 100%** (dan keseluruhan platform 100%): tabel `financial_ledgers`, pencatatan mutasi `Credit`/`Debit` otomatis saat pembayaran `paid` atau penyelesaian retur `Refunded`, serta halaman buku besar Admin `/admin/finance`.
    - **Referensi:** `PRD.md` Bab 3.9 • `TDD.md` Bab 1.3 A.1, 2.3 D.4, & 4.4.
