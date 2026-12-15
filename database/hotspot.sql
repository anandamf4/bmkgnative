-- Tabel Hotspot
-- Database: bmkgnative

CREATE TABLE IF NOT EXISTS `hotspot_dataset` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `judul` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal` date DEFAULT NULL,
  `jam` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pagi',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hotspot_point` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `dataset_id` int UNSIGNED NOT NULL,
  `point_no` int UNSIGNED NOT NULL DEFAULT 0,
  `bujur` decimal(10,6) NOT NULL,
  `lintang` decimal(10,6) NOT NULL,
  `tingkat_kepercayaan` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kabupaten_kota` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `kecamatan` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `satelit` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `tanggal` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `waktu` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `keterangan` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `idx_hotspot_point_dataset` (`dataset_id`),
  CONSTRAINT `fk_hotspot_point_dataset` FOREIGN KEY (`dataset_id`) REFERENCES `hotspot_dataset` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
