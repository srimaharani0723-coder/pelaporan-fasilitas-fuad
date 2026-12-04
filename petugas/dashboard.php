<?php
/**
 * Dashboard Portal Petugas Sarpras
 * Hanya dapat diakses oleh pengguna dengan role 'petugas' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/user_dashboard_view.php';

$user = require_role(['petugas'], '..');

render_member_dashboard($user, [
    'page_title'     => 'Dashboard Petugas',
    'role_badge'     => 'Portal Petugas Sarpras',
    'icon'           => 'bi-tools',
    'id_label'       => 'ID / NIP Petugas',
    'unit_label'     => 'Unit / Bidang',
    'welcome_text'   => 'Akun Petugas Sarpras Anda telah disetujui oleh Administrator dan siap digunakan untuk operasional pemeliharaan fasilitas FUAD.',
    'panel_icon'     => 'bi-wrench-adjustable-circle-fill',
    'panel_title'    => 'Operasional Tim Sarpras',
    'panel_subtitle' => 'Pilih modul di bawah untuk memverifikasi dan menindaklanjuti laporan masuk',
    'features'       => [
        [
            'icon'      => 'bi-inboxes-fill',
            'title'     => 'Verifikasi Laporan Masuk',
            'desc'      => 'Terima dan verifikasi laporan kerusakan fasilitas dari mahasiswa dan dosen FUAD.',
            'url'       => 'laporan.php?status=menunggu_verifikasi',
            'btn_label' => 'Buka Laporan Masuk',
        ],
        [
            'icon'      => 'bi-check2-square',
            'title'     => 'Pembaruan Status Perbaikan',
            'desc'      => 'Perbarui status pengerjaan mulai dari dijadwalkan, dikerjakan, hingga selesai.',
            'url'       => 'laporan.php?status=semua',
            'btn_label' => 'Kelola Status Perbaikan',
        ],
    ],
    'footer_note'    => 'Akun Petugas Anda terverifikasi aktif di database db_pelaporan_fuad. Klik kartu fitur di atas untuk memverifikasi laporan masuk dan memperbarui progres perbaikan.',
]);
