-- Tabel Peringatan Dini Cuaca 3 Hari
-- Database: bmkgnative

CREATE TABLE IF NOT EXISTS `peringatan_dini_cuaca_3_hari` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `judul` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `gambar` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'JSON array path gambar',
  `tanggal_berlaku` date NOT NULL,
  `tanggal_berakhir` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
