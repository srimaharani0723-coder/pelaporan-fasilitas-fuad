<?php
/**
 * Daftar Laporan Kerusakan Fasilitas — Portal Petugas Sarpras
 * Hanya dapat diakses oleh pengguna dengan role 'petugas' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$user = require_role(['petugas'], '..');
$petugasId = (int) $user['id'];
$pdo = get_db();

$allStatuses = laporan_all_statuses();
$allowedFilters = array_merge(['semua'], $allStatuses);
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? 'semua')));
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'semua';
}

$allowedRolePelapor = ['semua', 'mahasiswa', 'dosen'];
$rolePelaporFilter = strtolower(trim((string) ($_GET['role_pelapor'] ?? 'semua')));
if (!in_array($rolePelaporFilter, $allowedRolePelapor, true)) {
    $rolePelaporFilter = 'semua';
}

// Tangani aksi verifikasi cepat langsung dari daftar laporan
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('danger', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: laporan.php?status=' . urlencode($statusFilter) . '&role_pelapor=' . urlencode($rolePelaporFilter));
        exit;
    }

    $laporanId = (int) ($_POST['laporan_id'] ?? 0);
    $quickAction = trim((string) ($_POST['quick_action'] ?? ''));

    if ($quickAction === 'verify' && $laporanId > 0) {
        $result = update_laporan_status(
            $pdo,
            $laporanId,
            $petugasId,
            'terverifikasi',
            'Laporan telah diverifikasi oleh petugas sarpras (' . $user['nama_lengkap'] . ').'
        );

        if ($result['ok']) {
            flash_set(
                'success',
                'Laporan ' . $result['kode_laporan'] . ' berhasil diverifikasi (Status: Terverifikasi).'
            );
        } else {
            flash_set('danger', (string) ($result['error'] ?? 'Gagal memverifikasi laporan.'));
        }
    } else {
        flash_set('warning', 'Permintaan aksi tidak valid.');
    }

    header('Location: laporan.php?status=' . urlencode($statusFilter) . '&role_pelapor=' . urlencode($rolePelaporFilter));
    exit;
}

// Hitung ringkasan jumlah laporan per status
$statusCounts = array_fill_keys($allStatuses, 0);
$totalLaporan = 0;
$laporanList = [];
$dbError = '';

try {
    $countStmt = $pdo->query(
        'SELECT status, COUNT(*) AS total FROM laporan GROUP BY status'
    );
    foreach ($countStmt->fetchAll() as $row) {
        $st = (string) $row['status'];
        $cnt = (int) $row['total'];
        if (array_key_exists($st, $statusCounts)) {
            $statusCounts[$st] = $cnt;
        }
        $totalLaporan += $cnt;
    }

    $baseSql = 'SELECT l.id, l.kode_laporan, l.judul, l.kategori, l.lokasi, l.foto, l.status, l.created_at,
                       COALESCE(p.nama_lengkap, \'Pengguna Terhapus\') AS nama_pelapor,
                       COALESCE(p.nomor_identitas, \'-\') AS identitas_pelapor,
                       COALESCE(p.role, \'-\') AS role_pelapor
                FROM laporan l
                LEFT JOIN pengguna p ON l.pelapor_id = p.id';

    $whereClauses = [];
    $params = [];

    if ($statusFilter !== 'semua') {
        $whereClauses[] = 'l.status = :status';
        $params[':status'] = $statusFilter;
    }

    if ($rolePelaporFilter !== 'semua') {
        $whereClauses[] = 'p.role = :role_pelapor';
        $params[':role_pelapor'] = $rolePelaporFilter;
    }

    $querySql = $baseSql;
    if (!empty($whereClauses)) {
        $querySql .= ' WHERE ' . implode(' AND ', $whereClauses);
    }
    $querySql .= " ORDER BY FIELD(l.status, 'menunggu_verifikasi', 'terverifikasi', 'dijadwalkan', 'dikerjakan', 'selesai', 'ditolak'), l.created_at DESC";

    $stmt = $pdo->prepare($querySql);
    $stmt->execute($params);
    $laporanList = $stmt->fetchAll();
} catch (Throwable $e) {
    $dbError = 'Gagal memuat data laporan dari database db_pelaporan_fuad.';
}

$flash = flash_get();

render_dashboard_start('Daftar Laporan Masuk', $user, 'Portal Petugas Sarpras', '..');
?>

<?php if ($flash): ?>
  <div class="alert alert-<?= e((string) $flash['type']) ?> rounded-3 shadow-sm mb-4" role="alert">
    <?= e((string) $flash['message']) ?>
  </div>
<?php endif; ?>

<?php if ($dbError !== ''): ?>
  <div class="alert alert-danger rounded-3 shadow-sm mb-4" role="alert">
    <?= e($dbError) ?>
  </div>
<?php endif; ?>

<section class="dashboard-hero-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
    <div>
      <span class="portal-role-tag d-inline-flex align-items-center gap-1 mb-2">
        <i class="bi bi-inboxes-fill" aria-hidden="true"></i>
        <span>Verifikasi &amp; Pembaruan Laporan</span>
      </span>
      <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
        Daftar Laporan Kerusakan Fasilitas
      </h1>
      <p class="mb-0 small" style="color: var(--text-muted-sage);">
        Tinjau laporan masuk dari civitas FUAD, lakukan verifikasi, dan perbarui progres perbaikan fasilitas.
      </p>
    </div>

    <a href="dashboard.php" class="btn btn-sm logout-btn align-self-start align-self-md-center text-decoration-none">
      <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
      Kembali ke Dashboard
    </a>
  </div>
</section>

<!-- Filter Status ENUM -->
<section class="dashboard-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3">
    <div>
      <h2 class="h6 fw-bold mb-1" style="color: var(--sage-900);">Filter Status Laporan</h2>
      <div class="small" style="color: var(--text-muted-sage);">
        Total seluruh laporan tercatat: <strong><?= $totalLaporan ?></strong>
      </div>
    </div>

    <nav class="filter-pill-nav" aria-label="Filter status laporan">
      <a href="laporan.php?status=semua&amp;role_pelapor=<?= e($rolePelaporFilter) ?>" class="filter-pill-link <?= $statusFilter === 'semua' ? 'is-active' : '' ?>">
        Semua (<?= $totalLaporan ?>)
      </a>
      <?php foreach ($allStatuses as $st): ?>
        <?php $meta = laporan_status_meta($st); ?>
        <a href="laporan.php?status=<?= e($st) ?>&amp;role_pelapor=<?= e($rolePelaporFilter) ?>" class="filter-pill-link <?= $statusFilter === $st ? 'is-active' : '' ?>">
          <?= e($meta['label']) ?> (<?= $statusCounts[$st] ?>)
        </a>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <span class="small fw-semibold" style="color: var(--sage-800);">Peran Pelapor:</span>
    <a href="laporan.php?status=<?= e($statusFilter) ?>&amp;role_pelapor=semua" class="filter-pill-link <?= $rolePelaporFilter === 'semua' ? 'is-active' : '' ?>">
      Semua (Mahasiswa &amp; Dosen)
    </a>
    <a href="laporan.php?status=<?= e($statusFilter) ?>&amp;role_pelapor=mahasiswa" class="filter-pill-link <?= $rolePelaporFilter === 'mahasiswa' ? 'is-active' : '' ?>">
      Mahasiswa
    </a>
    <a href="laporan.php?status=<?= e($statusFilter) ?>&amp;role_pelapor=dosen" class="filter-pill-link <?= $rolePelaporFilter === 'dosen' ? 'is-active' : '' ?>">
      Dosen
    </a>
  </div>

  <?php if (empty($laporanList)): ?>
    <div class="status-notice-box">
      <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
      <span>
        Belum ada laporan kerusakan pada kategori status
        <strong><?= e($statusFilter === 'semua' ? 'Semua' : laporan_status_meta($statusFilter)['label']) ?></strong>.
      </span>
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
            <th>Status</th>
            <th style="min-width: 195px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($laporanList as $lap): ?>
            <?php $meta = laporan_status_meta((string) $lap['status']); ?>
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
                <div class="small text-muted">
                  <i class="bi bi-tag me-1" aria-hidden="true"></i><?= e($lap['kategori']) ?>
                </div>
              </td>
              <td class="small">
                <i class="bi bi-geo-alt me-1 text-muted" aria-hidden="true"></i><?= e($lap['lokasi']) ?>
              </td>
              <td>
                <?php if (!empty($lap['foto'])): ?>
                  <a href="<?= e('../' . $lap['foto']) ?>" target="_blank" rel="noopener noreferrer" title="Lihat foto ukuran penuh">
                    <img
                      src="<?= e('../' . $lap['foto']) ?>"
                      alt="Foto <?= e($lap['kode_laporan']) ?>"
                      class="laporan-thumb"
                    >
                  </a>
                <?php else: ?>
                  <span class="small text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="status-pill <?= e($meta['class']) ?>">
                  <?= e($meta['label']) ?>
                </span>
              </td>
              <td>
                <div class="d-flex flex-wrap gap-2">
                  <a
                    href="detail_laporan.php?id=<?= (int) $lap['id'] ?>"
                    class="btn btn-sm portal-feature-btn"
                  >
                    <i class="bi bi-eye me-1" aria-hidden="true"></i>Detail
                  </a>

                  <?php if ($lap['status'] === 'menunggu_verifikasi'): ?>
                    <form method="post" action="laporan.php?status=<?= e($statusFilter) ?>&amp;role_pelapor=<?= e($rolePelaporFilter) ?>" class="m-0">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="laporan_id" value="<?= (int) $lap['id'] ?>">
                      <button
                        type="submit"
                        name="quick_action"
                        value="verify"
                        class="btn btn-sm btn-success"
                        title="Verifikasi laporan ini sekarang"
                      >
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Verifikasi
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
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
