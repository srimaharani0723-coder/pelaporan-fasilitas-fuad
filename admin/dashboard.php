<?php
/**
 * Dashboard Administrator
 * - Ringkasan statistik jumlah mahasiswa, dosen, petugas, dan laporan.
 * - Persetujuan atau penolakan pendaftaran petugas berstatus pending.
 * - Monitoring seluruh akun terdaftar.
 * - Pencarian, pemfilteran, pemantauan laporan kerusakan & riwayat perubahan status.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$admin = require_role(['admin'], '..');
$pdo = get_db();

/**
 * Memvalidasi format tanggal YYYY-MM-DD.
 */
function valid_date_ymd(string $dateStr): string
{
    if ($dateStr === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $dateStr);
    return ($dt && $dt->format('Y-m-d') === $dateStr) ? $dateStr : '';
}

// Parameter filter bagian persetujuan petugas
$allowedFilters = ['pending', 'aktif', 'ditolak', 'semua'];
$filter = strtolower(trim((string) ($_GET['filter'] ?? 'pending')));
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'pending';
}

// Parameter filter bagian seluruh akun terdaftar
$allowedAccountRoles = ['semua', 'mahasiswa', 'dosen', 'petugas', 'admin'];
$roleAkun = strtolower(trim((string) ($_GET['role_akun'] ?? 'semua')));
if (!in_array($roleAkun, $allowedAccountRoles, true)) {
    $roleAkun = 'semua';
}
$cariAkun = trim((string) ($_GET['cari_akun'] ?? ''));

// Parameter pencarian dan filter laporan kerusakan
$allStatuses = laporan_all_statuses();
$kategoriOptions = laporan_kategori_options();

$qLaporan = trim((string) ($_GET['q'] ?? ''));
$kategoriFilter = trim((string) ($_GET['kategori'] ?? ''));
if ($kategoriFilter !== '' && !in_array($kategoriFilter, $kategoriOptions, true)) {
    $kategoriFilter = '';
}
$statusLaporanFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if ($statusLaporanFilter !== '' && !in_array($statusLaporanFilter, $allStatuses, true)) {
    $statusLaporanFilter = '';
}
$rolePelaporLaporan = strtolower(trim((string) ($_GET['role_pelapor'] ?? '')));
if (!in_array($rolePelaporLaporan, ['mahasiswa', 'dosen'], true)) {
    $rolePelaporLaporan = '';
}
$tanggalDari = valid_date_ymd(trim((string) ($_GET['tanggal_dari'] ?? '')));
$tanggalSampai = valid_date_ymd(trim((string) ($_GET['tanggal_sampai'] ?? '')));

// Proses persetujuan atau penolakan pendaftaran petugas
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: dashboard.php?filter=' . urlencode($filter) . '#persetujuan-petugas');
        exit;
    }

    $targetId = (int) ($_POST['petugas_id'] ?? 0);
    $action = trim((string) ($_POST['action'] ?? ''));
    $catatan = trim((string) ($_POST['catatan_admin'] ?? ''));

    if ($targetId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
        flash_set('warning', 'Permintaan aksi tidak valid.');
        header('Location: dashboard.php?filter=' . urlencode($filter) . '#persetujuan-petugas');
        exit;
    }

    $newStatus = ($action === 'approve') ? 'aktif' : 'ditolak';
    if ($catatan === '') {
        $catatan = ($action === 'approve')
            ? 'Disetujui oleh Administrator'
            : 'Ditolak oleh Administrator';
    }

    if (mb_strlen($catatan) > 255) {
        $catatan = mb_substr($catatan, 0, 255);
    }

    try {
        $updateStmt = $pdo->prepare(
            "UPDATE pengguna
             SET status_akun = :status_akun,
                 catatan_admin = :catatan_admin,
                 disetujui_oleh = :admin_id,
                 disetujui_pada = NOW()
             WHERE id = :target_id
               AND role = 'petugas'"
        );
        $updateStmt->execute([
            ':status_akun'   => $newStatus,
            ':catatan_admin' => $catatan,
            ':admin_id'      => (int) $admin['id'],
            ':target_id'     => $targetId,
        ]);

        if ($updateStmt->rowCount() > 0) {
            $msg = ($action === 'approve')
                ? 'Pendaftaran Petugas berhasil disetujui. Akun kini aktif dan dapat login.'
                : 'Pendaftaran Petugas telah ditolak.';
            flash_set($action === 'approve' ? 'success' : 'info', $msg);
        } else {
            flash_set('warning', 'Data petugas tidak ditemukan atau status tidak berubah.');
        }
    } catch (Throwable $e) {
        flash_set('danger', 'Gagal memperbarui status akun petugas.');
    }

    header('Location: dashboard.php?filter=' . urlencode($filter) . '#persetujuan-petugas');
    exit;
}

