# Spesifikasi & Perancangan Sistem Kasir Toko Buah (POS)

Dokumen ini berisi rancangan sistem kasir (*Point of Sale*) yang dirancang khusus untuk memenuhi kebutuhan operasional toko buah.

---

## 1. Fitur Utama & Kebutuhan Spesifik Toko Buah

Toko buah memiliki karakteristik berbeda dibandingkan toko kelontong atau minimarket biasa (misalnya: harga berbasis berat/timbangan, sifat produk yang mudah busuk, dan opsi paket/parsel).

### A. Manajemen Transaksi & Penjualan (Kasir)
* **Dukungan Satuan Ganda (Berat vs Satuan):**
  * **Buah Kiloan:** Dihitung berdasarkan berat ($\text{Kg}$ atau $\text{Gram}$), contoh: *Apel Fuji*, *Jeruk Sunkist*.
  * **Buah Satuan/Pack:** Dihitung per unit/kemasan, contoh: *Semangka utuh*, *1 Pack Stroberi*, *1 Kelapa Muda*.
* **Integrasi Timbangan Digital / Input Berat:**
  * Input berat manual (contoh: $1,45 \text{ kg}$) atau integrasi langsung via *serial port*/USB timbangan digital.
* **Fitur Potong / Kupas Buah (*Add-on Service*):**
  * Opsi tambahan layanan: *"Potong/Kupas di tempat"* (dapat dikenakan biaya tambahan kecil atau gratis).
* **Fitur Parsel / Paket Buah (*Bundling*):**
  * Opsi pemilihan paket parsel (contoh: *Parsel Buah Sehat*, *Parsel Duka Cita*) yang secara otomatis mengurangi stok masing-masing item buah penyusunnya.

### B. Manajemen Stok & Inventaris (*Inventory*)
* **Pencatatan *Waste* / Buah Busuk / Sortir:**
  * Modul khusus untuk mencatat buah yang rusak, busuk, atau mengalami penyusutan (*shrinkage*) agar stok dan laporan keuangan tetap akurat tanpa mencatatnya sebagai penjualan.
* **Manajemen Kualitas / *Batch* Buah:**
  * Pencatatan tanggal masuk barang (*Stock In Date*) untuk menerapkan prinsip **FIFO** (*First In, First Out*) mengingat buah memiliki daya simpan terbatas (*shelf life*).
* **Peringatan Stok Minimum & Kedaluwarsa:**
  * Notifikasi otomatis jika stok buah tertentu menipis atau sudah terlalu lama berada di display toko.

### C. Diskon & Promosi Khusus Toko Buah
* **Diskon Jam/Malam (*Happy Hour / Clearance Sale*):**
  * Diskon otomatis untuk buah potong atau buah segar yang mendekati kematangan optimal jelang toko tutup untuk meminimalkan *waste*.
* **Diskon Grosir / Pembelian Jumlah Besar:**
  * Potongan harga otomatis berdasarkan ambang batas kuantitas:
    $$\text{Harga Normal (1–4 kg)} = \text{Rp30.000,00 / kg}$$
    $$\text{Harga Grosir } (\ge 5\text{ kg}) = \text{Rp27.000,00 / kg}$$

---

## 2. Usulan Arsitektur & Teknologi (*Stack*)

Arsitektur yang disarankan menggunakan *stack* berbasis web dari tingkat dasar hingga *intermediate*:

| Layer | Teknologi | Deskripsi |
| :--- | :--- | :--- |
| **Frontend** | HTML5, CSS3, JavaScript (ES6+) | Interface kasir responsif dan cepat (opsional: Tailwind CSS / Bootstrap). Disertai fitur *Quick Grid* berbasis gambar/ikon produk. |
| **Backend** | PHP (Native / Laravel / CodeIgniter) | Pemrosesan logika bisnis, kalkulasi total harga, potongan diskon, dan manajemen transaksi. |
| **Database** | MySQL / MariaDB | Relasi tabel untuk manajemen produk, inventaris stok, transaksi, dan rincian transaksi. |

---

## 3. Rancangan Struktur Database (Skema Dasar)

```
[tb_kategori] 1 ───< N [tb_produk] 1 ───< N [tb_detail_penjualan] >─── 1 [tb_penjualan]
                             │
                             └───< N [tb_waste_buang]
```

### A. Tabel `tb_kategori`
* `id_kategori` (PK, Int, Auto Increment)
* `nama_kategori` (Varchar - contoh: Buah Lokal, Buah Impor, Buah Potong, Parsel)

### B. Tabel `tb_produk`
* `id_produk` (PK, Int, Auto Increment)
* `kode_barcode` (Varchar, Unique)
* `nama_buah` (Varchar)
* `id_kategori` (FK ke `tb_kategori`)
* `tipe_satuan` (Enum: `kg`, `pcs`, `pack`)
* `harga_beli` (Decimal)
* `harga_jual` (Decimal)
* `stok` (Decimal - mendukung kuantitas pecahan)

### C. Tabel `tb_penjualan` *(Header Transaksi)*
* `id_penjualan` (PK, Int, Auto Increment)
* `no_faktur` (Varchar, Unique)
* `tanggal_transaksi` (Datetime)
* `total_bayar` (Decimal)
* `metode_pembayaran` (Enum: `Cash`, `QRIS`, `Transfer`)
* `id_kasir` (FK ke tabel `tb_user` / Kasir)

### D. Tabel `tb_detail_penjualan`
* `id_detail` (PK, Int, Auto Increment)
* `id_penjualan` (FK ke `tb_penjualan`)
* `id_produk` (FK ke `tb_produk`)
* `jumlah` (Decimal - contoh: $1,75$)
* `harga_satuan` (Decimal)
* `subtotal` (Decimal)

### E. Tabel `tb_waste_buang` *(Pencatatan Buah Busuk)*
* `id_waste` (PK, Int, Auto Increment)
* `id_produk` (FK ke `tb_produk`)
* `jumlah_rusak` (Decimal)
* `tanggal` (Datetime)
* `alasan` (Text - contoh: busuk, cacat pengiriman, susut)

---

## 4. Alur Kerja Aplikasi (*Workflow Kasir*)

1. **Inisiasi Transaksi:**
   * Kasir memilih item buah melalui pencarian *quick grid* (gambar/ikon) atau melakukan pemindaian barcode.
2. **Input Kuantitas / Berat:**
   * Apabila produk berbasis berat (`kg`), sistem memunculkan pop-up untuk memasukkan angka berat hasil timbangan (contoh: $0,85\text{ kg}$).
3. **Kalkulasi Otomatis:**
   * Sistem menghitung nilai *subtotal* item:
     $$\text{Subtotal} = \text{Jumlah Berat / Kuantitas} \times \text{Harga Satuan}$$
4. **Pembayaran & Pelunasan:**
   * Kasir memilih metode pembayaran (Tunai atau QRIS).
   * Sistem mencetak struk belanja (menampilkan detail berat dan harga per kg).
   * Stok produk pada database otomatis berkurang sebesar kuantitas yang ditransaksikan.

---

## 5. Fitur Lanjutan (*Optional / Phase 2*)

* **Integrasi QRIS Dynamic:** Menampilkan QR Code dinamis langsung pada layar kasir sesuai nominal transaksi.
* **Cetak Struk Thermal:** Koneksi langsung ke printer *thermal* via Bluetooth atau USB.
* **Laporan Keuangan & Analisis Dashboard:**
  * Laporan buah paling laris (*Best Seller*).
  * Analisis estimasi keuntungan bersih.
  * Rekapitulasi nilai kerugian dari pencatatan buah busuk per periode.