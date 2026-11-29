# Technical Design Document (TDD): Kossuma E-Commerce Platform

- **Document Version:** 1.0.0
- **Status:** Active / Technical Specification
- **Architecture Pattern:** Native Laravel Directory Structure (Organized by Specific Feature Modules across Backend, Database, and Frontend — Single-Store Centralized by Head Office)
- **Target Stack:** PHP 8.5 / Laravel 13 / MySQL 8.0+ (or PostgreSQL) / Inertia.js v3 (React 19 + TypeScript) / Tailwind CSS v4 / Laravel Fortify (2FA & Passkeys) / Laravel Wayfinder / Spatie Permission (UUID) / Pest v5 / PHPStan (Larastan) / Laravel Pint
- **Accent Brand Color:** `#7D3394` (Kossuma Royal Purple) & `#DC2626` (Price Highlight)
- **Reference Documents:** [PRD.md](PRD.md) (High-Level Product Requirements), [DESIGN.md](DESIGN.md) (UI/UX Design System), & [AGENTS.md](AGENTS.md) (Laravel Boost Rules)

---

## 1. Foundational Architecture & Coding Guidelines

Following the curated **Laravel Boost Guidelines** ([AGENTS.md](AGENTS.md)), all code generated for this codebase MUST adhere strictly to the following standards:

### 1.1. Application Structure (Modul Spesifik Per Fitur)
Aplikasi ini menggunakan struktur folder standar Laravel (`app/`, `database/`, `resources/js/`), diorganisir secara spesifik berdasarkan **Nama Modul Fitur** pada domain Kossuma (`User`, `OfficeSetting`, `Category`, `Product`, `Promotion`, `Cart`, `Order`, `Payment`, `Shipping`, `ReturnOrder`, `Review`, `Chat`, `Finance`, `Report`, `Notification`, `Dashboard`):

- **Backend (`app/`):** Controllers, Models, Enums, Contracts, Services, Jobs, Policies, Observers, Resources, dan Requests dikelompokkan dalam subfolder Modul Fitur (misal: `app/Models/Product/Product.php`, `app/Contracts/Order/AdminOrderServiceInterface.php`, `app/Services/Order/AdminOrderService.php`, `app/Services/Report/AdminReportService.php`, `app/Jobs/Report/GenerateOperationalReportExportJob.php`, `app/Services/Payment/MidtransService.php`, `app/Services/Shipping/ShippingAggregatorService.php`).
- **Database (`database/`):** Factories dan Seeders dikelompokkan dalam subfolder Modul Fitur (`Category/`, `Product/`, `Order/`, `Promotion/`, `ReturnOrder/`, `Review/`, `Chat/`, `Finance/`).
- **Frontend (`resources/js/`):** Halaman Inertia v3 (`resources/js/pages/`) dan komponen UI lokal dikelompokkan berdasarkan gerbang peran dan Modul Fitur (`resources/js/pages/home/`, `resources/js/pages/products/`, `resources/js/pages/customer/`, `resources/js/pages/admin/`, `resources/js/pages/auth/`, `resources/js/pages/settings/`).

---

### 1.2. Model Attributes, Database Transactions, & PHP 8.5 Conventions
- Gunakan PHP 8 Class Attributes (`#[Fillable([...])]`, `#[Hidden([...])]`, `#[UsePolicy(...)]`, `#[ObservedBy([...])]`) pada Model Eloquent sesuai standar Laravel 13 pada `app/Models/User.php` (menggunakan `HasUuids` untuk primary key `users.id`).
- Gunakan **PHP 8.5 strict typing**, constructor property promotion (`public readonly`), explicit return types, TitleCase untuk Enum keys (`OrderStatus::PendingPayment`, `OrderStatus::Processing`, `NotificationCategory::Order`), dan jalankan Pint formatter (`vendor/bin/pint --dirty --format agent`) serta PHPStan (`vendor/bin/phpstan analyse`).
- **Database Transactions & Locking:** Operasi pengurangan stok, pembuatan order, pembatalan/auto-restock, dan pencatatan mutasi buku besar **WAJIB** menggunakan `DB::transaction()` dan `lockForUpdate()` untuk mencegah *race condition* (*overselling*).
- **Monetary Values (`BIGINT`):** Seluruh nilai mata uang (harga produk, diskon, ongkos kirim, biaya layanan, refund, saldo kas) **WAJIB** bertipe `BIGINT` (satuan Rupiah penuh tanpa desimal mengambang, contoh: `150000` untuk `Rp150.000`).

---

### 1.3. Dual-Gate Routing Scheme & Frontend Architecture (Inertia v3 + React 19 + Wayfinder)

#### A. Skema Rute Dua Gerbang Utama & Webhook Eksternal
Sistem memisahkan navigasi dan hak akses menjadi dua gerbang peran utama plus gerbang webhook eksternal:

