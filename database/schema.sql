-- Skema database TokoBuah POS
-- MariaDB / MySQL 5.7+ / 8+
-- Tabel dibuat dengan IF NOT EXISTS agar aman dijalankan ulang.

CREATE TABLE IF NOT EXISTS tb_toko (
  id_toko INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama_toko VARCHAR(120) NOT NULL,
  alamat VARCHAR(255) DEFAULT NULL,
  telepon VARCHAR(30) DEFAULT NULL,
  happy_hour_aktif TINYINT(1) NOT NULL DEFAULT 0,
  happy_hour_mulai TIME NOT NULL DEFAULT '18:00:00',
  happy_hour_selesai TIME NOT NULL DEFAULT '21:00:00',
  happy_hour_diskon DECIMAL(5,2) NOT NULL DEFAULT 0,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_toko)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_user (
  id_user INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED DEFAULT NULL,
  nama VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('super_admin','admin') NOT NULL DEFAULT 'admin',
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_user),
  UNIQUE KEY uq_username (username),
  KEY idx_user_toko (id_toko),
  CONSTRAINT fk_user_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_kategori (
  id_kategori INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED NOT NULL,
  nama_kategori VARCHAR(80) NOT NULL,
  PRIMARY KEY (id_kategori),
  UNIQUE KEY uq_kategori_toko (id_toko, nama_kategori),
  CONSTRAINT fk_kategori_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_produk (
  id_produk INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED NOT NULL,
  id_kategori INT UNSIGNED DEFAULT NULL,
  kode_barcode VARCHAR(50) NOT NULL,
  nama_buah VARCHAR(120) NOT NULL,
  tipe_satuan ENUM('kg','pcs','pack') NOT NULL DEFAULT 'kg',
  harga_beli DECIMAL(15,2) NOT NULL DEFAULT 0,
  harga_jual DECIMAL(15,2) NOT NULL DEFAULT 0,
  min_qty_grosir DECIMAL(12,3) NOT NULL DEFAULT 0,
  harga_grosir DECIMAL(15,2) NOT NULL DEFAULT 0,
  stok DECIMAL(12,3) NOT NULL DEFAULT 0,
  stok_minimum DECIMAL(12,3) NOT NULL DEFAULT 0,
  biaya_potong DECIMAL(15,2) NOT NULL DEFAULT 0,
  is_parsel TINYINT(1) NOT NULL DEFAULT 0,
  tanggal_masuk DATE DEFAULT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_produk),
  UNIQUE KEY uq_barcode_toko (id_toko, kode_barcode),
  KEY idx_produk_toko (id_toko),
  KEY idx_produk_kategori (id_kategori),
  CONSTRAINT fk_produk_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE,
  CONSTRAINT fk_produk_kategori FOREIGN KEY (id_kategori) REFERENCES tb_kategori (id_kategori) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_parsel_item (
  id_item INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_parsel INT UNSIGNED NOT NULL,
  id_produk INT UNSIGNED NOT NULL,
  jumlah DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (id_item),
  UNIQUE KEY uq_parsel_produk (id_parsel, id_produk),
  KEY idx_parsel_item_produk (id_produk),
  CONSTRAINT fk_parsel_item_parsel FOREIGN KEY (id_parsel) REFERENCES tb_produk (id_produk) ON DELETE CASCADE,
  CONSTRAINT fk_parsel_item_produk FOREIGN KEY (id_produk) REFERENCES tb_produk (id_produk) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_penjualan (
  id_penjualan INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED NOT NULL,
  no_faktur VARCHAR(40) NOT NULL,
  tanggal_transaksi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
  diskon DECIMAL(15,2) NOT NULL DEFAULT 0,
  total_bayar DECIMAL(15,2) NOT NULL DEFAULT 0,
  bayar DECIMAL(15,2) NOT NULL DEFAULT 0,
  kembalian DECIMAL(15,2) NOT NULL DEFAULT 0,
  metode_pembayaran ENUM('Cash','QRIS','Transfer') NOT NULL DEFAULT 'Cash',
  id_kasir INT UNSIGNED NOT NULL,
  keterangan VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (id_penjualan),
  UNIQUE KEY uq_no_faktur (no_faktur),
  KEY idx_penjualan_toko (id_toko, tanggal_transaksi),
  KEY idx_penjualan_kasir (id_kasir),
  CONSTRAINT fk_penjualan_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE,
  CONSTRAINT fk_penjualan_kasir FOREIGN KEY (id_kasir) REFERENCES tb_user (id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_detail_penjualan (
  id_detail INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_penjualan INT UNSIGNED NOT NULL,
  id_produk INT UNSIGNED NOT NULL,
  nama_produk VARCHAR(120) NOT NULL,
  tipe_satuan VARCHAR(10) NOT NULL DEFAULT 'pcs',
  jumlah DECIMAL(12,3) NOT NULL,
  harga_satuan DECIMAL(15,2) NOT NULL,
  is_potong TINYINT(1) NOT NULL DEFAULT 0,
  biaya_potong DECIMAL(15,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(15,2) NOT NULL,
  PRIMARY KEY (id_detail),
  KEY idx_detail_penjualan (id_penjualan),
  KEY idx_detail_produk (id_produk),
  CONSTRAINT fk_detail_penjualan FOREIGN KEY (id_penjualan) REFERENCES tb_penjualan (id_penjualan) ON DELETE CASCADE,
  CONSTRAINT fk_detail_produk FOREIGN KEY (id_produk) REFERENCES tb_produk (id_produk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_waste_buang (
  id_waste INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED NOT NULL,
  id_produk INT UNSIGNED NOT NULL,
  jumlah_rusak DECIMAL(12,3) NOT NULL,
  tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  alasan VARCHAR(255) NOT NULL,
  id_user INT UNSIGNED NOT NULL,
  PRIMARY KEY (id_waste),
  KEY idx_waste_toko (id_toko, tanggal),
  KEY idx_waste_produk (id_produk),
  CONSTRAINT fk_waste_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE,
  CONSTRAINT fk_waste_produk FOREIGN KEY (id_produk) REFERENCES tb_produk (id_produk),
  CONSTRAINT fk_waste_user FOREIGN KEY (id_user) REFERENCES tb_user (id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tb_stok_masuk (
  id_stok INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED NOT NULL,
  id_produk INT UNSIGNED NOT NULL,
  jumlah DECIMAL(12,3) NOT NULL,
  harga_beli DECIMAL(15,2) NOT NULL DEFAULT 0,
  tanggal DATE NOT NULL,
  keterangan VARCHAR(255) DEFAULT NULL,
  id_user INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_stok),
  KEY idx_stok_toko (id_toko, tanggal),
  KEY idx_stok_produk (id_produk),
  CONSTRAINT fk_stok_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE,
  CONSTRAINT fk_stok_produk FOREIGN KEY (id_produk) REFERENCES tb_produk (id_produk) ON DELETE CASCADE,
  CONSTRAINT fk_stok_user FOREIGN KEY (id_user) REFERENCES tb_user (id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permintaan retur / koreksi transaksi.
-- Kasir hanya dapat MENGAJUKAN retur; Super Admin yang menyetujui atau menolak.
CREATE TABLE IF NOT EXISTS tb_retur (
  id_retur INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_toko INT UNSIGNED NOT NULL,
  id_penjualan INT UNSIGNED NOT NULL,
  id_detail INT UNSIGNED NOT NULL,
  id_produk INT UNSIGNED NOT NULL,
  nama_produk VARCHAR(120) NOT NULL,
  tipe_satuan VARCHAR(10) NOT NULL DEFAULT 'pcs',
  jumlah DECIMAL(12,3) NOT NULL,
  nominal DECIMAL(15,2) NOT NULL DEFAULT 0,
  alasan VARCHAR(255) NOT NULL,
  status ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  id_pemohon INT UNSIGNED NOT NULL,
  id_admin INT UNSIGNED DEFAULT NULL,
  catatan_admin VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diproses_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id_retur),
  KEY idx_retur_toko (id_toko, created_at),
  KEY idx_retur_status (status),
  KEY idx_retur_penjualan (id_penjualan),
  KEY idx_retur_detail (id_detail),
  CONSTRAINT fk_retur_toko FOREIGN KEY (id_toko) REFERENCES tb_toko (id_toko) ON DELETE CASCADE,
  CONSTRAINT fk_retur_penjualan FOREIGN KEY (id_penjualan) REFERENCES tb_penjualan (id_penjualan) ON DELETE CASCADE,
  CONSTRAINT fk_retur_detail FOREIGN KEY (id_detail) REFERENCES tb_detail_penjualan (id_detail) ON DELETE CASCADE,
  CONSTRAINT fk_retur_produk FOREIGN KEY (id_produk) REFERENCES tb_produk (id_produk),
  CONSTRAINT fk_retur_pemohon FOREIGN KEY (id_pemohon) REFERENCES tb_user (id_user),
  CONSTRAINT fk_retur_admin FOREIGN KEY (id_admin) REFERENCES tb_user (id_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- Akun demo Super Admin (akses penuh) -> username: superadmin | password: admin123
-- Aman dijalankan ulang. Segera ganti password setelah login.
-- ============================================================
INSERT INTO tb_user (id_toko, nama, username, password, role, status)
VALUES (NULL, 'Super Admin', 'superadmin', '$2y$10$.ilZ2AfPzCN1my/AgDjZn.EVZYdltdmZcBQFQSIXv9k5p37h3ktCi', 'super_admin', 'aktif')
ON DUPLICATE KEY UPDATE
  password = VALUES(password), role = 'super_admin', status = 'aktif', id_toko = NULL;