<?php
/**
 * Konfigurasi Koneksi Database MySQL (PDO)
 * Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus FUAD UINSI Samarinda
 */

declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'db_pelaporan_fuad';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

/**
 * Mengembalikan instance PDO tunggal untuk koneksi ke database db_pelaporan_fuad.
 *
 * @throws RuntimeException jika koneksi ke MySQL gagal.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        throw new RuntimeException(
            'Koneksi ke database db_pelaporan_fuad gagal. Pastikan layanan MySQL XAMPP aktif dan database sudah dibuat.',
            0,
            $e
        );
    }

    return $pdo;
}
