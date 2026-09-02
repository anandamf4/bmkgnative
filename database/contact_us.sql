-- Tabel Contact Us
-- Database: bmkgnative

CREATE TABLE IF NOT EXISTS `contact_us` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipe` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label_kustom` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `nilai` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_contact_tipe` (`tipe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
