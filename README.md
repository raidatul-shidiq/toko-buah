# 🍉 TokoBuah POS — Sistem Kasir Toko Buah Multi-Toko

Aplikasi kasir (*Point of Sale*) berbasis **PHP native + MySQL/MariaDB** untuk toko buah.
Hanya ada **2 role login**:

| Role | Hak akses |
| :--- | :--- |
| **Super Admin** | Mengatur semua: toko, akun Admin, barang, kategori, parsel, stok masuk, waste, total penjualan, dan persetujuan retur. |
| **Admin** | Hanya mengakses akun & tokonya sendiri: **melihat jumlah stok**, **menjadi kasir (POS)**, dan **mengajukan retur** ke Super Admin bila ada yang salah. |

> Dirancang mengikuti dokumen `rancangan_sistem_kasir_toko_buah.md`: transaksi kiloan/satuan, jasa potong, paket parsel, waste/sortir, harga grosir, happy hour, dan laporan.

---

## ✨ Fitur

### Super Admin
- Dashboard seluruh toko: penjualan bersih hari ini/bulan ini, transaksi, jumlah produk, dan retur yang menunggu.
- **Tambah toko** sekaligus membuat akun **Admin** toko dan kategori awal; edit toko, reset password Admin, aktifkan/nonaktifkan toko.
- Pengaturan **happy hour/clearance sale** per toko (di Data Toko → Edit).
- **Input barang wajib memilih toko**: produk, kategori, stok masuk, dan paket parsel.
- **Waste/sortir** per toko (mengurangi stok, tidak dihitung penjualan).
- **Total penjualan keseluruhan dan per toko**: penjualan kotor, retur disetujui, penjualan bersih, export CSV.
- **Persetujuan retur**: menyetujui retur mengembalikan stok (termasuk komponen parsel) dan mengurangi penjualan bersih; menolak tidak mengubah apa pun.

### Admin (Kasir Toko)
- Dashboard ringkas: penjualan hari ini, stok menipis, stok perlu sortir, transaksi terbaru.
- **Stok Barang (hanya lihat)**: jumlah stok, batas minimum, status Aman/Menipis/Habis, cari & filter.
- **Kasir (POS)**: grid produk + barcode, input berat desimal, opsi potong, harga grosir otomatis, happy hour, diskon manual, Cash/QRIS/Transfer, struk cetak.
- **Retur / Koreksi**: Admin hanya **mengajukan**; stok dan penjualan baru berubah setelah **Super Admin menyetujui**.
- **Akun Saya**: ganti password sendiri.
- **Tidak dapat**: input/ubah barang, stok, kategori, parsel, waste, laporan, mengelola akun, atau membuka area Super Admin.

---

## 🧰 Kebutuhan

- PHP **8.0+** (diuji pada PHP 8.2) dengan ekstensi `pdo_mysql`.
- MySQL 5.7+/8 atau MariaDB 10.3+ (diuji MariaDB 10.4).
- Browser modern.
- Web server: Apache/Nginx atau **PHP built-in server**.

---

## 🚀 Instalasi Cepat

