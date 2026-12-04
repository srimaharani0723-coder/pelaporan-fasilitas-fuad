<?php
/**
 * Dashboard Portal Dosen
 * Hanya dapat diakses oleh pengguna dengan role 'dosen' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/user_dashboard_view.php';

$user = require_role(['dosen'], '..');

render_member_dashboard($user, [
    'page_title'     => 'Dashboard Dosen',
    'role_badge'     => 'Portal Dosen',
    'icon'           => 'bi-person-workspace',
    'id_label'       => 'NIDN / NIP',
    'unit_label'     => 'Prodi / Homebase',
    'welcome_text'   => 'Anda masuk ke Portal Dosen FUAD UINSI Samarinda. Akun dosen diaktifkan otomatis setelah registrasi.',
    'panel_icon'     => 'bi-easel2-fill',
    'panel_title'    => 'Layanan Pelaporan Dosen',
    'panel_subtitle' => 'Ringkasan modul penunjang sarana perkuliahan dan ruang dosen',
    'features'       => [
        [
            'icon'      => 'bi-projector-fill',
            'title'     => 'Laporan Sarana Perkuliahan',
            'desc'      => 'Laporkan kendala proyektor, audio, AC, papan tulis, maupun fasilitas ruang dosen.',
            'url'       => 'buat_laporan.php',
            'btn_label' => 'Ajukan Laporan',
        ],
        [
            'icon'      => 'bi-bell-fill',
            'title'     => 'Progres Tindak Lanjut',
            'desc'      => 'Pantau respon petugas sarpras agar kegiatan perkuliahan tetap berjalan lancar.',
            'url'       => 'riwayat_laporan.php',
            'btn_label' => 'Lihat Progres',
        ],
    ],
    'footer_note'    => 'Autentikasi dan sesi akun Dosen aktif telah terverifikasi dengan database db_pelaporan_fuad. Klik kartu fitur di atas untuk mengajukan laporan sarana perkuliahan atau memantau progres tindak lanjut.',
]);
