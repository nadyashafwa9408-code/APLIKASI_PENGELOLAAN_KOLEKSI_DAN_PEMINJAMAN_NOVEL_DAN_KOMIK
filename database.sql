-- ============================================================================
-- Buku.in - Aplikasi Data Koleksi dan Peminjaman Komik/Novel Pribadi (PRO-11)
-- Kompatibel: MySQL 8.4.3 / phpMyAdmin (Laragon)
-- Akun Demo (password semua akun demo: demo123):
--   Admin    : admin@demo.com / demo123
--   Peminjam : peminjam@demo.com / demo123
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `buku_in`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `buku_in`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `notifikasi`;
DROP TABLE IF EXISTS `wishlist`;
DROP TABLE IF EXISTS `pinjam_koleksi`;
DROP TABLE IF EXISTS `koleksi`;
DROP TABLE IF EXISTS `teman`;
DROP TABLE IF EXISTS `genre`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel Genre / Kategori
CREATE TABLE `genre` (
  `id_genre` INT NOT NULL AUTO_INCREMENT,
  `nama_genre` VARCHAR(50) NOT NULL,
  `ikon` VARCHAR(30) NOT NULL DEFAULT 'tag',
  `warna` VARCHAR(20) NOT NULL DEFAULT 'purple',
  PRIMARY KEY (`id_genre`),
  UNIQUE KEY `uq_nama_genre` (`nama_genre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Koleksi (Novel & Komik)
CREATE TABLE `koleksi` (
  `id_koleksi` INT NOT NULL AUTO_INCREMENT,
  `id_genre` INT NOT NULL,
  `judul` VARCHAR(150) NOT NULL,
  `penulis` VARCHAR(100) NOT NULL,
  `penerbit` VARCHAR(100) NOT NULL DEFAULT '-',
  `jenis` ENUM('Novel', 'Komik') NOT NULL DEFAULT 'Novel',
  `volume` VARCHAR(20) NOT NULL DEFAULT '1',
  `tahun` YEAR NOT NULL,
  `kondisi` VARCHAR(30) NOT NULL DEFAULT 'Baik',
  `stok` INT UNSIGNED NOT NULL DEFAULT 1,
  `rating` DECIMAL(2,1) NOT NULL DEFAULT 4.5,
  `jumlah_ulasan` INT UNSIGNED NOT NULL DEFAULT 0,
  `cover_gambar` VARCHAR(255) DEFAULT NULL,
  `warna_cover` VARCHAR(30) NOT NULL DEFAULT 'purple',
  `deskripsi` TEXT DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Tersedia',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_koleksi`),
  KEY `idx_koleksi_genre` (`id_genre`),
  KEY `idx_koleksi_status` (`status`),
  CONSTRAINT `fk_koleksi_genre` FOREIGN KEY (`id_genre`) REFERENCES `genre` (`id_genre`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Teman / Pengguna (Admin & Peminjam)
CREATE TABLE `teman` (
  `id_teman` INT NOT NULL AUTO_INCREMENT,
  `nama` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `no_hp` VARCHAR(20) NOT NULL DEFAULT '-',
  `peran` ENUM('admin', 'peminjam') NOT NULL DEFAULT 'peminjam',
  `status` ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  `genre_favorit` VARCHAR(100) NOT NULL DEFAULT 'Fiksi & Pengembangan Diri',
  `bahasa_bacaan` VARCHAR(50) NOT NULL DEFAULT 'Bahasa Indonesia',
  `pengingat_tenggat` TINYINT(1) NOT NULL DEFAULT 1,
  `tgl_bergabung` DATE NOT NULL,
  PRIMARY KEY (`id_teman`),
  UNIQUE KEY `uq_teman_username` (`username`),
  UNIQUE KEY `uq_teman_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Transaksi Peminjaman & Pengembalian
CREATE TABLE `pinjam_koleksi` (
  `id_pinjam` INT NOT NULL AUTO_INCREMENT,
  `id_koleksi` INT NOT NULL,
  `id_teman` INT NOT NULL,
  `tgl_pinjam` DATE NOT NULL,
  `batas_kembali` DATE NOT NULL,
  `tgl_kembali` DATE DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Menunggu',
  `rating_ulasan` TINYINT UNSIGNED DEFAULT NULL,
  `ulasan` VARCHAR(255) DEFAULT NULL,
  `catatan` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pinjam`),
  KEY `idx_pinjam_koleksi` (`id_koleksi`),
  KEY `idx_pinjam_teman` (`id_teman`),
  KEY `idx_pinjam_status` (`status`),
  CONSTRAINT `fk_pinjam_koleksi` FOREIGN KEY (`id_koleksi`) REFERENCES `koleksi` (`id_koleksi`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pinjam_teman` FOREIGN KEY (`id_teman`) REFERENCES `teman` (`id_teman`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Wishlist Peminjam
CREATE TABLE `wishlist` (
  `id_wishlist` INT NOT NULL AUTO_INCREMENT,
  `id_teman` INT NOT NULL,
  `id_koleksi` INT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_wishlist`),
  UNIQUE KEY `uq_wishlist_user_book` (`id_teman`, `id_koleksi`),
  CONSTRAINT `fk_wishlist_teman` FOREIGN KEY (`id_teman`) REFERENCES `teman` (`id_teman`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_wishlist_koleksi` FOREIGN KEY (`id_koleksi`) REFERENCES `koleksi` (`id_koleksi`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Notifikasi Aplikasi
CREATE TABLE `notifikasi` (
  `id_notif` INT NOT NULL AUTO_INCREMENT,
  `id_teman` INT NOT NULL,
  `id_koleksi` INT DEFAULT NULL,
  `judul` VARCHAR(120) NOT NULL,
  `pesan` VARCHAR(255) NOT NULL,
  `tipe` VARCHAR(30) NOT NULL DEFAULT 'buku_baru',
  `sudah_dibaca` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notif`),
  KEY `idx_notif_teman` (`id_teman`, `sudah_dibaca`),
  CONSTRAINT `fk_notif_teman` FOREIGN KEY (`id_teman`) REFERENCES `teman` (`id_teman`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_notif_koleksi` FOREIGN KEY (`id_koleksi`) REFERENCES `koleksi` (`id_koleksi`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA AWAL (SEED DATA)
-- ============================================================================

INSERT INTO `genre` (`id_genre`, `nama_genre`, `ikon`, `warna`) VALUES
(1, 'Fantasi', 'star', 'purple'),
(2, 'Romansa', 'heart', 'coral'),
(3, 'Misteri', 'search', 'ocean'),
(4, 'Aksi', 'bolt', 'amber'),
(5, 'Slice of Life', 'book', 'emerald'),
(6, 'Sejarah', 'clock', 'navy'),
(7, 'Pengembangan Diri', 'spark', 'plum'),
(8, 'Fiksi', 'feather', 'crimson');

INSERT INTO `koleksi`
  (`id_koleksi`, `id_genre`, `judul`, `penulis`, `penerbit`, `jenis`, `volume`, `tahun`, `kondisi`, `stok`, `rating`, `jumlah_ulasan`, `cover_gambar`, `warna_cover`, `deskripsi`, `status`)
VALUES
(1, 5, 'Laskar Pelangi', 'Andrea Hirata', 'Bentang Pustaka', 'Novel', '1', 2005, 'Baik', 3, 4.8, 31, NULL, 'purple', 'Kisah inspiratif sepuluh anak Belitung yang berjuang meraih mimpi melalui pendidikan.', 'Tersedia'),
(2, 2, 'Dilan 1990', 'Pidi Baiq', 'Pastel Books', 'Novel', '1', 2014, 'Baik', 2, 4.6, 34, NULL, 'coral', 'Cerita romansa remaja Bandung tahun 1990 antara Dilan dan Milea yang penuh kenangan.', 'Tersedia'),
(3, 8, 'Laut Bercerita', 'Leila S. Chudori', 'Kepustakaan Populer Gramedia', 'Novel', '1', 2017, 'Baik', 2, 4.9, 37, NULL, 'ocean', 'Novel fiksi sejarah yang menyentuh tentang persahabatan, keluarga, dan kehilangan.', 'Tersedia'),
(4, 7, 'Filosofi Teras', 'Henry Manampiring', 'Kompas', 'Novel', '1', 2018, 'Baik', 2, 4.7, 40, NULL, 'amber', 'Pengantar filsafat Stoa yang praktis untuk menghadapi kecemasan di era modern.', 'Tersedia'),
(5, 7, 'Atomic Habits', 'James Clear', 'Gramedia Pustaka Utama', 'Novel', '1', 2018, 'Baik', 4, 4.9, 28, NULL, 'emerald', 'Panduan membangun kebiasaan baik dan menghilangkan kebiasaan buruk melalui perubahan kecil.', 'Tersedia'),
(6, 4, 'One Piece Vol. 1', 'Eiichiro Oda', 'Elex Media Komputindo', 'Komik', 'Vol. 1', 1997, 'Baik', 2, 4.9, 45, NULL, 'coral', 'Awal petualangan Monkey D. Luffy berlayar mencari harta karun legendaris One Piece.', 'Tersedia'),
(7, 3, 'Detective Conan Vol. 1', 'Gosho Aoyama', 'Elex Media Komputindo', 'Komik', 'Vol. 1', 1994, 'Baik', 2, 4.8, 22, NULL, 'navy', 'Shinichi Kudo menyusut menjadi anak kecil dan memecahkan kasus misteri sebagai Conan Edogawa.', 'Tersedia'),
(8, 1, 'Jujutsu Kaisen Vol. 5', 'Gege Akutami', 'Elex Media Komputindo', 'Komik', 'Vol. 5', 2019, 'Baik', 1, 4.7, 19, NULL, 'plum', 'Pertarungan sengit para penyihir jujutsu menghadapi kutukan tingkat tinggi.', 'Tersedia'),
(9, 1, 'Bumi', 'Tere Liye', 'Gramedia Pustaka Utama', 'Novel', 'Seri 1', 2014, 'Cukup', 2, 4.6, 25, NULL, 'purple', 'Petualangan Raib, Seli, dan Ali menjelajahi dunia paralel Klan Bulan.', 'Tersedia'),
(10, 5, 'Spy x Family Vol. 1', 'Tatsuya Endo', 'Elex Media Komputindo', 'Komik', 'Vol. 1', 2019, 'Baik', 2, 4.8, 16, NULL, 'emerald', 'Keluarga palsu antara mata-mata, pembunuh bayaran, dan anak pembaca pikiran.', 'Tersedia');

-- Password semua akun demo adalah: demo123
INSERT INTO `teman`
  (`id_teman`, `nama`, `username`, `email`, `password`, `no_hp`, `peran`, `status`, `genre_favorit`, `bahasa_bacaan`, `pengingat_tenggat`, `tgl_bergabung`)
VALUES
(1, 'Admin Demo', 'admin', 'admin@demo.com', '$2y$10$tRJyVDsbybaDaj5qx7vaLegyD274g/HjmVcs348DPq8o0Die9gVwm', '081200000001', 'admin', 'Aktif', 'Semua Genre', 'Bahasa Indonesia', 1, '2024-01-01'),
(2, 'Nadya Safwa', 'nadyasafwa', 'peminjam@demo.com', '$2y$10$tRJyVDsbybaDaj5qx7vaLegyD274g/HjmVcs348DPq8o0Die9gVwm', '081234567890', 'peminjam', 'Aktif', 'Fiksi & Pengembangan Diri', 'Bahasa Indonesia', 1, '2024-01-12'),
(3, 'Rara Putri', 'raraputri', 'rara.putri@email.com', '$2y$10$tRJyVDsbybaDaj5qx7vaLegyD274g/HjmVcs348DPq8o0Die9gVwm', '081298765432', 'peminjam', 'Aktif', 'Romansa & Fantasi', 'Bahasa Indonesia', 1, '2024-01-12'),
(4, 'Fadil Akbar', 'fadilakbar', 'fadil.akbar@email.com', '$2y$10$tRJyVDsbybaDaj5qx7vaLegyD274g/HjmVcs348DPq8o0Die9gVwm', '081345678901', 'peminjam', 'Aktif', 'Aksi & Misteri', 'Bahasa Indonesia', 1, '2024-01-12'),
(5, 'Dimas Pratama', 'dimaspratama', 'dimas@email.com', '$2y$10$tRJyVDsbybaDaj5qx7vaLegyD274g/HjmVcs348DPq8o0Die9gVwm', '081567890123', 'peminjam', 'Nonaktif', 'Pengembangan Diri', 'Bahasa Indonesia', 0, '2024-01-12');

INSERT INTO `pinjam_koleksi`
  (`id_pinjam`, `id_koleksi`, `id_teman`, `tgl_pinjam`, `batas_kembali`, `tgl_kembali`, `status`, `rating_ulasan`, `ulasan`, `catatan`)
VALUES
(1, 6, 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), NULL, 'Dipinjam', NULL, NULL, 'Pinjam untuk dibaca akhir pekan'),
(2, 3, 2, DATE_SUB(CURDATE(), INTERVAL 18 DAY), DATE_SUB(CURDATE(), INTERVAL 4 DAY), NULL, 'Terlambat', NULL, NULL, 'Belum sempat dikembalikan'),
(3, 2, 2, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_SUB(CURDATE(), INTERVAL 21 DAY), 'Dikembalikan', 5, 'Ceritanya ringan dan bikin nostalgia!', 'Dikembalikan dalam kondisi baik'),
(4, 7, 3, DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY), NULL, 'Dipinjam', NULL, NULL, 'Suka banget misterinya'),
(5, 8, 4, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), NULL, 'Menunggu', NULL, NULL, 'Mohon konfirmasi admin'),
(6, 5, 3, DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_SUB(CURDATE(), INTERVAL 12 DAY), 'Dikembalikan', 5, 'Sangat bermanfaat untuk manajemen kebiasaan.', NULL),
(7, 4, 4, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), DATE_SUB(CURDATE(), INTERVAL 8 DAY), 'Dikembalikan', 5, 'Mudah dipahami dan aplikatif.', NULL);

INSERT INTO `wishlist` (`id_teman`, `id_koleksi`) VALUES
(2, 3),
(2, 4),
(2, 5);

INSERT INTO `notifikasi` (`id_teman`, `id_koleksi`, `judul`, `pesan`, `tipe`, `sudah_dibaca`) VALUES
(2, 10, 'Buku Baru Ditambahkan', 'Komik "Spy x Family Vol. 1" kini tersedia di koleksi Buku.in.', 'buku_baru', 0),
(2, 3, 'Pengingat Tenggat Kembali', 'Peminjaman "Laut Bercerita" telah melewati batas kembali. Segera kembalikan ke pemilik.', 'tenggat', 0),
(1, 8, 'Pengajuan Peminjaman Baru', 'Fadil Akbar mengajukan peminjaman "Jujutsu Kaisen Vol. 5".', 'transaksi', 0);
