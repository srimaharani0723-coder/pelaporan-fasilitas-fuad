<?php
/**
 * Helper Autentikasi, Keamanan Sesi, CSRF, dan Otorisasi Peran
 * Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus FUAD UINSI Samarinda
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const OFFICIAL_LOGO_RELATIVE = 'assets/img/logo-uinsi.png.png';

/**
 * Memulai sesi PHP dengan pengaturan cookie yang aman.
 */
function init_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Escape string untuk output HTML yang aman dari XSS.
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Menghasilkan atau mengambil CSRF token aktif dalam sesi.
 */
function csrf_token(): string
{
    init_session();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Memverifikasi CSRF token dari request POST secara constant-time.
 */
function verify_csrf(?string $token): bool
{
    init_session();

    if ($token === null || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Mengembalikan URL relatif dashboard sesuai role pengguna.
 */
function role_dashboard_path(string $role, string $prefix = '..'): string
{
    $routes = [
        'mahasiswa' => $prefix . '/mahasiswa/dashboard.php',
        'dosen'     => $prefix . '/dosen/dashboard.php',
        'petugas'   => $prefix . '/petugas/dashboard.php',
        'admin'     => $prefix . '/admin/dashboard.php',
    ];

    return $routes[$role] ?? ($prefix . '/index.php');
}

/**
 * Menyimpan pesan flash satu kali pakai ke dalam sesi.
 */
function flash_set(string $type, string $message): void
{
    init_session();
    $_SESSION['flash_message'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus pesan flash dari sesi.
 */
function flash_get(): ?array
{
    init_session();

    if (empty($_SESSION['flash_message']) || !is_array($_SESSION['flash_message'])) {
        return null;
    }

    $flash = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);

    return $flash;
}

/**
 * Mengembalikan daftar Program Studi / Unit yang tersedia per peran.
 *
 * @return array<int, string>
 */
function role_unit_options(string $role): array
{
    if ($role === 'mahasiswa' || $role === 'dosen') {
        return [
            'Komunikasi dan Penyiaran Islam (KPI)',
            'Bimbingan dan Konseling Islam (BKI)',
            'Manajemen Dakwah (MD)',
            'Ilmu Al-Qur\'an dan Tafsir (IAT)',
            'Ilmu Hadis (ILHA)',
            'Aqidah dan Filsafat Islam (AFI)',
            'Sistem Informasi / Penunjang FUAD',
        ];
    }

    if ($role === 'petugas') {
        return [
            'Teknisi Listrik & AC',
            'Teknisi Multimedia & Jaringan',
            'Pemeliharaan Gedung & Meubelair',
            'Kebersihan & Lingkungan Kampus',
            'Staf Umum & Sarpras FUAD',
        ];
    }

    return ['Bagian Umum & Sarpras FUAD'];
}

/**
 * Memeriksa dan mengambil data pengguna aktif dari database berdasarkan sesi.
 * Jika akun tidak lagi aktif atau tidak ditemukan, sesi dibersihkan.
 */
function current_user(): ?array
{
    init_session();

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !ctype_digit((string) $userId)) {
        return null;
    }

    try {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'SELECT id, nama_lengkap, nomor_identitas, email, no_hp, unit_prodi, role, status_akun, catatan_admin, disetujui_pada, created_at
             FROM pengguna
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $userId]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if (!$user || $user['status_akun'] !== 'aktif') {
        logout_user();
        return null;
    }

    return $user;
}

/**
 * Memastikan pengguna sudah login, berstatus aktif, dan memiliki salah satu role yang diizinkan.
 *
 * @param array<int, string> $allowedRoles
 */
function require_role(array $allowedRoles, string $prefix = '..'): array
{
    $user = current_user();

    if (!$user) {
        $defaultRole = $allowedRoles[0] ?? 'mahasiswa';
        header('Location: ' . $prefix . '/auth/login.php?role=' . urlencode($defaultRole) . '&notice=auth');
        exit;
    }

    if (!in_array($user['role'], $allowedRoles, true)) {
        flash_set('warning', 'Anda tidak memiliki izin mengakses halaman tersebut.');
        header('Location: ' . role_dashboard_path($user['role'], $prefix));
        exit;
    }

    return $user;
}

/**
 * Menyimpan data sesi pengguna yang berhasil login dan melakukan regenerasi session ID.
 */
function login_user_session(array $user): void
{
    init_session();
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_role'] = (string) $user['role'];
    $_SESSION['user_name'] = (string) $user['nama_lengkap'];
    $_SESSION['logged_in_at'] = time();
}

/**
 * Menghapus seluruh data sesi dan cookie sesi saat logout.
 */
function logout_user(): void
{
    init_session();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Memeriksa apakah login sedang dibatasi sementara akibat terlalu banyak percobaan gagal.
 */
function is_login_rate_limited(string $role): ?int
{
    init_session();
    $key = 'login_attempts_' . $role;
    $record = $_SESSION[$key] ?? null;

    if (!is_array($record)) {
        return null;
    }

    $blockedUntil = (int) ($record['blocked_until'] ?? 0);
    if ($blockedUntil > time()) {
        return $blockedUntil - time();
    }

    return null;
}

/**
 * Mencatat percobaan login gagal dan menerapkan jeda jika melebihi batas.
 */
function record_failed_login(string $role): void
{
    init_session();
    $key = 'login_attempts_' . $role;
    $now = time();
    $record = $_SESSION[$key] ?? ['count' => 0, 'first_at' => $now, 'blocked_until' => 0];

    if ($now - (int) $record['first_at'] > 600) {
        $record = ['count' => 0, 'first_at' => $now, 'blocked_until' => 0];
    }

    $record['count'] = (int) $record['count'] + 1;
    if ($record['count'] >= 5) {
        $record['blocked_until'] = $now + 180; // cooldown 3 menit
        $record['count'] = 0;
    }

    $_SESSION[$key] = $record;
}

/**
 * Menghapus catatan gagal login setelah login berhasil.
 */
function clear_failed_login(string $role): void
{
    init_session();
    unset($_SESSION['login_attempts_' . $role]);
}
