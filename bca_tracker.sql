-- SQL Schema untuk Tracker Mutasi Bank (bca_tracker)
-- Database: bca_tracker

CREATE DATABASE IF NOT EXISTS `bca_tracker` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `bca_tracker`;

-- --------------------------------------------------------

-- Table: `users`
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'admin',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table: `settings`
CREATE TABLE IF NOT EXISTS `settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci,
  `user_id` int DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_setting` (`user_id`,`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- Table template for mutasi (BCA, BSI, Maybank, CIMB Niaga)
-- Table: `mutasi_bca`
CREATE TABLE IF NOT EXISTS `mutasi_bca` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL,
  `tipe` enum('DB','CR') COLLATE utf8mb4_unicode_ci NOT NULL,
  `saldo_akhir` decimal(15,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` int DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_tx_refined` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`),
  UNIQUE KEY `unique_tx` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`,`saldo_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `mutasi_bsi`
CREATE TABLE IF NOT EXISTS `mutasi_bsi` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL,
  `tipe` enum('DB','CR') COLLATE utf8mb4_unicode_ci NOT NULL,
  `saldo_akhir` decimal(15,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` int DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_tx_refined` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`),
  UNIQUE KEY `unique_tx` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`,`saldo_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `mutasi_maybank`
CREATE TABLE IF NOT EXISTS `mutasi_maybank` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL,
  `tipe` enum('DB','CR') COLLATE utf8mb4_unicode_ci NOT NULL,
  `saldo_akhir` decimal(15,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` int DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_tx_refined` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`),
  UNIQUE KEY `unique_tx` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`,`saldo_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `mutasi_cimb`
CREATE TABLE IF NOT EXISTS `mutasi_cimb` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tanggal` date NOT NULL,
  `keterangan` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `nominal` decimal(15,2) NOT NULL,
  `tipe` enum('DB','CR') COLLATE utf8mb4_unicode_ci NOT NULL,
  `saldo_akhir` decimal(15,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` int DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_tx_refined` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`),
  UNIQUE KEY `unique_tx` (`user_id`,`tanggal`,`keterangan`(100),`nominal`,`tipe`,`saldo_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
