-- ============================================================================
-- Seblak Teh Dewi - Skema Database MySQL 8 / MariaDB
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `seblak_teh_dewi`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `seblak_teh_dewi`;

-- 1. Tabel Staff (Dapur & Kasir/Admin)
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('dapur', 'admin') NOT NULL,
  `display_name` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Menu Utama & Paket
CREATE TABLE IF NOT EXISTS `menus` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `price` INT UNSIGNED NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Seblak',
  `emoji` VARCHAR(16) NOT NULL DEFAULT '🍲',
  `image_path` VARCHAR(255) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_menus_active` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Topping / Add-on
CREATE TABLE IF NOT EXISTS `addons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `price` INT UNSIGNED NOT NULL,
  `emoji` VARCHAR(16) NOT NULL DEFAULT '✨',
  `image_path` VARCHAR(255) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_addons_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Pesanan
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(20) NOT NULL,
  `customer_name` VARCHAR(100) NOT NULL DEFAULT 'Pelanggan',
  `customer_phone` VARCHAR(30) NULL DEFAULT NULL,
  `customer_note` VARCHAR(255) NULL DEFAULT NULL,
  `service_type` ENUM('Dine-in', 'Takeaway') NOT NULL,
  `pickup_time` CHAR(5) NOT NULL,
  `order_date` DATE NOT NULL,
  `subtotal` INT UNSIGNED NOT NULL,
  `total` INT UNSIGNED NOT NULL,
  `payment_method` ENUM('QRIS', 'Tunai') NULL DEFAULT NULL,
  `payment_status` ENUM(
    'Menunggu Pembayaran',
    'Menunggu Konfirmasi',
    'Menunggu Pembayaran Tunai',
    'Lunas',
    'Ditolak'
  ) NOT NULL DEFAULT 'Menunggu Pembayaran',
  `payment_proof_path` VARCHAR(255) NULL DEFAULT NULL,
  `kitchen_status` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0=Menunggu, 1=Diproses, 2=Siap, 3=Selesai',
  `customer_seen` TINYINT(1) NOT NULL DEFAULT 0,
  `session_token` VARCHAR(64) NOT NULL DEFAULT '',
  `paid_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_code` (`order_code`),
  KEY `idx_orders_slot` (`order_date`, `pickup_time`),
  KEY `idx_orders_payment` (`payment_status`),
  KEY `idx_orders_kitchen` (`kitchen_status`, `order_date`),
  KEY `idx_orders_session` (`session_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Item Pesanan (snapshot nama & harga saat transaksi)
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `menu_id` INT UNSIGNED NULL DEFAULT NULL,
  `menu_name` VARCHAR(120) NOT NULL,
  `unit_price` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `line_total` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_items_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Add-on Item Pesanan
CREATE TABLE IF NOT EXISTS `order_item_addons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_item_id` INT UNSIGNED NOT NULL,
  `addon_id` INT UNSIGNED NULL DEFAULT NULL,
  `addon_name` VARCHAR(100) NOT NULL,
  `unit_price` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `line_total` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_addons_item` (`order_item_id`),
  CONSTRAINT `fk_item_addons_item` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_addons_addon` FOREIGN KEY (`addon_id`) REFERENCES `addons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Pengaturan Warung
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(60) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA AWAL PRODUKSI (Akun awal, pengaturan warung, katalog menu & topping)
-- ============================================================================

INSERT IGNORE INTO `users` (`id`, `username`, `password`, `role`, `display_name`) VALUES
  (1, 'dapur', '1234', 'dapur', 'Tim Dapur'),
  (2, 'admin', '1234', 'admin', 'Kasir & Admin');

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
  ('store_name', 'Seblak Teh Dewi'),
  ('store_tagline', 'Pesan mandiri, jam pasti, dapur tertata 🌸'),
  ('store_address', 'Jalan Raya Cibeuti'),
  ('open_time', '10:00'),
  ('close_time', '21:00'),
  ('max_orders_per_slot', '3'),
  ('timezone', 'auto'),
  ('qris_image_path', ''),
  ('qris_note', 'Pastikan nama merchant sesuai sebelum membayar.');

INSERT IGNORE INTO `menus` (`id`, `name`, `description`, `price`, `category`, `emoji`, `is_active`, `sort_order`) VALUES
  (1, 'Seblak Prasmanan', 'Racik sendiri, pedasnya sesuai selera', 18000, 'Seblak', '🍲', 1, 1),
  (2, 'Mie Jebew', 'Mie pedas gurih level jebew', 14000, 'Mie', '🍜', 1, 2),
  (3, 'Seblak Ceker', 'Ceker empuk, kuah kental', 15000, 'Seblak', '🍗', 1, 3),
  (4, 'Paket Hemat', 'Seblak + es teh manis', 20000, 'Paket', '🧋', 1, 4),
  (5, 'Mie Jebew Level 5', 'Khusus pemberani', 16000, 'Mie', '🌶️', 1, 5);

INSERT IGNORE INTO `addons` (`id`, `name`, `price`, `emoji`, `is_active`) VALUES
  (1, 'Telur', 3000, '🥚', 1),
  (2, 'Sosis', 3000, '🌭', 1),
  (3, 'Bakso', 4000, '🍡', 1),
  (4, 'Keju', 4000, '🧀', 1),
  (5, 'Kerupuk', 2000, '🍘', 1);