1. **Gerbang Head Office / Admin Kossuma (`/admin/*` — middleware `['auth', 'verified', 'role:Admin']`):**
   - `routes/dashboard/dashboard.php`:
     - `GET /admin/dashboard` (`admin.dashboard`) → `pages/admin/dashboard/index.tsx`
   - `routes/category/category.php`:
     - `GET/POST/PUT/DELETE /admin/categories` (`admin.categories.*`), `DELETE /admin/categories/bulk-destroy`, `POST /admin/categories/export` → `pages/admin/categories/*`
   - `routes/product/product.php`:
     - `GET/POST/PUT/DELETE /admin/products` (`admin.products.*`), impor katalog, hapus massal, & ekspor latar belakang → `pages/admin/products/*`
   - `routes/promotion/promotion.php`:
     - `GET/POST/PUT/DELETE /admin/scheduled-discounts` (`admin.scheduled-discounts.*`) & `/admin/vouchers` (`admin.vouchers.*`) → `pages/admin/promotions/*`
   - `routes/order/order.php`:
     - `GET /admin/orders` (`admin.orders.index`), `GET /admin/orders/{order}` (`admin.orders.show`), `GET /admin/orders/{order}/invoice` (`admin.orders.invoice`), `POST /admin/orders/{order}/confirm-payment`, `POST /admin/orders/{order}/ship`, `POST /admin/orders/{order}/tracking`, `POST /admin/orders/{order}/complete`, `POST /admin/orders/{order}/cancel`, `POST /admin/orders/{order}/internal-notes`, `POST /admin/orders/export` → `pages/admin/orders/*`
   - `routes/return/return.php`:
     - `GET/POST /admin/returns` (`admin.returns.*`) — peninjauan & keputusan pengembalian barang (retur) → `pages/admin/returns/*`
   - `routes/review/review.php`:
     - `GET /admin/reviews` (`admin.reviews.index`), moderasi tampil/sembunyikan, balasan resmi Head Office, & ekspor → `pages/admin/reviews/index.tsx`
   - `routes/report/report.php`:
     - `GET /admin/reports` (`admin.reports.index`) & `POST /admin/reports/export` (`admin.reports.export`) → `pages/admin/reports/index.tsx`
   - `routes/chat/chat.php`:
     - `GET/POST /admin/chat` (`admin.chat.*`) — layanan pesan langsung dengan Pelanggan → `pages/admin/chat/*`
   - `routes/finance/finance.php` & `routes/office/office.php`:
     - Buku besar keuangan (`/admin/finance`) & pengaturan profil/titik koordinat gerai Head Office (`/admin/office-settings`).

2. **Gerbang Publik & Pelanggan (`/`, `/products/*`, `/customer/*`):**
   - `routes/web.php`, `routes/cart/cart.php`, `routes/customer/account.php`:
     - `GET /` (`home`) → `pages/home/index.tsx` (Beranda, filter kategori, grid katalog 6 kolom muat bertahap 18 produk)
     - `GET /products/{slug}` (`products.show`) → `pages/products/show.tsx`
     - `GET /about` (`about`) & `GET /blog` (`blog`) → `pages/home/about.tsx`, `pages/home/blog.tsx`
     - `GET /cart` (`cart`) → `pages/customer/cart/index.tsx`
     - `GET /checkout` (`checkout`) & `GET /checkout/payment` (`checkout.payment`) → `pages/customer/checkout/index.tsx`, `pages/customer/payment/index.tsx`
     - `GET /customer/orders` & `GET /customer/orders/{order}` (`customer.orders.*`) → `pages/customer/orders/*`
     - `POST /customer/orders/{order}/returns` (`customer.returns.*`) & `POST /customer/orders/{order}/reviews` (`customer.reviews.*`)
     - `GET /chat` (`customer.chat.*`) → `pages/customer/chat/*`
     - `GET /customer/account`, `/settings/profile`, `/settings/security`, `/settings/appearance` → `pages/customer/account/*`, `pages/settings/*`

3. **Gerbang Notifikasi & Webhook Eksternal:**
   - `routes/notification/notification.php`: `GET /notifications`, `GET /notifications/{notification}/download` (`notifications.download`), `POST /notifications/{notification}/read`, `POST /notifications/read-all`, `DELETE /notifications/{notification}`.
   - Webhook bebas CSRF session browser namun wajib divalidasi dengan *cryptographic signature*:
     - `POST /api/webhooks/midtrans` (`webhooks.midtrans`)
     - `POST /api/webhooks/shipping/{provider}` (`webhooks.shipping`, mendukung `paxel`, `lalamove`, `gosend`)

#### B. Pembagian Komponen Global vs Lokal Modul
- **Komponen Global Shared (`resources/js/components/` & `resources/js/hooks/`):**
  - UI Primitives (`resources/js/components/ui/`): Button, Input, Select, Checkbox, Dialog, Label, Badge, Card, Tooltip, DropdownMenu, Tabs, Avatar, Separator, Sheet, Sidebar, Sonner.
  - App Layout Shell (`resources/js/layouts/`): `home-layout.tsx`, `auth/auth-simple-layout.tsx`, `app/app-sidebar-layout.tsx`, `app-header.tsx`, `app-sidebar.tsx`, `breadcrumbs.tsx`.
  - Generic Utility Components (`resources/js/components/`): `data-table/`, `notifications/notification-bell-sheet.tsx`, `input-error.tsx`, `password-input.tsx`.
  - Pendaftaran Layout (`resources/js/app.tsx`): Halaman `home/*`, `products/*`, `customer/*` mengembalikan `null` (menggunakan `HomeLayout` langsung); `auth/*` menggunakan `AuthLayout` (`AuthSimpleLayout`); `settings/*` menggunakan `[AppLayout, SettingsLayout]`; `admin/*` menggunakan `AppLayout` (`AppSidebarLayout`).
- **Komponen Lokal Modul (`resources/js/pages/{gate}/{module}/components/`):**
  - Komponen spesifik modul (`{module}-form.tsx`, `{module}-table.tsx`, `{module}-index-toolbar.tsx`, `report-filter-bar.tsx`, dll.) dan `types.ts` disimpan terisolasi di dalam folder modul masing-masing.
- **Typed Routing (Wayfinder):** **DILARANG KERAS** melakukan hardcode string URL pada React. Selalu impor dari `@/actions/` atau `@/routes/`:
  ```tsx
  import { index as adminReportsIndex } from '@/routes/admin/reports';
  import { show as showProduct } from '@/routes/products';
  ```
