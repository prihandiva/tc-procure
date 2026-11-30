# TC-Procure

**TC-Procure** adalah aplikasi web khusus untuk Supervisor (SPV) Training Center guna mengelola pengadaan snack dan katering luar (*external catering*), penerimaan surat jalan harian (*delivery order* / DO), penagihan bertahap (*invoice*), pencocokan 3 arah (*3-way matching*), pengajuan berkas pembayaran (*payment request*), hingga pencatatan pelunasan dokumen akuntansi SAP.

Aplikasi ini dilengkapi portal rekanan khusus (*vendor portal*) untuk pihak katering (seperti **CV Yulia Catering**) guna menginput surat jalan pengiriman, mengunggah pindaian fisik, menggabungkan beberapa surat jalan menjadi tagihan resmi, serta memantau sisa kuota PO dan status pembayaran secara transparan dan terisolasi.

---

## Daftar Isi
1. [Fitur Utama](#fitur-utama)
2. [Arsitektur & Keamanan](#arsitektur--keamanan)
3. [Teknologi](#teknologi)
4. [Prasyarat Sistem](#prasyarat-sistem)
5. [Panduan Instalasi (Laragon / Windows)](#panduan-instalasi-laragon--windows)
6. [Tabel Kredensial Akun Default](#tabel-kredensial-akun-default)
7. [Pengujian Otomatis (Automated Testing)](#pengujian-otomatis-automated-testing)
8. [Struktur Folder Utama](#struktur-folder-utama)
9. [Alur Bisnis Aplikasi](#alur-bisnis-aplikasi)

---

## Fitur Utama

### 1. Manajemen Vendor, Akun Pengguna & Purchase Order (PO)
- **Vendor & Akun Pengguna Terpadu (2 Tab)**: Pendaftaran publik dinonaktifkan demi keamanan internal. Hanya **Superadmin** yang dapat menambah serta mengelola master vendor dan akun pengguna melalui satu halaman bertab (`Vendor & Akun Pengguna`).
- **Katalog Item & Penerbitan PO**: Katalog snack basah, snack kering, kopi, creamer, air mineral, permen, snack box, nasi box, hingga ongkos kirim; mendukung PO resmi & Non-PO, pemilihan rekanan, harga snapshot kontrak, dan lampiran dokumen PO.
- **Siklus Hidup & Proteksi PO**: PO yang sudah memiliki pengiriman tidak dapat diedit item/harganya. SPV/Superadmin dapat menyelesaikan (`COMPLETED`, atau otomatis saat barang terpenuhi penuh & semua invoice lunas) maupun membatalkan PO (`CANCELLED`) dengan alasan wajib.
- **7 Kartu Metrik & Riwayat Aktivitas PO**: Visualisasi real-time nilai dipesan, diterima fisik, sisa kuota, ditagihkan, belum ditagih, sudah dibayar, dan sisa bayar; ditambah tab **Riwayat Aktivitas (Audit Timeline)** pada detail PO untuk SPV & Superadmin.

### 2. Pengiriman Harian (Delivery Order / DO)
- **Berbagi Nomor PO (`id` sebagai Identitas Unik)**: Vendor menginput surat jalan mengacu pada nomor PO yang sama (unique identifier per pengiriman berada pada `#ID` DO), memudahkan pelacakan pengiriman bertahap per PO.
- **Verifikasi Fisik oleh TC/SPV**: Kuantitas terima (`qty_received`) diverifikasi oleh Tim TC/SPV. Jika ditolak (`rejected`), alasan penolakan wajib dicatat dan kuota PO tidak terpotong.
- **Perlindungan Anti Over-Delivery**: Validasi kuantitas kirim terhadap sisa kuota PO dengan penguncian baris (`lockForUpdate()`).

### 3. Tagihan (Invoice) & 3-Way Match
- **Multi-Delivery Bundling**: Vendor dapat menggabungkan beberapa item surat jalan (`submitted` maupun `confirmed`) dalam satu invoice dan memakai nomor PO sebagai nomor tagihan (unik pada `id` invoice).
- **Gerbang Verifikasi DO**: Invoice dapat diajukan sejak DO dibuat, namun SPV **tidak dapat menyetujui (`approve`) maupun mencatat pelunasan (`recordPayment`)** sebelum seluruh DO terkait berstatus terkonfirmasi (`confirmed`).
- **Verifikasi 3-Way Match Otomatis**:
  1. Pencegahan klaim ganda baris DO yang sama (`hasDuplicateDeliveryItems()`).
  2. Kesesuaian harga satuan dengan harga kontrak terkunci PO.
  3. Kesesuaian kuantitas tagihan dengan kuantitas fisik terverifikasi (`qty_received`).
- **Anti Double-Billing**: Flag `is_invoiced` dikunci secara atomik saat tagihan dibuat dan otomatis dilepas kembali apabila tagihan ditolak agar vendor dapat merevisi.

### 4. Pelunasan Tagihan Langsung & Referensi SAP
- **Pencatatan Pelunasan Langsung di Detail Invoice**: SPV mencatat pembayaran (`invoice_payments`) langsung dari detail invoice yang telah disetujui, lengkap dengan tanggal bayar, nominal, catatan, dan **Nomor Referensi Dokumen SAP (`reference_number`)**.
- **Pelunasan & Penyelesaian Otomatis**: Saat total pembayaran mencapai nominal tagihan, status invoice otomatis berubah menjadi **LUNAS (`PAID`)** dan PO otomatis bertransisi ke **SELESAI (`COMPLETED`)** apabila seluruh kuota PO telah terpenuhi dan lunas penuh.

### 5. Dashboard, Laporan, Notifikasi & Jejak Audit
- **Dashboard & Antrean Kerja (`ProcurementQueueService`)**: Query agregasi & subkueri SQL teroptimasi untuk SPV dan Vendor tanpa hidrasi model berlebih.
- **Lonceng Notifikasi, Antrean Email & Pengingat Harian**: `HeaderNotifications` di header aplikasi, pengiriman notifikasi asinkron (`ShouldQueue`), serta command terjadwal harian `tcprocure:send-reminders` (`08:00`) untuk pengingat DO tertunda dan tagihan belum lunas.
- **Laporan Berpaginasi & Audit Logs**: Rekap saldo rekanan (`VendorBalanceService`), laporan transaksi berpaginasi dengan agregasi SQL, serta halaman khusus **Audit Logs** bagi Superadmin.

---

## Arsitektur & Keamanan

1. **Isolasi Data Rekanan Multi-Tenant (Tenant-Level Data Isolation)**:
   - Diterapkan menggunakan Eloquent Global Scope (`VendorScope`) dan trait `BelongsToVendor`.
   - Pengguna dengan peran `vendor` secara otomatis hanya dapat melihat dan memanipulasi data PO, DO, dan Invoice miliknya sendiri. Akses URL langsung ke ID vendor lain menghasilkan respons `404 Not Found` (mencegah kerentanan IDOR).
2. **Penyimpanan Berkas Terlindungi (Private Storage)**:
   - Seluruh dokumen (PO, surat jalan, invoice fisik, bukti bayar SAP) disimpan di direktori privat (`storage/app/private/documents/`), bukan di folder publik `public/storage/`.
   - Pengunduhan dilayani melalui controller streaming (`DocumentController`) yang memverifikasi kepemilikan via `DocumentPolicy`.
3. **Pencegahan Kondisi Lomba (Race Condition Prevention)**:
   - Seluruh operasi transaksi finansial dan kuota (pengurangan sisa PO, penandaan `is_invoiced`, pembuatan posting pelunasan) dibungkus dalam `DB::transaction()` dengan `lockForUpdate()` pada level baris basis data.
4. **Jejak Audit Menyeluruh (Audit Trail)**:
   - Tabel `audit_logs` merekam setiap tindakan kritis (pembuatan PO, konfirmasi/penolakan DO, persetujuan/penolakan invoice, pergeseran tahap PR, posting SAP) lengkap dengan user ID, IP address, user agent, data sebelum (`old_values`), dan data sesudah (`new_values`).
5. **Integritas Moneter & Presisi Satuan**:
   - Seluruh nilai uang disimpan dalam satuan Rupiah bulat positif menggunakan kolom `unsignedBigInteger` tanpa koma/float.
   - Kuantitas menggunakan `decimal(12, 2)` untuk mendukung satuan presisi desimal (seperti `1.50 kg keripik`).

---

## Teknologi

- **Backend Framework**: [Laravel 13](https://laravel.com)
- **Bahasa Pemrograman**: PHP 8.4.9 (ZTS x64)
- **Basis Data**: MySQL 8.0.30 (Dedicated user `tcprocure`)
- **Frontend Reactive**: [Livewire v4](https://livewire.laravel.com) + [Alpine.js](https://alpinejs.dev)
- **Styling & Komponen**: [Tailwind CSS v4](https://tailwindcss.com) + [Flux UI](https://fluxui.dev)
- **Testing Framework**: [Pest v4](https://pestphp.com)
- **Asset Bundler**: [Vite](https://vitejs.dev)

---

## Prasyarat Sistem

- Windows 10/11 atau Linux / macOS
- Laragon (atau XAMPP / Native Environment) dengan:
  - PHP >= 8.2 (disarankan PHP 8.4)
  - Ekstensi PHP: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`
  - MySQL >= 8.0
- Composer >= 2.6
- Node.js >= 20.x (disarankan Node.js v22 LTS)

---

## Panduan Instalasi (Laragon / Windows)

### 1. Masuk ke Direktori Root Web
Buka terminal (PowerShell atau Git Bash) di folder web Laragon:
```bash
cd D:\laragon\www\tcprocure
```

### 2. Konfigurasi Database MySQL Khusus
Aplikasi menggunakan database terdedikasi `tc_procure` dengan akun pengguna `tcprocure` agar aman berdampingan dengan aplikasi lain.

Jalankan perintah SQL berikut di MySQL Client / HeidiSQL / phpMyAdmin:
```sql
CREATE DATABASE IF NOT EXISTS tc_procure CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'tcprocure'@'localhost' IDENTIFIED BY 'tcprocure_pass_2026';
GRANT ALL PRIVILEGES ON tc_procure.* TO 'tcprocure'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Konfigurasi Environment (`.env`)
Salin file template environment jika belum ada:
```bash
copy .env.example .env
php artisan key:generate
```

Pastikan variabel database pada file `.env` terkonfigurasi sebagai berikut:
```ini
APP_NAME="TC-Procure"
APP_ENV=local
APP_KEY=base64:...
APP_DEBUG=true
APP_TIMEZONE=Asia/Jakarta
APP_URL=http://tcprocure.test
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tc_procure
DB_USERNAME=tcprocure
DB_PASSWORD=tcprocure_pass_2026
```

### 4. Instalasi Dependensi PHP & JavaScript
```bash
composer install
npm install
```

### 5. Menjalankan Migrasi & Seeding Data Awal
Jalankan migrasi tabel dan seeding master data:
```bash
php artisan migrate --seed
```

### 6. Kompilasi Aset Frontend
Kompilasi aset Tailwind CSS dan Flux UI:
```bash
# Untuk mode produksi:
npm run build

# Atau untuk mode pengembangan (hot-reloading):
npm run dev
```

### 7. Menjalankan Server Lokal
Jika menggunakan Laragon, virtual host `http://tcprocure.test` akan otomatis terdeteksi. Atau jalankan server bawaan artisan:
```bash
php artisan serve
```
Akses aplikasi melalui peramban di `http://127.0.0.1:8000` atau `http://tcprocure.test`.

---

## Tabel Kredensial Akun Default

Setelah menjalankan seeder bawaan (`php artisan db:seed`), akun demo berikut siap digunakan langsung cukup dengan **username** (atau email) dan password:

| Peran (Role) | Username Cepat | Alamat Email | Password | Keterangan Akses |
| :--- | :--- | :--- | :--- | :--- |
| **Super Administrator** | `superadmin` | `admin@tcprocure.test` | `password` | Akses penuh seluruh sistem & konfigurasi master data |
| **Supervisor (SPV)** | `tc` | `spv@tcprocure.test` | `password` | Penerbitan PO, konfirmasi fisik DO, verifikasi 3-way match, PR, posting SAP |
| **Vendor** | `vendor` | `vendor@tcprocure.test` | `password` | Portal rekanan CV Yulia Catering, input DO, penagihan invoice, cek saldo |

> **Catatan**: Registrasi publik dinonaktifkan. Pembuatan akun vendor/internal baru dilakukan oleh Superadmin melalui menu **Vendor & Akun Pengguna**. Tombol login demo cepat pada halaman masuk hanya ditampilkan saat `APP_ENV=local`.

---

## Pengujian Otomatis & Pemeriksaan CI

Aplikasi dilengkapi validasi otomatis menggunakan Laravel Pint, PHPStan (Level 7), dan Pest test suite.

Jalankan seluruh pemeriksaan kualitas kode dan pengujian dengan perintah:
```bash
composer ci:check
```

Atau jalankan pengujian saja:
```bash
php artisan test
```

### Ringkasan Hasil Pemeriksaan Terakhir:
```text
   Pint      : passed
   PHPStan   : passed (Level 7, 0 errors)
   Pest      : 128 passed, 2 skipped (586 assertions) in 12.79s
```

---

## Struktur Folder Utama

```text
tcprocure/
├── app/
│   ├── Console/Commands/          # tcprocure:send-reminders (pengingat harian terjadwal)
│   ├── Enums/                     # UserRole, PoType, PoStatus, DeliveryStatus, InvoiceStatus, ItemType, DocumentType
│   ├── Http/Controllers/          # DocumentController (streaming berkas terlindungi dari private storage)
│   ├── Livewire/                  # Komponen reaktif Livewire v4
│   │   ├── AuditLogs/             # Index.php (Riwayat Audit Sistem khusus Superadmin)
│   │   ├── Concerns/              # ManagesPurchaseOrderItems.php (shared item-row logic Create & Edit PO)
│   │   ├── Dashboard/             # Dashboard.php (Multi-role dynamic view)
│   │   ├── Deliveries/            # Index.php, Create.php, Show.php
│   │   ├── Invoices/              # Index.php, Create.php, Show.php
│   │   ├── Items/                 # Index.php (Katalog item & harga)
│   │   ├── PurchaseOrders/        # Index.php, Create.php, Edit.php, Show.php (+ tab Audit Timeline)
│   │   ├── Reports/               # Index.php (Laporan berpaginasi & agregasi SQL)
│   │   └── Vendors/               # Index.php (1 halaman 2 tab: Master Vendor & Akun Pengguna)
│   ├── Models/                    # Eloquent Models & relasi pengadaan
│   ├── Notifications/             # TransactionActivityNotification (ShouldQueue)
│   ├── Policies/                  # Otorisasi hak akses (UserPolicy, AuditLogPolicy, PurchaseOrder, Delivery, Invoice, Document)
│   ├── Services/                  # ProcurementQueueService, VendorBalanceService, TransactionEmailService
│   └── Traits/                    # BelongsToVendor, HasAuditTrail
├── database/
│   ├── factories/                 # Model factories untuk testing
│   ├── migrations/                # Skema tabel & indeks transaksi (termasuk shared PO code DO & SAP ref pembayaran)
│   └── seeders/                   # DatabaseSeeder, MasterDataSeeder
├── docs/
│   └── ASSUMPTIONS.md             # Dokumentasi keputusan arsitektur dan bisnis (Fase 0 - Fase 8)
├── resources/views/
│   ├── layouts/                   # Layouts app & sidebar Flux UI
│   └── livewire/                  # Template Blade untuk setiap komponen Livewire
├── storage/app/private/documents/ # Direktori privat dokumen fisik (terlindungi)
└── tests/Feature/                 # Test suite komprehensif Pest
```

---

## Alur Bisnis Aplikasi

```text
[SPV: Terbitkan PO]
         │
         ▼
[Vendor: Terima PO & Kirim Barang Harian (DO pakai Nomor PO, unik di #ID)]
         │
         ├───────────────────────────────────────────────────────────┐
         ▼                                                           ▼
[TC/SPV: Verifikasi Fisik DO (qty_received)]      [Vendor: Ajukan Invoice (DO Nomor PO, unik di #ID)]
         │                                                           │
         └──────────────────────────┬────────────────────────────────┘
                                    ▼
       [Sistem: Gerbang Verifikasi DO + 3-Way Match (PO - DO - Invoice)]
                                    │
                                    ▼
   [SPV: Setujui & Catat Pembayaran Invoice + Referensi Dokumen SAP]
                                    │
                                    ▼
      [Sistem: Invoice LUNAS (PAID) & PO Otomatis SELESAI (COMPLETED)]
```

---

## Lisensi & Hak Cipta
Aplikasi ini dikembangkan untuk kebutuhan operasional internal Training Center.
Hak Cipta © 2026 TC-Procure. Seluruh hak cipta dilindungi undang-undang.