// Inisialisasi statistik dan daftar data
$totalMahasiswa  = 0;
$mahasiswaAktif  = 0;
$totalDosen      = 0;
$dosenAktif      = 0;
$totalPetugas    = 0;
$petugasPending  = 0;
$petugasAktif    = 0;
$petugasDitolak  = 0;
$totalLaporan    = 0;
$laporanCounts   = array_fill_keys($allStatuses, 0);

$petugasList     = [];
$allAccountsList = [];
$laporanList     = [];
$riwayatTerbaru  = [];
$dbLoadError     = '';

try {
    // 1. Statistik pengguna (mahasiswa, dosen, petugas)
    $statsStmt = $pdo->query(
        "SELECT
            COALESCE(SUM(CASE WHEN role = 'mahasiswa' THEN 1 ELSE 0 END), 0) AS total_mahasiswa,
            COALESCE(SUM(CASE WHEN role = 'mahasiswa' AND status_akun = 'aktif' THEN 1 ELSE 0 END), 0) AS mahasiswa_aktif,
            COALESCE(SUM(CASE WHEN role = 'dosen' THEN 1 ELSE 0 END), 0) AS total_dosen,
            COALESCE(SUM(CASE WHEN role = 'dosen' AND status_akun = 'aktif' THEN 1 ELSE 0 END), 0) AS dosen_aktif,
            COALESCE(SUM(CASE WHEN role = 'petugas' THEN 1 ELSE 0 END), 0) AS total_petugas,
            COALESCE(SUM(CASE WHEN role = 'petugas' AND status_akun = 'pending' THEN 1 ELSE 0 END), 0) AS petugas_pending,
            COALESCE(SUM(CASE WHEN role = 'petugas' AND status_akun = 'aktif' THEN 1 ELSE 0 END), 0) AS petugas_aktif,
            COALESCE(SUM(CASE WHEN role = 'petugas' AND status_akun = 'ditolak' THEN 1 ELSE 0 END), 0) AS petugas_ditolak
         FROM pengguna"
    );
    $stats = $statsStmt->fetch() ?: [];

    $totalMahasiswa = (int) ($stats['total_mahasiswa'] ?? 0);
    $mahasiswaAktif = (int) ($stats['mahasiswa_aktif'] ?? 0);
    $totalDosen     = (int) ($stats['total_dosen'] ?? 0);
    $dosenAktif     = (int) ($stats['dosen_aktif'] ?? 0);
    $totalPetugas   = (int) ($stats['total_petugas'] ?? 0);
    $petugasPending = (int) ($stats['petugas_pending'] ?? 0);
    $petugasAktif   = (int) ($stats['petugas_aktif'] ?? 0);
    $petugasDitolak = (int) ($stats['petugas_ditolak'] ?? 0);

    // 2. Statistik laporan per status
    $lapCountStmt = $pdo->query('SELECT status, COUNT(*) AS total FROM laporan GROUP BY status');
    foreach ($lapCountStmt->fetchAll() as $row) {
        $st = (string) $row['status'];
        $cnt = (int) $row['total'];
        if (array_key_exists($st, $laporanCounts)) {
            $laporanCounts[$st] = $cnt;
        }
        $totalLaporan += $cnt;
    }

    // 3. Daftar pendaftaran petugas berdasarkan filter status
    if ($filter === 'semua') {
        $petugasStmt = $pdo->query(
            "SELECT p.id, p.nama_lengkap, p.nomor_identitas, p.email, p.no_hp, p.unit_prodi,
                    p.status_akun, p.catatan_admin, p.disetujui_pada, p.created_at,
                    a.nama_lengkap AS nama_admin
             FROM pengguna p
             LEFT JOIN pengguna a ON p.disetujui_oleh = a.id
             WHERE p.role = 'petugas'
             ORDER BY FIELD(p.status_akun, 'pending', 'aktif', 'ditolak'), p.created_at DESC"
        );
        $petugasList = $petugasStmt->fetchAll();
    } else {
        $petugasStmt = $pdo->prepare(
            "SELECT p.id, p.nama_lengkap, p.nomor_identitas, p.email, p.no_hp, p.unit_prodi,
                    p.status_akun, p.catatan_admin, p.disetujui_pada, p.created_at,
                    a.nama_lengkap AS nama_admin
             FROM pengguna p
             LEFT JOIN pengguna a ON p.disetujui_oleh = a.id
             WHERE p.role = 'petugas' AND p.status_akun = :status
             ORDER BY p.created_at DESC"
        );
        $petugasStmt->execute([':status' => $filter]);
        $petugasList = $petugasStmt->fetchAll();
    }

    // 4. Seluruh akun terdaftar (filter role + pencarian)
    $akunWhere = [];
    $akunParams = [];
    if ($roleAkun !== 'semua') {
        $akunWhere[] = 'role = :role_akun';
        $akunParams[':role_akun'] = $roleAkun;
    }
    if ($cariAkun !== '') {
        $escapedAkun = '%' . addcslashes($cariAkun, '%_\\') . '%';
        $akunWhere[] = '(nama_lengkap LIKE :ak1 OR nomor_identitas LIKE :ak2 OR email LIKE :ak3)';
        $akunParams[':ak1'] = $escapedAkun;
        $akunParams[':ak2'] = $escapedAkun;
        $akunParams[':ak3'] = $escapedAkun;
    }

    $akunSql = 'SELECT id, nama_lengkap, nomor_identitas, email, no_hp, unit_prodi, role, status_akun, created_at FROM pengguna';
    if (!empty($akunWhere)) {
        $akunSql .= ' WHERE ' . implode(' AND ', $akunWhere);
    }
    $akunSql .= " ORDER BY FIELD(role, 'admin', 'petugas', 'dosen', 'mahasiswa'), created_at DESC";

    $akunStmt = $pdo->prepare($akunSql);
    $akunStmt->execute($akunParams);
    $allAccountsList = $akunStmt->fetchAll();

    // 5. Seluruh laporan kerusakan (filter keyword, kategori, tanggal, status)
    $lapWhere = [];
    $lapParams = [];

    if ($qLaporan !== '') {
        $escapedQ = '%' . addcslashes($qLaporan, '%_\\') . '%';
        $lapWhere[] = '(l.kode_laporan LIKE :q1 OR l.judul LIKE :q2 OR l.lokasi LIKE :q3 OR p.nama_lengkap LIKE :q4)';
        $lapParams[':q1'] = $escapedQ;
        $lapParams[':q2'] = $escapedQ;
        $lapParams[':q3'] = $escapedQ;
        $lapParams[':q4'] = $escapedQ;
    }
    if ($kategoriFilter !== '') {
        $lapWhere[] = 'l.kategori = :kategori';
        $lapParams[':kategori'] = $kategoriFilter;
    }
    if ($statusLaporanFilter !== '') {
        $lapWhere[] = 'l.status = :status_laporan';
        $lapParams[':status_laporan'] = $statusLaporanFilter;
    }
    if ($rolePelaporLaporan !== '') {
        $lapWhere[] = 'p.role = :role_pelapor_laporan';
        $lapParams[':role_pelapor_laporan'] = $rolePelaporLaporan;
    }
    if ($tanggalDari !== '') {
        $lapWhere[] = 'l.created_at >= :tgl_dari';
        $lapParams[':tgl_dari'] = $tanggalDari . ' 00:00:00';
    }
    if ($tanggalSampai !== '') {
        $lapWhere[] = 'l.created_at <= :tgl_sampai';
        $lapParams[':tgl_sampai'] = $tanggalSampai . ' 23:59:59';
    }

    $lapSql = 'SELECT l.id, l.kode_laporan, l.judul, l.kategori, l.lokasi, l.foto, l.status, l.catatan_petugas, l.created_at,
                      COALESCE(p.nama_lengkap, \'Pengguna Terhapus\') AS nama_pelapor,
                      COALESCE(p.nomor_identitas, \'-\') AS identitas_pelapor,
                      COALESCE(p.role, \'-\') AS role_pelapor,
                      ptg.nama_lengkap AS nama_petugas_penangan
               FROM laporan l
               LEFT JOIN pengguna p ON l.pelapor_id = p.id
               LEFT JOIN pengguna ptg ON l.petugas_id = ptg.id';
    if (!empty($lapWhere)) {
        $lapSql .= ' WHERE ' . implode(' AND ', $lapWhere);
    }
    $lapSql .= ' ORDER BY l.created_at DESC';

    $lapStmt = $pdo->prepare($lapSql);
    $lapStmt->execute($lapParams);
    $laporanList = $lapStmt->fetchAll();

    // 6. Riwayat perubahan status laporan terbaru
    $riwayatSql = 'SELECT r.id, r.laporan_id, r.status_sebelumnya, r.status_baru, r.catatan, r.created_at,
                          l.kode_laporan, l.judul AS judul_laporan,
                          u.nama_lengkap AS nama_pengubah, u.role AS role_pengubah
                   FROM riwayat_laporan r
                   INNER JOIN laporan l ON r.laporan_id = l.id
                   LEFT JOIN pengguna u ON r.diubah_oleh = u.id
                   ORDER BY r.created_at DESC, r.id DESC
                   LIMIT 15';
    $riwayatTerbaru = $pdo->query($riwayatSql)->fetchAll();
} catch (Throwable $e) {
    $dbLoadError = 'Terjadi kesalahan saat memuat data dari database db_pelaporan_fuad.';
}

$flash = flash_get();

render_dashboard_start('Dashboard Admin', $admin, 'Administrator Sarpras', '..');
?>
<?php if ($flash): ?>
  <div class="alert alert-<?= e((string) $flash['type']) ?> rounded-3 shadow-sm mb-4" role="alert">
    <?= e((string) $flash['message']) ?>
  </div>
<?php endif; ?>

<?php if ($dbLoadError !== ''): ?>
  <div class="alert alert-danger rounded-3 shadow-sm mb-4" role="alert">
    <?= e($dbLoadError) ?>
  </div>
<?php endif; ?>

<!-- Hero Admin -->
<section class="dashboard-hero-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
    <div>
      <span class="portal-role-tag d-inline-flex align-items-center gap-1 mb-2">
        <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
        <span>Panel Administrator</span>
      </span>
      <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
        Dashboard Monitoring &amp; Manajemen Sistem
      </h1>
      <p class="mb-0 small" style="color: var(--text-muted-sage);">
        Selamat datang, <strong><?= e($admin['nama_lengkap']) ?></strong>. Kelola persetujuan petugas, pantau seluruh akun terdaftar, dan awasi progres penanganan laporan kerusakan.
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2 align-self-start align-self-lg-center">
      <a href="#persetujuan-petugas" class="filter-pill-link">Persetujuan Petugas (<?= $petugasPending ?>)</a>
      <a href="#daftar-akun" class="filter-pill-link">Seluruh Akun</a>
      <a href="#monitoring-laporan" class="filter-pill-link">Monitoring Laporan (<?= $totalLaporan ?>)</a>
      <a href="#riwayat-status" class="filter-pill-link">Riwayat Status</a>
    </div>
  </div>
</section>

<!-- Ringkasan Statistik: Mahasiswa, Dosen, Petugas, dan Laporan -->
<section class="row g-3 mb-4 reveal-item" aria-label="Ringkasan statistik sistem">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="small fw-semibold text-muted">Jumlah Mahasiswa</span>
        <span class="stat-icon"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i></span>
      </div>
      <div class="stat-value"><?= $totalMahasiswa ?></div>
      <div class="small mt-1" style="color: var(--text-muted-sage);">
        Aktif: <strong><?= $mahasiswaAktif ?></strong> akun
      </div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="small fw-semibold text-muted">Jumlah Dosen</span>
        <span class="stat-icon"><i class="bi bi-person-workspace" aria-hidden="true"></i></span>
      </div>
      <div class="stat-value"><?= $totalDosen ?></div>
      <div class="small mt-1" style="color: var(--text-muted-sage);">
        Aktif: <strong><?= $dosenAktif ?></strong> akun
      </div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="small fw-semibold text-muted">Jumlah Petugas</span>
        <span class="stat-icon"><i class="bi bi-tools" aria-hidden="true"></i></span>
      </div>
      <div class="stat-value"><?= $totalPetugas ?></div>
      <div class="small mt-1" style="color: var(--text-muted-sage);">
        Aktif: <strong><?= $petugasAktif ?></strong> &bull; Pending: <strong><?= $petugasPending ?></strong>
      </div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="small fw-semibold text-muted">Jumlah Laporan</span>
        <span class="stat-icon"><i class="bi bi-clipboard2-data-fill" aria-hidden="true"></i></span>
      </div>
      <div class="stat-value"><?= $totalLaporan ?></div>
      <div class="small mt-1" style="color: var(--text-muted-sage);">
        Menunggu: <strong><?= $laporanCounts['menunggu_verifikasi'] ?></strong> &bull; Selesai: <strong><?= $laporanCounts['selesai'] ?></strong>
      </div>
    </div>
  </div>
</section>

<!-- 1. Tabel Persetujuan Pendaftaran Petugas -->
<section id="persetujuan-petugas" class="dashboard-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-3">
    <div>
      <h2 class="h5 fw-bold mb-1" style="color: var(--sage-900);">
        Persetujuan Pendaftaran Petugas
      </h2>
      <p class="small mb-0" style="color: var(--text-muted-sage);">
        Setujui atau tolak akun petugas yang mendaftar melalui Portal Petugas.
      </p>
    </div>

    <nav class="filter-pill-nav" aria-label="Filter status petugas">
      <a href="dashboard.php?filter=pending#persetujuan-petugas" class="filter-pill-link <?= $filter === 'pending' ? 'is-active' : '' ?>">
        Menunggu (<?= $petugasPending ?>)
      </a>
      <a href="dashboard.php?filter=aktif#persetujuan-petugas" class="filter-pill-link <?= $filter === 'aktif' ? 'is-active' : '' ?>">
        Aktif (<?= $petugasAktif ?>)
      </a>
      <a href="dashboard.php?filter=ditolak#persetujuan-petugas" class="filter-pill-link <?= $filter === 'ditolak' ? 'is-active' : '' ?>">
        Ditolak (<?= $petugasDitolak ?>)
      </a>
      <a href="dashboard.php?filter=semua#persetujuan-petugas" class="filter-pill-link <?= $filter === 'semua' ? 'is-active' : '' ?>">
        Semua (<?= $totalPetugas ?>)
      </a>
    </nav>
  </div>

  <?php if (empty($petugasList)): ?>
    <div class="status-notice-box">
      <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
      <span>Belum ada data pendaftar petugas pada kategori status <strong><?= e($filter) ?></strong>.</span>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sage align-middle mb-0">
        <thead>
          <tr>
            <th>Nama &amp; Identitas</th>
            <th>Unit / Kontak</th>
            <th>Tgl Daftar</th>
            <th>Status</th>
            <th style="min-width: 260px;">Tindakan Admin</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($petugasList as $ptg): ?>
            <?php
              $statusClass = 'is-' . $ptg['status_akun'];
              $statusText = $ptg['status_akun'] === 'pending'
                  ? 'Menunggu Persetujuan'
                  : ($ptg['status_akun'] === 'aktif' ? 'Aktif' : 'Ditolak');
            ?>
            <tr>
              <td>
                <div class="fw-bold" style="color: var(--sage-900);"><?= e($ptg['nama_lengkap']) ?></div>
                <div class="small text-muted">ID: <?= e($ptg['nomor_identitas']) ?></div>
              </td>
              <td>
                <div class="fw-medium"><?= e((string) ($ptg['unit_prodi'] ?? '-')) ?></div>
                <div class="small text-muted"><?= e($ptg['email']) ?> &bull; <?= e((string) ($ptg['no_hp'] ?? '-')) ?></div>
              </td>
              <td class="small text-muted">
                <?= !empty($ptg['created_at']) ? e(date('d M Y H:i', strtotime((string) $ptg['created_at']))) : '-' ?>
              </td>
              <td>
                <span class="status-pill <?= e($statusClass) ?>">
                  <?= e($statusText) ?>
                </span>
                <?php if (!empty($ptg['catatan_admin'])): ?>
                  <div class="small text-muted mt-1"><?= e((string) $ptg['catatan_admin']) ?></div>
                <?php endif; ?>
                <?php if ($ptg['status_akun'] !== 'pending' && !empty($ptg['nama_admin'])): ?>
                  <div class="small text-muted" style="font-size: 0.75rem;">
                    Oleh: <?= e((string) $ptg['nama_admin']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <form method="post" action="dashboard.php?filter=<?= e($filter) ?>" class="d-flex flex-column gap-2">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="petugas_id" value="<?= (int) $ptg['id'] ?>">
                  <input
                    type="text"
                    name="catatan_admin"
                    class="form-control form-control-sm login-form-control py-1 px-2"
                    placeholder="Catatan opsional (alasan disetujui/ditolak)"
                  >
                  <div class="d-flex flex-wrap gap-2">
                    <?php if ($ptg['status_akun'] !== 'aktif'): ?>
                      <button
                        type="submit"
                        name="action"
                        value="approve"
                        class="btn btn-sm btn-success px-3"
                      >
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Setujui
                      </button>
                    <?php endif; ?>
                    <?php if ($ptg['status_akun'] !== 'ditolak'): ?>
                      <button
                        type="submit"
                        name="action"
                        value="reject"
                        class="btn btn-sm btn-outline-danger px-3"
                      >
                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Tolak
                      </button>
                    <?php endif; ?>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 2. Seluruh Akun Terdaftar -->
<section id="daftar-akun" class="dashboard-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3">
    <div>
      <h2 class="h5 fw-bold mb-1" style="color: var(--sage-900);">
        Seluruh Akun Terdaftar
      </h2>
      <p class="small mb-0" style="color: var(--text-muted-sage);">
        Daftar lengkap akun Mahasiswa, Dosen, Petugas, dan Admin pada database (ditampilkan: <strong><?= count($allAccountsList) ?></strong> akun).
      </p>
    </div>

    <form method="get" action="dashboard.php#daftar-akun" class="d-flex flex-wrap align-items-center gap-2">
      <input type="hidden" name="filter" value="<?= e($filter) ?>">
      <input type="hidden" name="q" value="<?= e($qLaporan) ?>">
      <input type="hidden" name="kategori" value="<?= e($kategoriFilter) ?>">
      <input type="hidden" name="role_pelapor" value="<?= e($rolePelaporLaporan) ?>">
      <input type="hidden" name="status" value="<?= e($statusLaporanFilter) ?>">
      <input type="hidden" name="tanggal_dari" value="<?= e($tanggalDari) ?>">
      <input type="hidden" name="tanggal_sampai" value="<?= e($tanggalSampai) ?>">
      <select name="role_akun" class="form-select form-select-sm login-form-control" style="width: auto;" aria-label="Filter role akun">
        <option value="semua" <?= $roleAkun === 'semua' ? 'selected' : '' ?>>Semua Role</option>
        <option value="mahasiswa" <?= $roleAkun === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
        <option value="dosen" <?= $roleAkun === 'dosen' ? 'selected' : '' ?>>Dosen</option>
        <option value="petugas" <?= $roleAkun === 'petugas' ? 'selected' : '' ?>>Petugas</option>
        <option value="admin" <?= $roleAkun === 'admin' ? 'selected' : '' ?>>Admin</option>
      </select>
      <input
        type="text"
        name="cari_akun"
        value="<?= e($cariAkun) ?>"
        class="form-control form-control-sm login-form-control"
        style="width: 210px;"
        placeholder="Cari nama, NIM/NIDN, email..."
        aria-label="Cari akun"
      >
      <button type="submit" class="btn btn-sm portal-feature-btn">
        <i class="bi bi-search me-1" aria-hidden="true"></i>Filter
      </button>
      <?php if ($roleAkun !== 'semua' || $cariAkun !== ''): ?>
        <a href="dashboard.php?filter=<?= e($filter) ?>#daftar-akun" class="btn btn-sm logout-btn text-decoration-none">
          Reset
        </a>
      <?php endif; ?>
    </form>
  </div>

  <?php if (empty($allAccountsList)): ?>
    <div class="status-notice-box">
      <i class="bi bi-people" aria-hidden="true"></i>
      <span>Tidak ada akun yang cocok dengan filter pencarian.</span>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sage align-middle mb-0">
        <thead>
          <tr>
            <th>Nama Lengkap</th>
            <th>Identitas</th>
            <th>Role</th>
            <th>Prodi / Unit</th>
            <th>Kontak</th>
            <th>Status</th>
            <th>Terdaftar</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allAccountsList as $ak): ?>
            <tr>
              <td class="fw-semibold" style="color: var(--sage-900);"><?= e($ak['nama_lengkap']) ?></td>
              <td class="small"><?= e($ak['nomor_identitas']) ?></td>
              <td><span class="portal-role-tag"><?= e(ucfirst($ak['role'])) ?></span></td>
              <td class="small"><?= e((string) ($ak['unit_prodi'] ?? '-')) ?></td>
              <td class="small text-muted">
                <div><?= e($ak['email']) ?></div>
                <div><?= e((string) ($ak['no_hp'] ?? '-')) ?></div>
              </td>
              <td>
                <span class="status-pill is-<?= e($ak['status_akun']) ?>">
                  <?= e(ucfirst($ak['status_akun'])) ?>
                </span>
              </td>
              <td class="small text-muted">
                <?= !empty($ak['created_at']) ? e(date('d M Y', strtotime((string) $ak['created_at']))) : '-' ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 3. Monitoring & Pencarian Seluruh Laporan Kerusakan -->
<section id="monitoring-laporan" class="dashboard-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
    <div>
      <h2 class="h5 fw-bold mb-1" style="color: var(--sage-900);">
        Monitoring Seluruh Laporan Kerusakan
      </h2>
      <p class="small mb-0" style="color: var(--text-muted-sage);">
        Cari dan filter laporan berdasarkan kata kunci, kategori, tanggal, dan status pengerjaan.
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($allStatuses as $st): ?>
        <?php $stMeta = laporan_status_meta($st); ?>
        <span class="status-pill <?= e($stMeta['class']) ?>">
          <?= e($stMeta['label']) ?>: <?= $laporanCounts[$st] ?>
        </span>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Form Pencarian & Filter Laporan -->
  <form method="get" action="dashboard.php#monitoring-laporan" class="row g-2 align-items-end mb-4 p-3 rounded-3" style="background: var(--mint-50); border: 1px solid var(--border-sage);">
    <input type="hidden" name="filter" value="<?= e($filter) ?>">
    <input type="hidden" name="role_akun" value="<?= e($roleAkun) ?>">
    <input type="hidden" name="cari_akun" value="<?= e($cariAkun) ?>">

    <div class="col-12 col-md-4 col-lg-3">
      <label for="q" class="form-label small fw-semibold mb-1" style="color: var(--sage-800);">Cari Laporan</label>
      <input
        type="text"
        id="q"
        name="q"
        value="<?= e($qLaporan) ?>"
        class="form-control form-control-sm login-form-control"
        placeholder="Kode, judul, lokasi, pelapor..."
      >
    </div>

    <div class="col-12 col-md-4 col-lg-3">
      <label for="kategori" class="form-label small fw-semibold mb-1" style="color: var(--sage-800);">Kategori</label>
      <select id="kategori" name="kategori" class="form-select form-select-sm login-form-control">
        <option value="">Semua Kategori</option>
        <?php foreach ($kategoriOptions as $kat): ?>
          <option value="<?= e($kat) ?>" <?= $kategoriFilter === $kat ? 'selected' : '' ?>>
            <?= e($kat) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-12 col-md-4 col-lg-2">
      <label for="role_pelapor" class="form-label small fw-semibold mb-1" style="color: var(--sage-800);">Peran Pelapor</label>
      <select id="role_pelapor" name="role_pelapor" class="form-select form-select-sm login-form-control">
        <option value="">Semua (Mhs &amp; Dosen)</option>
        <option value="mahasiswa" <?= $rolePelaporLaporan === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
        <option value="dosen" <?= $rolePelaporLaporan === 'dosen' ? 'selected' : '' ?>>Dosen</option>
      </select>
    </div>

    <div class="col-12 col-md-4 col-lg-2">
      <label for="status_filter" class="form-label small fw-semibold mb-1" style="color: var(--sage-800);">Status</label>
      <select id="status_filter" name="status" class="form-select form-select-sm login-form-control">
        <option value="">Semua Status</option>
        <?php foreach ($allStatuses as $st): ?>
          <?php $optMeta = laporan_status_meta($st); ?>
          <option value="<?= e($st) ?>" <?= $statusLaporanFilter === $st ? 'selected' : '' ?>>
            <?= e($optMeta['label']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-6 col-md-4 col-lg-2">
      <label for="tanggal_dari" class="form-label small fw-semibold mb-1" style="color: var(--sage-800);">Dari Tanggal</label>
      <input
        type="date"
        id="tanggal_dari"
        name="tanggal_dari"
        value="<?= e($tanggalDari) ?>"
        class="form-control form-control-sm login-form-control"
      >
    </div>

    <div class="col-6 col-md-4 col-lg-2">
      <label for="tanggal_sampai" class="form-label small fw-semibold mb-1" style="color: var(--sage-800);">Sampai Tanggal</label>
      <input
        type="date"
        id="tanggal_sampai"
        name="tanggal_sampai"
        value="<?= e($tanggalSampai) ?>"
        class="form-control form-control-sm login-form-control"
      >
    </div>

    <div class="col-12 d-flex flex-wrap gap-2 pt-1">
      <button type="submit" class="btn btn-sm portal-feature-btn px-3">
        <i class="bi bi-funnel-fill me-1" aria-hidden="true"></i>Cari &amp; Filter Laporan
      </button>
      <?php if ($qLaporan !== '' || $kategoriFilter !== '' || $rolePelaporLaporan !== '' || $statusLaporanFilter !== '' || $tanggalDari !== '' || $tanggalSampai !== ''): ?>
        <a href="dashboard.php?filter=<?= e($filter) ?>#monitoring-laporan" class="btn btn-sm logout-btn text-decoration-none">
          <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset Filter
        </a>
      <?php endif; ?>
      <span class="small align-self-center ms-auto" style="color: var(--text-muted-sage);">
        Menampilkan <strong><?= count($laporanList) ?></strong> laporan
      </span>
    </div>
  </form>

  <?php if (empty($laporanList)): ?>
    <div class="status-notice-box">
      <i class="bi bi-clipboard2-x" aria-hidden="true"></i>
      <span>Tidak ada data laporan kerusakan yang sesuai dengan kriteria pencarian/filter.</span>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sage align-middle mb-0">
        <thead>
          <tr>
            <th>Kode &amp; Tanggal</th>
            <th>Pelapor</th>
            <th>Judul &amp; Kategori</th>
            <th>Lokasi</th>
            <th>Foto</th>
            <th>Petugas &amp; Catatan</th>
            <th>Status</th>
            <th>Detail</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($laporanList as $lap): ?>
            <?php $lapMeta = laporan_status_meta((string) $lap['status']); ?>
            <tr>
              <td>
                <div class="fw-bold" style="color: var(--sage-900);"><?= e($lap['kode_laporan']) ?></div>
                <div class="small text-muted">
                  <?= !empty($lap['created_at']) ? e(date('d M Y, H:i', strtotime((string) $lap['created_at']))) : '-' ?>
                </div>
              </td>
              <td>
                <div class="fw-semibold"><?= e($lap['nama_pelapor']) ?></div>
                <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                  <span class="portal-role-tag"><?= e(ucfirst((string) $lap['role_pelapor'])) ?></span>
                  <span class="small text-muted"><?= e($lap['identitas_pelapor']) ?></span>
                </div>
              </td>
              <td>
                <div class="fw-semibold" style="color: var(--sage-900);"><?= e($lap['judul']) ?></div>
                <div class="small text-muted"><?= e($lap['kategori']) ?></div>
              </td>
              <td class="small"><?= e($lap['lokasi']) ?></td>
              <td>
                <?php if (!empty($lap['foto'])): ?>
                  <a href="<?= e('../' . $lap['foto']) ?>" target="_blank" rel="noopener noreferrer" title="Lihat foto">
                    <img src="<?= e('../' . $lap['foto']) ?>" alt="Foto <?= e($lap['kode_laporan']) ?>" class="laporan-thumb">
                  </a>
                <?php else: ?>
                  <span class="small text-muted">-</span>
                <?php endif; ?>
              </td>
              <td class="small">
                <div class="fw-semibold">
                  <?= !empty($lap['nama_petugas_penangan']) ? e((string) $lap['nama_petugas_penangan']) : '<span class="text-muted">Belum ditugaskan</span>' ?>
                </div>
                <?php if (!empty($lap['catatan_petugas'])): ?>
                  <div class="text-muted" style="max-width: 220px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= e((string) $lap['catatan_petugas']) ?>">
                    <?= e((string) $lap['catatan_petugas']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <span class="status-pill <?= e($lapMeta['class']) ?>">
                  <?= e($lapMeta['label']) ?>
                </span>
              </td>
              <td>
                <a href="detail_laporan.php?id=<?= (int) $lap['id'] ?>" class="btn btn-sm portal-feature-btn">
                  <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Detail
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 4. Riwayat Perubahan Status Laporan Terbaru -->
<section id="riwayat-status" class="dashboard-card reveal-item">
  <div class="mb-3">
    <h2 class="h5 fw-bold mb-1" style="color: var(--sage-900);">
      Riwayat Perubahan Status Laporan Terbaru
    </h2>
    <p class="small mb-0" style="color: var(--text-muted-sage);">
      15 aktivitas perubahan status laporan terakhir yang tercatat di tabel <code>riwayat_laporan</code>.
    </p>
  </div>

  <?php if (empty($riwayatTerbaru)): ?>
    <div class="status-notice-box">
      <i class="bi bi-clock-history" aria-hidden="true"></i>
      <span>Belum ada riwayat perubahan status laporan.</span>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sage align-middle mb-0">
        <thead>
          <tr>
            <th>Waktu</th>
            <th>Kode &amp; Judul Laporan</th>
            <th>Perubahan Status</th>
            <th>Catatan</th>
            <th>Diubah Oleh</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($riwayatTerbaru as $rw): ?>
            <?php
              $newMeta = laporan_status_meta((string) $rw['status_baru']);
              $prevLabel = !empty($rw['status_sebelumnya'])
                  ? laporan_status_meta((string) $rw['status_sebelumnya'])['label']
                  : 'Pengajuan Awal';
            ?>
            <tr>
              <td class="small text-muted">
                <?= !empty($rw['created_at']) ? e(date('d M Y, H:i', strtotime((string) $rw['created_at']))) : '-' ?>
              </td>
              <td>
                <div class="fw-bold" style="color: var(--sage-900);"><?= e($rw['kode_laporan']) ?></div>
                <div class="small text-muted"><?= e($rw['judul_laporan']) ?></div>
              </td>
              <td>
                <span class="small text-muted"><?= e($prevLabel) ?></span>
                <i class="bi bi-arrow-right mx-1 text-muted" aria-hidden="true"></i>
                <span class="status-pill <?= e($newMeta['class']) ?>"><?= e($newMeta['label']) ?></span>
              </td>
              <td class="small"><?= !empty($rw['catatan']) ? e((string) $rw['catatan']) : '-' ?></td>
              <td class="small">
                <?php if (!empty($rw['nama_pengubah'])): ?>
                  <span class="fw-semibold"><?= e((string) $rw['nama_pengubah']) ?></span>
                  <span class="text-muted">(<?= e(ucfirst((string) $rw['role_pengubah'])) ?>)</span>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <a href="detail_laporan.php?id=<?= (int) $rw['laporan_id'] ?>" class="btn btn-sm portal-feature-btn">
                  Lihat
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php
render_dashboard_end('..');
