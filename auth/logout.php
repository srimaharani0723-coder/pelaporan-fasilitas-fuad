<?php
/**
 * Handler Logout Aman (POST + CSRF Verification)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

init_session();

$role = $_SESSION['user_role'] ?? 'mahasiswa';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('warning', 'Permintaan keluar tidak valid. Silakan coba lagi.');
        header('Location: ' . role_dashboard_path((string) $role));
        exit;
    }

    logout_user();
    header('Location: login.php?role=' . urlencode((string) $role) . '&notice=logout');
    exit;
}

// Jika diakses lewat GET, arahkan kembali ke dashboard atau beranda tanpa memutus sesi secara paksa
if ($user = current_user()) {
    header('Location: ' . role_dashboard_path($user['role']));
    exit;
}

header('Location: ../index.php');
exit;
