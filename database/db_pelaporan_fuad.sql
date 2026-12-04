-- ============================================================================
-- Database: db_pelaporan_fuad
-- Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus FUAD UINSI Samarinda
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `db_pelaporan_fuad`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_pelaporan_fuad`;

-- Tabel utama pengguna (Mahasiswa, Dosen, Petugas, dan Admin)
CREATE TABLE IF NOT EXISTS `pengguna` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `nomor_identitas` VARCHAR(50) NOT NULL COMMENT 'NIM untuk Mahasiswa, NIDN/NIP untuk Dosen, ID/NIP untuk Petugas & Admin',
  `email` VARCHAR(120) NOT NULL,
  `no_hp` VARCHAR(25) DEFAULT NULL,
  `unit_prodi` VARCHAR(100) DEFAULT NULL COMMENT 'Program Studi / Unit Kerja',
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('mahasiswa', 'dosen', 'petugas', 'admin') NOT NULL,
  `status_akun` ENUM('aktif', 'pending', 'ditolak') NOT NULL DEFAULT 'pending',
  `catatan_admin` VARCHAR(255) DEFAULT NULL,
  `disetujui_oleh` INT UNSIGNED DEFAULT NULL,
  `disetujui_pada` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pengguna_nomor_identitas` (`nomor_identitas`),
  UNIQUE KEY `uq_pengguna_email` (`email`),
  KEY `idx_pengguna_role_status` (`role`, `status_akun`),
  KEY `idx_pengguna_disetujui_oleh` (`disetujui_oleh`),
  CONSTRAINT `fk_pengguna_admin_approver`
    FOREIGN KEY (`disetujui_oleh`) REFERENCES `pengguna` (`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Akun Admin bawaan untuk menyetujui / menolak pendaftaran petugas
-- Identitas Login: ADMIN001 atau admin@fuad.uinsi.ac.id
-- Kata Sandi    : AdminFuad123!
INSERT INTO `pengguna` (
  `nama_lengkap`,
  `nomor_identitas`,
  `email`,
  `no_hp`,
  `unit_prodi`,
  `password_hash`,
  `role`,
  `status_akun`,
  `catatan_admin`,
  `disetujui_pada`
) VALUES (
  'Administrator Sarpras FUAD',
  'ADMIN001',
  'admin@fuad.uinsi.ac.id',
  '081100000001',
  'Bagian Umum & Sarpras FUAD',
  '$2y$12$GqzAs.kkzV.ykrXGHjTyVuKnTNX61wrvh7A7FDbRZ0tV6G0DcDQb2',
  'admin',
  'aktif',
  'Akun administrator bawaan sistem',
  NOW()
) ON DUPLICATE KEY UPDATE
  `nama_lengkap` = VALUES(`nama_lengkap`);