### 1. Sesuaikan database
Buka `config/config.php`, ubah bila perlu:

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'toko_buah_pos');
define('DB_USER', 'root');
define('DB_PASS', '');       // password MySQL Anda
```

### 2. Jalankan aplikasi

**Opsi A — PHP built-in server (paling cepat):**

```bash
cd "C:\Users\LENOVO\Documents\Toko Buah"
php -S localhost:8000
```

Buka: <http://localhost:8000/install.php>

**Opsi B — XAMPP/Apache:**
1. Salin folder aplikasi ke `C:\xampp\htdocs\toko-buah`.
2. Jalankan Apache & MySQL dari XAMPP.
3. Buka: <http://localhost/toko-buah/install.php>

Base URL terdeteksi otomatis (mendukung subfolder). Bisa juga dipaksa lewat
environment variable `APP_BASE_URL=/toko-buah`.

### 3. Installer
Halaman installer akan:
- Membuat database `toko_buah_pos` (jika belum ada).
- Membuat **10 tabel** (termasuk `tb_retur`).
- Membuat akun **super admin**.
- Mengisi **data demo** Toko Buah Segar (10 produk, kategori, parsel, stok awal).

> 💡 **Instalasi lama:** buka kembali `install.php` sekali. Skema memakai `IF NOT EXISTS`, jadi tabel yang sudah ada tidak dihapus dan `tb_retur` akan dibuat otomatis. Setelah itu hapus/rename `install.php` lagi.

### 4. Login

| Peran | Username | Password |
| :--- | :--- | :--- |
| Super Admin | `superadmin` | `admin123` |
| Admin (kasir Toko Buah Segar) | `admin` | `admin123` |

> ⚠️ **Setelah instalasi berhasil, hapus atau rename `install.php`.**
> Ganti juga password akun demo melalui menu Pengaturan.

---

## 🏪 Alur Multi-Toko

1. Login sebagai **superadmin**.
2. Buka **Data Toko → Tambah Toko**.
3. Isi nama toko, alamat, telepon, serta **nama Admin, username, dan password** toko.
4. Buka **Input Barang**, pilih toko tujuan, lalu input produk/kategori/parsel dan catat stok masuk.
5. Serahkan username/password Admin ke petugas toko.
6. Admin login → jalankan **Kasir (POS)**, lihat **Stok Barang**, dan ajukan retur bila ada kekeliruan.
7. Super Admin memantau **Total Penjualan** (keseluruhan/per toko) dan menyetujui **Persetujuan Retur**.
8. Semua query produk/transaksi/laporan otomatis difilter berdasarkan `id_toko`
   sehingga data antar-toko terisolasi.

---

## 🧾 Alur Kasir Singkat

1. Login sebagai Admin → menu **Kasir (POS)**.
2. Klik produk:
   - **kg** → modal input berat (bisa desimal, mis. `1.45`).
   - **pcs/pack** → langsung masuk 1 unit (bisa diubah di keranjang).
3. Centang **Potong** bila pelanggan minta buah dipotong/dikupas (biaya sesuai produk).
4. Harga grosir otomatis aktif jika qty mencapai ambang minimal.
5. Isi **diskon manual** bila perlu (happy hour otomatis bila aktif).
6. Klik **Bayar Sekarang**, pilih metode, masukkan uang (untuk Cash), lalu selesaikan.
7. Struk tampil dan siap dicetak. Stok otomatis berkurang.

**Nomor faktur** berformat `FKYYMMDD-XXXXXX`, dibuat unik per transaksi.

### Alur retur / koreksi

Contoh: pelanggan memesan **3 kg** tetapi kasir terlanjur menginput **2 kg**.

1. Admin membuka **Retur / Koreksi**, memilih transaksi, lalu mengajukan retur beserta alasan.
2. Pengajuan berstatus **Menunggu Super Admin**; stok dan penjualan **belum berubah**.
3. Super Admin membuka **Persetujuan Retur**, memeriksa sisa qty, lalu memilih **Setujui** atau **Tolak**.
4. Jika **disetujui**: stok barang (atau komponen parsel) dikembalikan dan penjualan bersih toko berkurang sesuai nilai retur.
5. Jika **ditolak**: stok dan penjualan tidak berubah, Admin dapat melihat catatan Super Admin pada riwayat retur.

Total retur (menunggu + disetujui) tidak boleh melebihi qty item yang dijual.

---

## 📁 Struktur Folder

```
Toko Buah/
├── index.php                 # redirect ke login/dashboard
├── login.php / logout.php
├── install.php               # installer (hapus setelah dipakai)
├── config/
│   ├── config.php            # kredensial DB, base URL, session
│   └── database.php          # koneksi PDO + migrasi otomatis ke 2 role
├── includes/
│   ├── functions.php         # helper (rupiah, flash, CSRF, query, dll.)
│   ├── auth.php              # login, role, guard, scope toko
│   ├── header.php            # layout + sidebar
│   └── footer.php
├── admin/                    # area Super Admin
│   ├── dashboard.php         # ringkasan semua toko + retur pending
│   ├── toko.php              # tambah/edit toko, happy hour, akun Admin
│   ├── produk.php            # input barang per toko (wajib pilih toko)
│   ├── kategori.php          # kategori per toko
│   ├── stok.php              # stok masuk per toko
│   ├── waste.php             # waste/sortir per toko
│   ├── parsel.php            # komponen paket parsel per toko
│   ├── penjualan.php         # total penjualan keseluruhan & per toko
│   ├── retur.php             # persetujuan retur Super Admin
│   └── _pilih_toko.php       # partial pemilih toko
├── toko/                     # area Admin (kasir toko)
│   ├── dashboard.php
│   ├── stok.php              # stok barang (hanya lihat)
│   ├── pengaturan.php        # Akun Saya (ganti password)
│   └── produk, kategori, parsel, waste, laporan, user .php  # dialihkan ke Super Admin
├── kasir/                    # area transaksi
│   ├── pos.php
│   ├── simpan.php            # endpoint JSON simpan transaksi
│   ├── retur.php             # pengajuan retur oleh Admin
│   └── struk.php
├── assets/
│   ├── css/app.css
│   ├── js/app.js
│   └── img/logo.png          # logo Aneka Buah dan Juice Salwa
├── database/
│   └── schema.sql            # 10 tabel (aman dijalankan berulang)
└── README.md
```

---

## 🗃️ Struktur Database

| Tabel | Fungsi |
| :--- | :--- |
| `tb_toko` | Data toko + pengaturan happy hour |
| `tb_user` | Akun login (role: `super_admin`, `admin`) |
| `tb_kategori` | Kategori produk per toko |
| `tb_produk` | Produk buah, harga, stok, grosir, biaya potong, flag parsel |
| `tb_parsel_item` | Komponen/resep paket parsel |
| `tb_penjualan` | Header transaksi (faktur, total, diskon, pembayaran) |
| `tb_detail_penjualan` | Rincian item transaksi |
| `tb_waste_buang` | Catatan buah rusak/susut |
| `tb_stok_masuk` | Riwayat pasokan/stok masuk |
| `tb_retur` | Pengajuan retur/koreksi transaksi + keputusan Super Admin |

Semua tabel memakai `utf8mb4`, `InnoDB`, foreign key, dan index untuk `id_toko`
serta tanggal transaksi.

---

## 🔐 Catatan Keamanan

- Password disimpan dengan `password_hash()` (bcrypt).
- Seluruh form POST memakai **CSRF token**; endpoint AJAX memeriksa header `X-CSRF-Token`.
- Query memakai **prepared statements** (PDO) — aman dari SQL injection.
- Output di-escape dengan `htmlspecialchars()`.
- Setiap halaman Admin memeriksa role & `id_toko`; Admin tidak bisa membuka area Super Admin.
- **Input barang/kategori/parsel/stok masuk/waste hanya untuk Super Admin**; halaman lama di area toko otomatis dialihkan. Admin hanya melihat stok.
- **Persetujuan retur hanya untuk Super Admin**; Admin hanya dapat mengajukan dan melihat status.
- Transaksi POS memakai **database transaction** + `SELECT ... FOR UPDATE` saat validasi stok.
- Session memakai cookie `HttpOnly`, `SameSite=Lax`, dan regenerasi ID saat login.

Untuk produksi: gunakan password database yang kuat, aktifkan HTTPS, dan hapus
`install.php`.

---

## ⚠️ Batasan / Pengembangan Lanjutan

- Harga beli/HPP menggunakan harga beli produk saat ini (bukan HPP per batch),
  sehingga laba kotor bersifat **estimasi**.
- FIFO disederhanakan lewat tanggal masuk produk + peringatan "perlu sortir";
  belum ada tabel batch/kedaluwarsa per lot.
- QRIS masih pencatatan metode pembayaran (belum QR dinamis).
- Cetak struk menggunakan dialog print browser (belum integrasi serial/Bluetooth printer).
- Retur yang disetujui mengembalikan stok dan mengurangi penjualan bersih, tetapi tidak mengubah baris detail transaksi asli. Pembatalan transaksi penuh belum tersedia.
- Retur yang masih **menunggu** belum mengurangi penjualan; angka baru berubah setelah Super Admin menyetujui.

---

## 🛠️ Troubleshooting

| Masalah | Solusi |
| :--- | :--- |
| `could not find driver` | Aktifkan `extension=pdo_mysql` di `php.ini`. |
| `Access denied for user` | Periksa `DB_USER` / `DB_PASS` di `config/config.php`. |
| Halaman tampil tanpa CSS | Pastikan aplikasi diakses lewat web server, bukan `file://`. |
| Installer bilang database sudah ada | Data demo tidak di-seed ulang. Login dengan akun yang ada. |
| Error `Table 'toko_buah_pos.tb_retur' doesn't exist` | Instalasi lama: buka `install.php` sekali untuk membuat `tb_retur`, atau jalankan `database/schema.sql`. |
| Upgrade dari versi 3 role (`admin_toko`/`kasir`) | Tidak perlu apa-apa: saat aplikasi dibuka, akun lama otomatis menjadi role `admin` (tidak ada akun/transaksi yang dihapus). Sesi login lama diminta login ulang. |
| Ingin mulai dari nol | Drop database `toko_buah_pos`, lalu buka `install.php` lagi. |
| Tampilan rusak setelah pindah folder | Hapus cache browser; base URL dideteksi otomatis dari `DOCUMENT_ROOT`. |

---

Dibuat untuk kebutuhan operasional toko buah — selamat berjualan! 🍊🍇🥭
