<?php
/**
 * Detail Laporan & Riwayat Perubahan Status — Portal Mahasiswa (Read-Only)
 * Mahasiswa hanya dapat melihat laporan miliknya sendiri dan tidak dapat mengubah status.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$user = require_role(['mahasiswa'], '..');
$pelaporId = (int) $user['id'];
$pdo = get_db();

$laporanId = (int) ($_GET['id'] ?? 0);
if ($laporanId <= 0) {
    flash_set('warning', 'Laporan yang diminta tidak valid.');
    header('Location: riwayat_laporan.php');
    exit;
}

$laporan = null;
$riwayatList = [];

try {
    // Pastikan hanya laporan milik mahasiswa yang sedang login yang dapat dibuka
    $detailStmt = $pdo->prepare(
        'SELECT l.*,
                ptg.nama_lengkap AS nama_petugas_penangan
         FROM laporan l
         LEFT JOIN pengguna ptg ON l.petugas_id = ptg.id
         WHERE l.id = :id
           AND l.pelapor_id = :pelapor_id
         LIMIT 1'
    );
    $detailStmt->execute([
        ':id'         => $laporanId,
        ':pelapor_id' => $pelaporId,
    ]);
    $laporan = $detailStmt->fetch();

    if (!$laporan) {
        flash_set('warning', 'Laporan tidak ditemukan atau Anda tidak memiliki akses untuk melihat laporan tersebut.');
        header('Location: riwayat_laporan.php');
        exit;
    }

    $riwayatStmt = $pdo->prepare(
        'SELECT r.id, r.status_sebelumnya, r.status_baru, r.catatan, r.created_at,
                u.nama_lengkap AS nama_pengubah, u.role AS role_pengubah
         FROM riwayat_laporan r
         LEFT JOIN pengguna u ON r.diubah_oleh = u.id
         WHERE r.laporan_id = :laporan_id
         ORDER BY r.created_at DESC, r.id DESC'
    );
    $riwayatStmt->execute([':laporan_id' => $laporanId]);
    $riwayatList = $riwayatStmt->fetchAll();
} catch (Throwable $e) {
    flash_set('danger', 'Gagal memuat detail laporan dari database.');
    header('Location: riwayat_laporan.php');
    exit;
}

$statusMeta = laporan_status_meta((string) $laporan['status']);

render_dashboard_start('Detail Laporan ' . $laporan['kode_laporan'], $user, 'Portal Mahasiswa', '..');
?>

<section class="dashboard-hero-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
    <div>
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <span class="portal-role-tag">
          <i class="bi bi-hash me-1" aria-hidden="true"></i><?= e($laporan['kode_laporan']) ?>
        </span>
        <span class="status-pill <?= e($statusMeta['class']) ?>">
          <?= e($statusMeta['label']) ?>
        </span>
      </div>
      <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
        <?= e($laporan['judul']) ?>
      </h1>
      <p class="mb-0 small" style="color: var(--text-muted-sage);">
        Diajukan pada <?= !empty($laporan['created_at']) ? e(date('d M Y, H:i', strtotime((string) $laporan['created_at']))) : '-' ?>
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
      <a href="riwayat_laporan.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        Kembali ke Riwayat
      </a>
      <a href="dashboard.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-house me-1" aria-hidden="true"></i>
        Dashboard
      </a>
    </div>
  </div>
</section>

<div class="row g-4">
  <div class="col-12 col-lg-7 reveal-item">
    <section class="dashboard-card h-100">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Detail Laporan Kerusakan</h2>
          <div class="small" style="color: var(--text-muted-sage);">Informasi lengkap laporan yang Anda ajukan</div>
        </div>
      </div>

      <dl class="row small g-2 mb-3">
        <dt class="col-sm-4 text-muted">Kode Laporan</dt>
        <dd class="col-sm-8 fw-bold mb-1"><?= e($laporan['kode_laporan']) ?></dd>

        <dt class="col-sm-4 text-muted">Judul Laporan</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['judul']) ?></dd>

        <dt class="col-sm-4 text-muted">Kategori Kerusakan</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['kategori']) ?></dd>

        <dt class="col-sm-4 text-muted">Lokasi</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['lokasi']) ?></dd>

        <dt class="col-sm-4 text-muted">Tanggal Pengajuan</dt>
        <dd class="col-sm-8 mb-1">
          <?= !empty($laporan['created_at']) ? e(date('d M Y, H:i', strtotime((string) $laporan['created_at']))) : '-' ?>
        </dd>

        <dt class="col-sm-4 text-muted">Status Saat Ini</dt>
        <dd class="col-sm-8 mb-1">
          <span class="status-pill <?= e($statusMeta['class']) ?>"><?= e($statusMeta['label']) ?></span>
        </dd>

        <dt class="col-sm-4 text-muted">Petugas Penangan</dt>
        <dd class="col-sm-8 fw-semibold mb-1">
          <?= !empty($laporan['nama_petugas_penangan']) ? e((string) $laporan['nama_petugas_penangan']) : 'Belum ditugaskan' ?>
        </dd>

        <dt class="col-sm-4 text-muted">Deskripsi Kerusakan</dt>
        <dd class="col-sm-8 mb-1" style="white-space: pre-line; line-height: 1.6;"><?= e($laporan['deskripsi']) ?></dd>

        <dt class="col-sm-4 text-muted">Catatan Petugas</dt>
        <dd class="col-sm-8 mb-0" style="white-space: pre-line;">
          <?= !empty($laporan['catatan_petugas']) ? e((string) $laporan['catatan_petugas']) : 'Belum ada catatan petugas' ?>
        </dd>
      </dl>

      <?php if (!empty($laporan['foto'])): ?>
        <div class="pt-3 border-top" style="border-color: var(--border-sage) !important;">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="small fw-bold" style="color: var(--sage-900);">Foto Kerusakan</span>
            <a href="<?= e('../' . $laporan['foto']) ?>" target="_blank" rel="noopener noreferrer" class="small fw-semibold text-decoration-none" style="color: var(--sage-700);">
              <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Buka Gambar Penuh
            </a>
          </div>
          <img
            src="<?= e('../' . $laporan['foto']) ?>"
            alt="Foto Kerusakan <?= e($laporan['kode_laporan']) ?>"
            class="laporan-detail-photo"
          >
        </div>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-12 col-lg-5 reveal-item">
    <section class="dashboard-card h-100">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Riwayat Perubahan Status</h2>
          <div class="small" style="color: var(--text-muted-sage);">Log status sebelumnya, status terbaru, catatan, dan petugas</div>
        </div>
      </div>

      <?php if (empty($riwayatList)): ?>
        <div class="status-notice-box">
          <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
          <span>Belum ada riwayat perubahan status untuk laporan ini.</span>
        </div>
      <?php else: ?>
        <div class="timeline-list">
          <?php foreach ($riwayatList as $rw): ?>
            <?php
              $newMeta = laporan_status_meta((string) $rw['status_baru']);
              $prevMeta = !empty($rw['status_sebelumnya'])
                  ? laporan_status_meta((string) $rw['status_sebelumnya'])
                  : null;
            ?>
            <div class="timeline-item">
              <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <?php if ($prevMeta !== null): ?>
                  <span class="status-pill <?= e($prevMeta['class']) ?>"><?= e($prevMeta['label']) ?></span>
                <?php else: ?>
                  <span class="small text-muted fw-semibold">Pengajuan Awal</span>
                <?php endif; ?>
                <i class="bi bi-arrow-right small text-muted" aria-hidden="true"></i>
                <span class="status-pill <?= e($newMeta['class']) ?>"><?= e($newMeta['label']) ?></span>
              </div>

              <div class="small mb-1" style="color: var(--text-dark); white-space: pre-line;">
                <strong>Catatan:</strong>
                <?= !empty($rw['catatan']) ? e((string) $rw['catatan']) : '-' ?>
              </div>

              <div class="small text-muted" style="font-size: 0.78rem;">
                <div>
                  <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>
                  <?= !empty($rw['created_at']) ? e(date('d M Y, H:i', strtotime((string) $rw['created_at']))) : '-' ?>
                </div>
                <div>
                  <i class="bi bi-person-check me-1" aria-hidden="true"></i>
                  Petugas / Pengubah:
                  <?php if (!empty($rw['nama_pengubah'])): ?>
                    <?= e((string) $rw['nama_pengubah']) ?> (<?= e(ucfirst((string) $rw['role_pengubah'])) ?>)
                  <?php else: ?>
                    Sistem
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php
render_dashboard_end('..');