- **Inertia v3 Features:** Manfaatkan `useHttp` untuk kalkulasi ongkir XHR mandiri, `Inertia::defer()` untuk analitik berat, `usePoll` pada ruang chat, prefetching, dan `Inertia::flash('toast', ...)`.

---

### 1.4. Service Pattern Architecture (Interface & Implementation per Feature Module)
- **Skinny Controller:** Controller hanya menangani HTTP request/response, otorisasi (`Gate::authorize` / middleware `role:Admin`), validasi Form Request, delegasi ke Service Layer / Queue Job, dan mengembalikan `Inertia::render(...)`, redirect, atau file download.
- **Pemisahan Interface & Implementasi:**
  - Interface / Contract: `app/Contracts/{Module}/{Module}ServiceInterface.php`
  - Implementation: `app/Services/{Module}/{Module}Service.php`
  - Binding didaftarkan pada `AppServiceProvider::register()` dan diinjeksi via PHP 8.5 Constructor Property Promotion (`public readonly`).

---

## 2. Roles, ERD, & Database Schema Specifications

### 2.1. Roles & Access Boundaries
Menggunakan `spatie/laravel-permission` dengan primary key UUID (`Permission`, `Role`):

| Role | Domain & Scope | Batas Akses Teknis |
| :--- | :--- | :--- |
| **Admin (`HeadOffice`)** | Seluruh Operasional Kossuma (`/admin/*`) | Middleware `role:Admin`. Akses penuh atas kategori, produk, promosi/voucher, seluruh pesanan, pengembalian barang, moderasi ulasan, laporan operasional & ekspor, buku besar keuangan, chat pelanggan, dan pengaturan lokasi gerai pusat. |
| **Customer** | Storefront & Akun Pribadi (`/`, `/customer/*`) | Hanya dapat mengakses dan mengubah data miliknya sendiri (`$record->user_id === $user->id` yang divalidasi melalui Policy & Form Request). |

