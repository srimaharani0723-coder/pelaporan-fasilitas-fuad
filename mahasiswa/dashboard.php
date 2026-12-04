<?php
/**
 * Dashboard Portal Mahasiswa
 * Hanya dapat diakses oleh pengguna dengan role 'mahasiswa' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/user_dashboard_view.php';

$user = require_role(['mahasiswa'], '..');

render_member_dashboard($user, [
    'page_title'     => 'Dashboard Mahasiswa',
    'role_badge'     => 'Portal Mahasiswa',
    'icon'           => 'bi-mortarboard-fill',
    'id_label'       => 'NIM',
    'unit_label'     => 'Program Studi',
    'welcome_text'   => 'Anda masuk ke Portal Mahasiswa FUAD UINSI Samarinda. Akun mahasiswa diaktifkan otomatis setelah registrasi.',
    'panel_icon'     => 'bi-clipboard2-pulse-fill',
    'panel_title'    => 'Layanan Pelaporan Mahasiswa',
    'panel_subtitle' => 'Ringkasan modul yang tersedia untuk akun mahasiswa',
    'features'       => [
        [
            'icon'      => 'bi-plus-square-dotted',
            'title'     => 'Buat Laporan Kerusakan',
            'desc'      => 'Laporkan kerusakan fasilitas ruang kelas, laboratorium, atau area umum beserta foto lokasi.',
            'url'       => 'buat_laporan.php',
            'btn_label' => 'Ajukan Laporan',
        ],
        [
            'icon'      => 'bi-clock-history',
            'title'     => 'Pantau Status Perbaikan',
            'desc'      => 'Lacak progres verifikasi hingga penyelesaian laporan Anda secara transparan.',
            'url'       => 'riwayat_laporan.php',
            'btn_label' => 'Pantau Status',
        ],
    ],
    'footer_note'    => 'Autentikasi dan sesi akun Mahasiswa aktif telah terverifikasi dengan database db_pelaporan_fuad. Gunakan tombol Ajukan Laporan untuk mengirim laporan kerusakan atau Pantau Status untuk melacak progres perbaikan.',
]);
