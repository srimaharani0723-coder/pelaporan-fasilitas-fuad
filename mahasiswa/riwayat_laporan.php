<?php
/**
 * Halaman Pantau Status Perbaikan (Riwayat Laporan Saya) — Portal Mahasiswa
 * Menampilkan seluruh laporan kerusakan yang dibuat oleh mahasiswa yang sedang login.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$user = require_role(['mahasiswa'], '..');
$pelaporId = (int) $user['id'];
$pdo = get_db();

$allStatuses = laporan_all_statuses();
$allowedFilters = array_merge(['semua'], $allStatuses);
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? 'semua')));
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'semua';
}

$statusCounts = array_fill_keys($allStatuses, 0);
$totalLaporan = 0;
$laporanList = [];
$dbError = '';

try {
    // Hitung jumlah laporan milik mahasiswa yang sedang login per status
    $countStmt = $pdo->prepare(
        'SELECT status, COUNT(*) AS total
         FROM laporan
         WHERE pelapor_id = :pelapor_id
         GROUP BY status'
    );
    $countStmt->execute([':pelapor_id' => $pelaporId]);
    foreach ($countStmt->fetchAll() as $row) {
        $st = (string) $row['status'];
        $cnt = (int) $row['total'];
        if (array_key_exists($st, $statusCounts)) {
            $statusCounts[$st] = $cnt;
        }
        $totalLaporan += $cnt;
    }

    $baseSql = 'SELECT l.id, l.kode_laporan, l.judul, l.kategori, l.lokasi, l.foto, l.status, l.catatan_petugas, l.created_at,
                       ptg.nama_lengkap AS nama_petugas_penangan
                FROM laporan l
                LEFT JOIN pengguna ptg ON l.petugas_id = ptg.id
                WHERE l.pelapor_id = :pelapor_id';

    if ($statusFilter === 'semua') {
        $listStmt = $pdo->prepare($baseSql . ' ORDER BY l.created_at DESC, l.id DESC');
        $listStmt->execute([':pelapor_id' => $pelaporId]);
    } else {
        $listStmt = $pdo->prepare($baseSql . ' AND l.status = :status ORDER BY l.created_at DESC, l.id DESC');
        $listStmt->execute([
            ':pelapor_id' => $pelaporId,
            ':status'     => $statusFilter,
        ]);
    }
    $laporanList = $listStmt->fetchAll();
} catch (Throwable $e) {
    $dbError = 'Gagal memuat riwayat laporan Anda dari database db_pelaporan_fuad.';
}

$flash = flash_get();

render_dashboard_start('Pantau Status Perbaikan', $user, 'Portal Mahasiswa', '..');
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
        <i class="bi bi-clock-history" aria-hidden="true"></i>
        <span>Pantau Status Perbaikan</span>
      </span>
      <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
        Riwayat Laporan Kerusakan Saya
      </h1>
      <p class="mb-0 small" style="color: var(--text-muted-sage);">
        Pantau status verifikasi, catatan petugas, hingga penyelesaian laporan atas nama <strong><?= e($user['nama_lengkap']) ?></strong> (<?= e($user['nomor_identitas']) ?>).
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
      <a href="buat_laporan.php" class="btn btn-sm portal-feature-btn text-decoration-none">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
        Ajukan Laporan Baru
      </a>
      <a href="dashboard.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        Dashboard
      </a>
    </div>
  </div>
</section>

<section class="dashboard-card reveal-item">
  <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3">
    <div>
      <h2 class="h6 fw-bold mb-1" style="color: var(--sage-900);">Daftar Laporan Kerusakan Anda</h2>
      <div class="small" style="color: var(--text-muted-sage);">
        Total laporan yang Anda ajukan: <strong><?= $totalLaporan ?></strong>
      </div>
    </div>

    <nav class="filter-pill-nav" aria-label="Filter status laporan mahasiswa">
      <a href="riwayat_laporan.php?status=semua" class="filter-pill-link <?= $statusFilter === 'semua' ? 'is-active' : '' ?>">
        Semua (<?= $totalLaporan ?>)
      </a>
      <?php foreach ($allStatuses as $st): ?>
        <?php $meta = laporan_status_meta($st); ?>
        <a href="riwayat_laporan.php?status=<?= e($st) ?>" class="filter-pill-link <?= $statusFilter === $st ? 'is-active' : '' ?>">
          <?= e($meta['label']) ?> (<?= $statusCounts[$st] ?>)
        </a>
      <?php endforeach; ?>
    </nav>
  </div>

  <?php if (empty($laporanList)): ?>
    <div class="status-notice-box">
      <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
      <span>
        Belum ada laporan kerusakan pada kategori status ini.
        <a href="buat_laporan.php" class="fw-bold text-decoration-none ms-1" style="color: var(--sage-800);">Ajukan laporan sekarang</a>.
      </span>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sage align-middle mb-0">
        <thead>
          <tr>
            <th>Kode Laporan</th>
            <th>Judul &amp; Lokasi</th>
            <th>Kategori</th>
            <th>Tanggal Pengajuan</th>
            <th>Status</th>
            <th>Catatan Petugas</th>
            <th>Foto</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($laporanList as $lap): ?>
            <?php $meta = laporan_status_meta((string) $lap['status']); ?>
            <tr>
              <td>
                <div class="fw-bold" style="color: var(--sage-900);"><?= e($lap['kode_laporan']) ?></div>
                <?php if (!empty($lap['nama_petugas_penangan'])): ?>
                  <div class="small text-muted">Petugas: <?= e((string) $lap['nama_petugas_penangan']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div class="fw-semibold" style="color: var(--sage-900);"><?= e($lap['judul']) ?></div>
                <div class="small text-muted">
                  <i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e($lap['lokasi']) ?>
                </div>
              </td>
              <td class="small"><?= e($lap['kategori']) ?></td>
              <td class="small text-muted">
                <?= !empty($lap['created_at']) ? e(date('d M Y, H:i', strtotime((string) $lap['created_at']))) : '-' ?>
              </td>
              <td>
                <span class="status-pill <?= e($meta['class']) ?>">
                  <?= e($meta['label']) ?>
                </span>
              </td>
              <td class="small" style="max-width: 240px;">
                <?php if (!empty($lap['catatan_petugas'])): ?>
                  <span style="color: var(--text-dark); white-space: pre-line;"><?= e((string) $lap['catatan_petugas']) ?></span>
                <?php else: ?>
                  <span class="text-muted">Belum ada catatan petugas</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($lap['foto'])): ?>
                  <a href="<?= e('../' . $lap['foto']) ?>" target="_blank" rel="noopener noreferrer" title="Lihat foto ukuran penuh">
                    <img src="<?= e('../' . $lap['foto']) ?>" alt="Foto <?= e($lap['kode_laporan']) ?>" class="laporan-thumb">
                  </a>
                <?php else: ?>
                  <span class="small text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <a href="detail_laporan.php?id=<?= (int) $lap['id'] ?>" class="btn btn-sm portal-feature-btn">
                  <i class="bi bi-eye me-1" aria-hidden="true"></i>Detail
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