### 2.2. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ USER_ADDRESSES : has
    USERS ||--o{ ORDERS : places
    CATEGORIES ||--o{ PRODUCTS : categorizes
    PRODUCTS ||--o{ PRODUCT_IMAGES : has
    ORDERS ||--|{ ORDER_ITEMS : contains
    ORDERS ||--o{ ORDER_STATUS_HISTORIES : tracks
    ORDERS ||--o{ ORDER_INTERNAL_NOTES : logs
    ORDERS ||--o{ RETURN_REQUESTS : has
    ORDERS ||--o{ FINANCIAL_LEDGERS : records
    ORDER_ITEMS ||--o| PRODUCT_REVIEWS : reviewed_in
    CONVERSATIONS ||--|{ MESSAGES : contains
```

### 2.3. Spesifikasi Tabel Per Modul

#### A. Core User & Office Settings Modules

##### 1. `users`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `uuid` | PK | Primary Key UUID (`HasUuids`) |
| `name` | `string(150)` | Not Null | Nama lengkap pengguna |
| `email` | `string(255)` | Unique, Not Null | Email resmi (login credential) |
| `phone` | `string(30)` | Unique, Nullable, Index | Nomor telepon / WhatsApp aktif |
| `avatar_path` | `string(255)` | Nullable | Foto profil pengguna |
| `email_verified_at` | `timestamp` | Nullable | Waktu verifikasi email Fortify |
| `password` | `string(255)` | Not Null | Hash password |
| `two_factor_*` | `text/timestamp` | Nullable | Kolom autentikasi 2FA Fortify |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

##### 2. `user_addresses`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK, Auto Increment | Primary Key alamat |
| `user_id` | `uuid` | FK (`users.id`), Cascade | Pemilik alamat |
| `label` | `string(50)` | Not Null | Label alamat (Rumah, Kantor, dll.) |
| `recipient_name` | `string(150)` | Not Null | Nama penerima paket |
| `phone` | `string(30)` | Not Null | Nomor telepon penerima untuk kurir |
| `province_name` | `string(100)` | Not Null | Nama provinsi |
| `city_name` | `string(100)` | Not Null, Index | Nama kota / kabupaten |
| `district_name` | `string(100)` | Not Null | Nama kecamatan |
| `postal_code` | `string(10)` | Not Null, Index | Kode pos pengiriman |
| `full_address` | `text` | Not Null | Detail jalan, nomor rumah, RT/RW |
| `courier_notes` | `string(255)` | Nullable | Patokan lokasi untuk kurir |
| `latitude` | `decimal(10,8)` | Not Null | Koordinat lintang (GoSend/Lalamove) |
| `longitude` | `decimal(11,8)` | Not Null | Koordinat bujur (GoSend/Lalamove) |
| `is_default` | `boolean` | Default: `false` | Penanda alamat utama pelanggan |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

##### 3. `office_settings` (Profil & Titik Jemput Head Office Kossuma)
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK | Primary Key pengaturan pusat |
| `name` | `string(150)` | Not Null | Nama resmi gerai/gudang pusat Kossuma |
| `phone` | `string(30)` | Not Null | Nomor kontak penjemputan kurir & CS |
| `province_name` | `string(100)` | Not Null | Provinsi lokasi Head Office |
| `city_name` | `string(100)` | Not Null | Kota lokasi Head Office |
| `district_name` | `string(100)` | Not Null | Kecamatan lokasi Head Office |
| `postal_code` | `string(10)` | Not Null | Kode pos asal pengiriman |
| `full_address` | `text` | Not Null | Alamat lengkap titik jemput (*pickup point*) |
| `latitude` | `decimal(10,8)` | Not Null | Koordinat lintang titik jemput kurir |
| `longitude` | `decimal(11,8)` | Not Null | Koordinat bujur titik jemput kurir |
| `operating_hours` | `string(150)` | Nullable | Jam operasional gerai pusat |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

---

#### B. Catalog, Product, & Promotion Modules

##### 1. `categories`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK, Auto Increment | Primary Key kategori |
| `parent_id` | `bigint unsigned` | FK (`categories.id`), Nullable | Kategori induk (opsional) |
| `name` | `string(120)` | Not Null | Nama kategori |
| `slug` | `string(140)` | Unique, Not Null | URL slug kategori |
| `description` | `text` | Nullable | Deskripsi singkat kategori |
| `sort_order` | `integer` | Default: `0`, Index | Urutan tampil kategori |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

##### 2. `products` & `product_images`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK, Auto Increment | Primary Key produk |
| `category_id` | `bigint unsigned` | FK (`categories.id`), Index | Kategori produk |
| `name` | `string(200)` | Not Null, Fulltext | Nama produk |
| `slug` | `string(220)` | Unique, Not Null | URL slug produk |
| `sku` | `string(64)` | Nullable, Index | Kode SKU internal |
| `description` | `longText` | Not Null | Deskripsi lengkap produk |
| `price` | `bigint unsigned` | Not Null, Index | Harga jual aktif satuan (Rupiah) |
| `original_price` | `bigint unsigned` | Nullable | Harga normal sebelum diskon (Rupiah) |
| `unit_label` | `string(100)` | Nullable | Label satuan (misal: `1 Pack (Isi 10 Pcs)`) |
| `stock` | `integer unsigned` | Default: `0`, Index | Jumlah stok tersedia / kuota Pre-order |
| `is_preorder` | `boolean` | Default: `false`, Index | Penanda produk Pre-order |
| `preorder_days` | `smallint unsigned` | Nullable | Estimasi hari pengerjaan (`Pre-order [X] hari`) |
| `is_best_seller` | `boolean` | Default: `false`, Index | Penanda produk terlaris / Pilihan Kami |
| `weight_grams` | `integer unsigned` | Nullable | Berat satuan (gram) untuk kalkulasi kurir |
| `length_cm` / `width_cm` / `height_cm` | `smallint unsigned` | Default: `10` | Dimensi paket (cm) untuk volumetrik Paxel/Lalamove |
| `composition` | `text` | Nullable | Komposisi & bumbu rempah |
| `cooking_instructions` | `json` | Nullable | Array langkah saran penyajian praktis |
| `specifications` | `json` | Nullable | Array detail spesifikasi tambahan |
| `rating_avg` | `decimal(3,2)` | Default: `0.00`, Index | Rata-rata bintang ulasan produk |
| `reviews_count` | `integer unsigned` | Default: `0` | Jumlah ulasan produk |
| `sold_count` | `integer unsigned` | Default: `0`, Index | Jumlah unit terjual |
| `views_count` | `bigint unsigned` | Default: `0` | Jumlah kunjungan halaman produk |
| `is_active` | `boolean` | Default: `true`, Index | Status visibilitas produk |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

*Tabel `product_images`:* `id`, `product_id` (FK Cascade), `image_path` (`string(255)`), `alt` (`string(200)`, nullable), `label` (`string(120)`, nullable), `is_primary` (`boolean`), `sort_order` (`smallint`), `timestamps`.

##### 3. `scheduled_discounts` & `scheduled_discount_product`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK | Primary Key program diskon hari tertentu |
| `created_by` | `uuid` | FK (`users.id`) | Admin Head Office pembuat kampanye |
| `name` | `string(150)` | Not Null | Nama kampanye (misal: *Promo Jumat Berkah*) |
| `slug` | `string(170)` | Unique, Not Null | Slug kampanye |
| `discount_type` | `enum` | `Percentage`, `FixedAmount` | Jenis potongan harga |
| `discount_value` | `bigint unsigned` | Not Null | Nilai persen (1–99) atau nominal Rupiah |
| `max_discount_amount` | `bigint unsigned` | Nullable | Batas potongan maksimum jika `Percentage` |
| `applicable_days` | `json` | Not Null | Array hari aktif (`["Friday"]`, dll.) |
| `specific_dates` | `json` | Nullable | Opsional tanggal khusus (`["2026-11-25"]`) |
| `start_time` / `end_time` | `time` | `00:00:00` – `23:59:59` | Jam aktif pada hari tersebut |
| `starts_at` / `ends_at` | `timestamp` | Not Null, Index | Periode berlaku kampanye |
| `is_active` | `boolean` | Default: `true` | Status aktif kampanye |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

*Tabel Pivot `scheduled_discount_product`:* `id`, `scheduled_discount_id` (FK), `product_id` (FK), `quota_limit` (`int`, nullable), `sold_count` (`int`, default `0`).

##### 4. `vouchers` & `voucher_usages`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK | Primary Key voucher |
| `code` | `string(40)` | Unique, Not Null | Kode unik voucher (misal: `KOSSUMAHEMAT`) |
| `name` | `string(150)` | Not Null | Judul voucher |
| `target_type` | `enum` | `ProductPrice`, `ShippingCost` | Potongan harga barang atau ongkos kirim |
| `discount_type` | `enum` | `Percentage`, `FixedAmount` | Tipe kalkulasi potongan |
| `discount_value` | `bigint unsigned` | Not Null | Nilai potongan (% atau Rupiah) |
| `min_purchase_amount` | `bigint unsigned` | Default: `0` | Minimal belanja |
| `max_discount_amount` | `bigint unsigned` | Nullable | Potongan maksimal dalam Rupiah |
| `applicable_days` | `json` | Nullable | Hari tertentu voucher aktif (`null` = setiap hari) |
| `usage_limit` / `used_count` | `integer unsigned` | Nullable / Default `0` | Kuota total & jumlah terpakai |
| `per_user_limit` | `smallint unsigned` | Default: `1` | Batas pemakaian per akun pelanggan |
| `starts_at` / `expires_at` | `timestamp` | Not Null | Periode masa berlaku |
| `is_active` | `boolean` | Default: `true` | Status aktif voucher |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

---

#### C. Cart, Order, Payment (Midtrans), & Shipping (Paxel/Lalamove/GoSend) Modules

##### 1. `carts` & `cart_items`
- `carts`: `id`, `user_id` (UUID FK nullable), `session_id` (string nullable), `voucher_id` (FK nullable), `timestamps`.
- `cart_items`: `id`, `cart_id` (FK Cascade), `product_id` (FK Cascade), `quantity` (`int`), `note` (`string`, nullable), `timestamps`.

##### 2. `orders` (Pesanan, Pembayaran, & Pengiriman Terpadu)
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK, Auto Increment | Primary Key pesanan |
| `order_number` | `string(40)` | Unique, Not Null | Nomor pesanan / invoice (`KSM-20261129-0001`) |
| `user_id` | `uuid` | FK (`users.id`), Index | Pelanggan pembeli |
| `status` | `string(30)` (`OrderStatus`) | Index | `pending_payment`, `processing`, `shipped`, `completed`, `cancelled` |
| `has_preorder` | `boolean` | Default: `false` | Penanda apakah pesanan memuat item Pre-order |
| `estimated_dispatch_date` | `date` | Nullable | Estimasi tanggal kirim untuk pesanan Pre-order |
| `payment_method` | `string(30)` | Not Null | `qris`, `bank_transfer`, `cod`, dll. |
| `payment_channel` | `string(60)` | Nullable | Kanal spesifik (misal: `bsi_va`, `gopay`) |
| `payment_status` | `string(30)` | Default: `unpaid`, Index | `unpaid`, `paid`, `failed`, `expired`, `refunded` |
| `payment_due_at` | `timestamp` | Nullable | Batas waktu pembayaran sebelum auto-cancel |
| `midtrans_transaction_id` | `string(100)` | Nullable, Index | `transaction_id` dari payload Midtrans |
| `midtrans_snap_token` | `string(255)` | Nullable | Token untuk merender Midtrans Snap |
| `shipping_method` | `string(60)` | Not Null | Jenis layanan pengiriman (misal: `Kirim Hari yang Sama`, `Ambil di Gerai`) |
| `shipping_courier` | `string(80)` | Nullable | Mitra kurir (`Paxel`, `Lalamove`, `GoSend`) |
| `shipping_booking_id` | `string(100)` | Nullable, Index | Booking ID dari API kurir |
| `tracking_number` | `string(80)` | Nullable, Index | Nomor resi / AWB pengiriman |
| `tracking_url` | `string(500)` | Nullable | Tautan lacak pengiriman kurir instan |
| `shipping_address_snapshot` | `json` | Not Null | Snapshot alamat & koordinat tujuan saat checkout |
| `subtotal` | `bigint unsigned` | Default: `0` | Total harga barang sebelum diskon |
| `discount_amount` | `bigint unsigned` | Default: `0` | Total potongan diskon terjadwal & voucher |
| `shipping_fee` | `bigint unsigned` | Default: `0` | Ongkos kirim (Rupiah) |
| `service_fee` | `bigint unsigned` | Default: `0` | Biaya layanan (Rupiah) |
| `total_amount` | `bigint unsigned` | Default: `0` | Nominal akhir yang ditagihkan (`gross_amount`) |
| `voucher_id` / `voucher_code` | `bigint` / `string(40)` | Nullable | Referensi & snapshot kode voucher |
| `customer_note` | `text` | Nullable | Catatan pelanggan saat checkout |
| `cancellation_reason` | `string(255)` | Nullable | Alasan pembatalan pesanan |
| `paid_at` / `shipped_at` / `completed_at` / `cancelled_at` | `timestamp` | Nullable | Timestamp siklus hidup pesanan & perhitungan SLA |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit (indeks komposit `['status', 'created_at']`, `['payment_status', 'created_at']`) |

##### 3. `order_items`, `order_status_histories`, & `order_internal_notes`
- `order_items`: `id`, `order_id` (FK Cascade), `product_id` (FK NullOnDelete), `product_name`, `product_slug`, `product_image_path`, `unit_label`, `price` (`bigint`), `original_price` (`bigint`, nullable), `quantity` (`int`), `subtotal` (`bigint`), `timestamps`.
- `order_status_histories`: `id`, `order_id` (FK Cascade), `status`, `title`, `description`, `location`, `actor_type` (`system`, `admin`, `customer`, `courier`), `actor_id` (UUID nullable), `occurred_at`, `timestamps`.
- `order_internal_notes`: `id`, `order_id` (FK Cascade), `admin_id` (UUID nullable), `note` (`text`), `timestamps`.

---

#### D. Return, Review, Chat, Finance, & Notification Modules

##### 1. `return_requests` & `return_request_items`
| Nama Kolom | Tipe Data | Constraint | Keterangan |
| :--- | :--- | :--- | :--- |
| `id` | `bigint unsigned` | PK | Primary Key pengajuan retur |
| `return_number` | `string(50)` | Unique, Not Null | Nomor tiket retur (`RET/20261129/0001`) |
| `order_id` | `bigint unsigned` | FK (`orders.id`), Index | Pesanan yang diretur |
| `user_id` | `uuid` | FK (`users.id`), Index | Pelanggan pengaju retur |
| `reason_category` | `enum` | `Damaged`, `WrongItem`, `Incomplete`, `ExpiredOrSpoiled`, `NotAsDescribed` | Kategori alasan barang bermasalah |
| `resolution_type` | `enum` | `Refund`, `Exchange` | Solusi diminta (Pengembalian Dana / Tukar Barang) |
| `status` | `enum` | `Requested`, `Approved`, `Rejected`, `ShippedBack`, `Refunded`, `Exchanged`, `Closed` | Status penyelesaian retur oleh Head Office |
| `customer_description` | `text` | Not Null | Kronologi kendala dari pelanggan |
| `evidence_files` | `json` | Not Null | Array path foto/video bukti unboxing |
| `admin_decision_notes` | `text` | Nullable | Catatan keputusan dari Head Office |
| `resolved_by` | `uuid` | FK (`users.id`), Nullable | Admin Head Office penanggung jawab |
| `refund_amount` | `bigint unsigned` | Default: `0` | Nominal dana yang dikembalikan ke pelanggan |
| `return_courier_name` / `return_tracking_number` | `string` | Nullable | Ekspedisi & resi pengembalian barang |
| `resolved_at` | `timestamp` | Nullable | Waktu kasus retur diselesaikan |
| `timestamps` | `timestamp` | `created_at`, `updated_at` | Waktu audit |

##### 2. `product_reviews`
- `id`, `product_id` (FK Cascade), `user_id` (UUID FK nullable), `order_item_id` (FK Unique nullable), `author_name`, `author_location`, `rating` (`tinyint 1–5`), `variant`, `comment`, `is_hidden` (`boolean`, index), `hidden_reason`, `moderated_by` (UUID nullable), `moderated_at`, `admin_reply`, `admin_replied_by` (UUID nullable), `admin_replied_at`, `timestamps`.

##### 3. `conversations` & `messages`
- `conversations`: `id`, `customer_id` (UUID FK), `order_id` (FK nullable), `last_message_preview`, `last_message_at`, `customer_unread_count`, `admin_unread_count`, `timestamps`.
- `messages`: `id`, `conversation_id` (FK Cascade), `sender_id` (UUID FK), `body` (`text`), `attachment_path` (nullable), `attached_product_id` (FK nullable), `read_at`, `timestamps`.

##### 4. `financial_ledgers` & `notifications`
- `financial_ledgers`: `id`, `order_id` (FK nullable), `return_request_id` (FK nullable), `entry_type` (`Credit`, `Debit`), `category` (`OrderPayment`, `ShippingFee`, `DiscountSubsidy`, `ServiceFee`, `RefundReversed`), `amount` (`bigint`), `balance_after` (`bigint`), `description`, `reference_number`, `recorded_at`, `timestamps`.
- `notifications`: Tabel standar notifikasi database Laravel (`id` UUID, `type`, `notifiable_type`, `notifiable_id` UUID, `data` JSON termasuk `meta.export_disk/path/filename`, `read_at`, `timestamps`).

---

## 3. File Naming & Organization Convention

| Layer | Path Pattern | Contoh |
| :--- | :--- | :--- |
| Controller | `app/Http/Controllers/{Module}/` | `ProductController.php`, `AdminOrderController.php`, `AdminReportController.php` |
| Model | `app/Models/{Module}/` | `Product.php`, `Order.php`, `ProductReview.php` |
| Enum | `app/Enums/{Module}/` | `OrderStatus.php`, `NotificationCategory.php`, `NotificationLevel.php` |
| Service Interface | `app/Contracts/{Module}/` | `ProductServiceInterface.php`, `AdminOrderServiceInterface.php`, `AdminReportServiceInterface.php` |
| Service | `app/Services/{Module}/` | `ProductService.php`, `AdminReportService.php`, `ReportPeriodResolver.php`, `AdminReportExportService.php` |
| Job | `app/Jobs/{Module}/` | `GenerateTabularExportJob.php`, `GenerateOperationalReportExportJob.php` |
| Policy | `app/Policies/{Module}/` | `CategoryPolicy.php`, `ProductPolicy.php`, `OrderPolicy.php` |
| Form Request | `app/Http/Requests/{Module}/` | `ExportAdminReportRequest.php`, `ShipOrderRequest.php` |
| Factory | `database/factories/{Module}/` | `CategoryFactory.php`, `ProductFactory.php`, `OrderFactory.php` |
| Page | `resources/js/pages/{gate}/{module}/` | `resources/js/pages/admin/reports/index.tsx`, `resources/js/pages/admin/orders/show.tsx` |
| Local Component | `resources/js/pages/{gate}/{module}/components/` | `report-filter-bar.tsx`, `order-actions-card.tsx`, `product-card.tsx` |
| Types | `resources/js/pages/{gate}/{module}/` | `types.ts` |

---

## 4. Technical Business Logic, Sequence Flows, & Third-Party Integrations

### 4.1. Pricing Priority & Scheduled Day Discount Engine
- Harga jual efektif produk dihitung secara deterministik pada `PricingEngineService`:
  1. **Diskon Hari Tertentu (`ScheduledDiscount`):** Aktif jika waktu saat ini berada dalam rentang `starts_at`–`ends_at`, hari/tanggal cocok dengan `applicable_days`/`specific_dates`, jam berada di antara `start_time`–`end_time`, dan kuota belum habis.
  2. **Diskon Langsung Produk (`products.price` vs `original_price`):** Digunakan bila tidak ada diskon hari tertentu yang lebih besar.
  3. **Harga Normal:** Bila tidak ada promo aktif.

### 4.2. Atomic Checkout, Stock Locking, & Midtrans Snap Integration
- Di dalam `DB::transaction()`, seluruh baris produk yang dibeli di-lock menggunakan `Product::whereIn('id', $ids)->lockForUpdate()->get()` untuk memverifikasi kecukupan stok secara atomik, mengurangi stok (`decrement('stock', $qty)`), dan membuat satu `Order` + `OrderItem` terpadu.
- Jika `Order` memuat produk dengan `is_preorder = true`, `has_preorder` diset `true` dan `estimated_dispatch_date` dihitung dari `max(preorder_days)`.
- **Midtrans Webhook (`POST /api/webhooks/midtrans`):**
  1. Verifikasi signature: `hash('sha512', $orderId . $statusCode . $grossAmount . config('services.midtrans.server_key')) === $signatureKey`.
  2. Lock baris `Order` (`lockForUpdate()`). Jika `payment_status === 'paid'`, segera return `200 OK` (*idempotency guard*).
  3. `settlement` / `capture` → `payment_status = 'paid'`, `status = OrderStatus::Processing`, set `paid_at`, catat `OrderPayment` pada `financial_ledgers`.
  4. `expire` / `cancel` / `deny` → `status = OrderStatus::Cancelled`, kembalikan stok (`increment('stock', $qty)`) dan kuota voucher secara atomik.

```mermaid
sequenceDiagram
    actor C as Customer
    participant App as Kossuma Backend
    participant M as Midtrans Gateway
    participant L as Ekspedisi (Paxel/Lalamove/GoSend)
    actor H as Head Office (Admin)

    C->>App: Pilih Alamat, Kurir, & Voucher
    App->>L: Hitung Ongkir (Koordinat Head Office -> Koordinat Customer)
    L-->>App: Daftar Tarif & Estimasi Waktu
    C->>App: Klik "Bayar Sekarang"
    App->>App: DB::transaction + lockForUpdate Stok, Buat Order (pending_payment)
    App->>M: Buat Transaksi Snap (gross_amount)
    M-->>App: Snap Token
    App-->>C: Tampilkan Midtrans Snap
    C->>M: Selesaikan Pembayaran (QRIS / VA / E-Wallet)
    M->>App: POST /api/webhooks/midtrans (SHA512 Verified)
    App->>App: Idempotent Check, Order = processing, Catat FinancialLedger
    App-->>H: Notifikasi Pesanan Baru
    H->>App: Kemas Barang & Klik "Panggil Kurir"
    App->>L: createBooking(Order)
    L-->>App: tracking_number (AWB) & tracking_url
    L->>App: POST /api/webhooks/shipping/{provider}
    App-->>C: Update OrderStatusHistory (Terkirim)
    C->>App: Konfirmasi Selesai & Kirim Ulasan
    App->>App: Order = completed & Recalculate products.rating_avg
```

### 4.3. Multi-Courier Shipping Aggregator & Third-Party `.env` Config
Seluruh driver kurir (`PaxelDriver`, `LalamoveDriver`, `GoSendDriver`) mengimplementasikan kontrak seragam `App\Contracts\Shipping\ShippingProviderInterface`:
- `getRates(ShippingQuoteRequest $request): Collection<ShippingRateData>`
- `createBooking(Order $order): ShippingBookingResult`
- `cancelBooking(Order $order): bool`
- `parseWebhook(Request $request): ShippingWebhookPayload`

Konfigurasi `.env.example` dan `config/services.php`:
```env
# Midtrans Payment Gateway
MIDTRANS_MERCHANT_ID=
MIDTRANS_CLIENT_KEY=
MIDTRANS_SERVER_KEY=
MIDTRANS_IS_PRODUCTION=false

# Ekspedisi & Logistik
PAXEL_API_KEY=
PAXEL_API_SECRET=
PAXEL_BASE_URL=https://stage-api.paxel.co

LALAMOVE_API_KEY=
LALAMOVE_API_SECRET=
LALAMOVE_MARKET=ID
LALAMOVE_BASE_URL=https://rest.sandbox.lalamove.com

GOSEND_CLIENT_ID=
GOSEND_PASS_KEY=
GOSEND_BASE_URL=https://kilat-api-sandbox.gojekapi.com
```

### 4.4. Return Resolution State Machine & Financial Ledger
```mermaid
stateDiagram-v2
    [*] --> Delivered: Kurir mengantar pesanan
    Delivered --> Completed: Customer konfirmasi selesai / H+2 tanpa komplain
    Delivered --> ReturnRequested: Customer ajukan Retur + Bukti Foto/Video
    ReturnRequested --> Approved: Head Office menyetujui klaim
    ReturnRequested --> Rejected: Head Office menolak klaim (Pesanan selesai)
    Approved --> ShippedBack: Customer kirim balik barang (bila diperlukan)
    ShippedBack --> Refunded: Barang diterima & Refund dicatat di FinancialLedger
    ShippedBack --> Exchanged: Barang pengganti dikirim ke Customer
```

### 4.5. Operational Report Engine & Asynchronous Export (`/admin/reports`)
- **`ReportPeriodResolver`:** Memetakan `period_type` (`day`, `month`, `quarter` kalender Indonesia `Q1 Jan–Mar` s/d `Q4 Okt–Des`, `year`, `range`) dan `compare_mode` (`previous` / `yoy`) menjadi rentang `CarbonImmutable` serta granularitas grafik (`hour`, `day`, `month`).
- **`AdminReportService`:** Menghitung KPI + pertumbuhan %, rincian komponen keuangan (`subtotal`, `discount_amount`, `shipping_fee`, `service_fee`, `total_amount`, `net_revenue`, `cancelled_amount`), rekap penjualan kronologis, produk terlaris/belum terjual/stok menipis, kontribusi kategori, pembeli baru vs berulang, SLA pemenuhan (`paid_at` → `shipped_at` → `completed_at`), alasan pembatalan, dan distribusi ulasan.
- **`AdminReportExportService` & `GenerateOperationalReportExportJob`:** Memproses ekspor **PDF** (`barryvdh/laravel-dompdf` + `resources/views/exports/operational-report-pdf.blade.php`), **XLSX Multi-Sheet** (`openspout/openspout`), dan **CSV UTF-8 BOM** di latar belakang, menyimpan file ke `Storage::disk('local')`, lalu mengirim notifikasi siap unduh melalui `NotificationServiceInterface`.

---

## 5. Security & Defense-in-Depth

1. **Role & Ownership Isolation:**
   - Seluruh rute `/admin/*` wajib melewati middleware `['auth', 'verified', 'role:Admin']` dan otorisasi `Gate::authorize(...)`.
   - Seluruh endpoint Customer (`/customer/*`) wajib memverifikasi `$record->user_id === $request->user()->id` melalui Policy / Form Request untuk mencegah IDOR.
2. **Zero Trust Client Pricing:** Request checkout dari frontend hanya mengirimkan daftar item, `address_id`, `voucher_code`, dan pilihan kurir. Seluruh harga produk, diskon, voucher, ongkir, dan total **wajib dihitung ulang di server** sebelum dikirim ke Midtrans.
3. **Webhook Signature Verification & Idempotency:** Middleware `VerifyMidtransSignature` dan `VerifyCourierWebhookSignature` menolak request tidak sah dengan HTTP `403 Forbidden`, dan handler mengunci baris `Order` agar pengiriman webhook berulang bersifat *idempotent*.

---

## 6. Verification & Automated Test Specifications

Strategi pengujian mengikuti panduan **Pest v5** di [AGENTS.md](AGENTS.md):
- Buat pengujian fitur: `php artisan make:test --pest {Name}Test --no-interaction`.
- Gunakan `Http::fake()` untuk simulasi Midtrans, Paxel, Lalamove, dan GoSend; gunakan `Queue::fake()` & `Storage::fake('local')` untuk pengujian ekspor latar belakang.
- Daftar cakupan Feature Test utama:
  - `ProductShowTest` & `ProductManagementTest`: Katalog, filter, CRUD produk, Pre-order, dan impor/ekspor.
  - `CategoryTest`: CRUD kategori, hapus massal, dan ekspor latar belakang.
  - `ScheduledDiscountAndVoucherTest`: Kalkulasi harga diskon hari tertentu dan validasi voucher.
  - `CheckoutAndMidtransWebhookTest`: Pembuatan `Order`, pengurangan stok atomik, dan idempotensi webhook Midtrans.
  - `ShippingIntegrationTest`: Kalkulasi ongkir dari koordinat Head Office dan webhook pelacakan kurir.
  - `AdminOrderTest` & `OrderReturnAndReviewTest`: Pemrosesan pesanan, cetak invoice PDF, pengajuan & keputusan retur oleh Head Office, serta moderasi ulasan.
  - `AdminReportTest`: Akurasi seluruh mode filter (`day`, `month`, `quarter` Q1–Q4, `year`, `range`), filter dimensi, serta ekspor latar belakang PDF, CSV, dan XLSX Multi-Sheet.
  - `NotificationTest`: Feed notifikasi, tandai terbaca, dan unduhan file ekspor.
- Perintah verifikasi wajib:
  - `php artisan test --compact`
  - `vendor/bin/pint --dirty --format agent`
  - `vendor/bin/phpstan analyse --memory-limit=512M`
  - `npm run types:check` & `npm run build`

---

## 7. Frontend Conventions, Theme Tokens, & Gold Standard Architecture

1. **Theme Tokens (`resources/css/app.css`) & Design System ([DESIGN.md](DESIGN.md)):**
   - Page Canvas: `#F8F9FB`, Container Surface: `#FFFFFF` (`rounded-2xl border border-gray-100 shadow-xs`)
   - Primary Base (`--color-brand-600`): `#7D3394`, Hover (`--color-brand-700`): `#632676`, Soft Surface (`--color-brand-100`): `#F0E6F5`, Border Accent (`--color-brand-200`): `#E2C9EB`
   - Price Highlight: `#DC2626` (format `'Rp' + nilai.toLocaleString('id-ID')`)
   - Bebas `uppercase`, `font-normal` untuk sel tabel & judul `ProductCard`, *Anti-Box-in-Box*, dan `cursor-pointer` tanpa efek hover berlebihan.
2. **Lowercase / Kebab-case Filenames:** Seluruh komponen, halaman Inertia, dan custom hooks menggunakan format `kebab-case` (`product-card.tsx`, `report-filter-bar.tsx`, `order-actions-card.tsx`).
3. **Inertia Empty Array Serialization:** Normalisasi filter array kosong PHP (`const safeFilters = Array.isArray(filters) ? {} : filters;`).
4. **Gold Standard Architecture (Skinny Controller + Rich Service + Dual-Portal):**

```
┌──────────────────────────────────────────────────────────────────────┐
│              Pembagian Area Aplikasi Berdasarkan Peran               │
├──────────────────────────────────┬───────────────────────────────────┤
│ 1. Head Office (Admin)           │ 2. Pelanggan (Customer)           │
│    (/admin/*)                    │    (/, /products/*, /customer/*)  │
├──────────────────────────────────┼───────────────────────────────────┤
│ • Dashboard Operasional & Stok   │ • Katalog, Pencarian, & Filter    │
│ • Kelola Kategori & Produk       │ • Promo Diskon Hari Tertentu      │
│ • Kelola Diskon & Voucher        │ • Keranjang & Daftar Alamat       │
│ • Pesanan, Panggil Kurir, Invoice│ • Ongkir Paxel/Lalamove/GoSend    │
│ • Keputusan Retur & Ulasan       │ • Pembayaran Aman Midtrans        │
│ • Laporan (Harian–Q1–Q4–Tahunan) │ • Lacak Pengiriman & Retur        │
│ • Ekspor Latar Belakang PDF/XLSX │ • Chat Langsung ke Head Office    │
└──────────────────────────────────┴───────────────────────────────────┘
```
