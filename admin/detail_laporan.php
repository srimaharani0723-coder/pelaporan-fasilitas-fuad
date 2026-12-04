<?php
/**
 * Detail Laporan & Riwayat Perubahan Status — Panel Administrator
 * Hanya dapat diakses oleh pengguna dengan role 'admin' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$admin = require_role(['admin'], '..');
$pdo = get_db();

$laporanId = (int) ($_GET['id'] ?? 0);
if ($laporanId <= 0) {
    flash_set('warning', 'Laporan yang diminta tidak valid.');
    header('Location: dashboard.php#monitoring-laporan');
    exit;
}

try {
    $detailStmt = $pdo->prepare(
        'SELECT l.*,
                COALESCE(p.nama_lengkap, \'Pengguna Terhapus\') AS nama_pelapor,
                COALESCE(p.nomor_identitas, \'-\') AS identitas_pelapor,
                COALESCE(p.email, \'-\') AS email_pelapor,
                p.no_hp AS hp_pelapor,
                p.unit_prodi AS unit_pelapor,
                COALESCE(p.role, \'-\') AS role_pelapor,
                ptg.nama_lengkap AS nama_petugas_penangan, ptg.nomor_identitas AS identitas_petugas
         FROM laporan l
         LEFT JOIN pengguna p ON l.pelapor_id = p.id
         LEFT JOIN pengguna ptg ON l.petugas_id = ptg.id
         WHERE l.id = :id
         LIMIT 1'
    );
    $detailStmt->execute([':id' => $laporanId]);
    $laporan = $detailStmt->fetch();

    if (!$laporan) {
        flash_set('warning', 'Data laporan tidak ditemukan.');
        header('Location: dashboard.php#monitoring-laporan');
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
    header('Location: dashboard.php#monitoring-laporan');
    exit;
}

$statusMeta = laporan_status_meta((string) $laporan['status']);

render_dashboard_start('Monitoring Detail ' . $laporan['kode_laporan'], $admin, 'Administrator Sarpras', '..');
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
        Pelapor: <strong><?= e($laporan['nama_pelapor']) ?></strong>
        (<?= e(ucfirst((string) $laporan['role_pelapor'])) ?> &bull; <?= e($laporan['identitas_pelapor']) ?>)
        &bull; <?= !empty($laporan['created_at']) ? e(date('d M Y, H:i', strtotime((string) $laporan['created_at']))) : '-' ?>
      </p>
    </div>

    <a href="dashboard.php#monitoring-laporan" class="btn btn-sm logout-btn align-self-start align-self-md-center text-decoration-none">
      <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
      Kembali ke Dashboard Admin
    </a>
  </div>
</section>

<div class="row g-4">
  <div class="col-12 col-lg-7 reveal-item">
    <section class="dashboard-card h-100">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-file-text-fill" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Detail Laporan Kerusakan</h2>
          <div class="small" style="color: var(--text-muted-sage);">Informasi lengkap laporan dan status pengerjaan</div>
        </div>
      </div>

      <dl class="row small g-2 mb-3">
        <dt class="col-sm-4 text-muted">Kode Laporan</dt>
        <dd class="col-sm-8 fw-bold mb-1"><?= e($laporan['kode_laporan']) ?></dd>

        <dt class="col-sm-4 text-muted">Kategori Kerusakan</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['kategori']) ?></dd>

        <dt class="col-sm-4 text-muted">Lokasi</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['lokasi']) ?></dd>

        <dt class="col-sm-4 text-muted">Status Pengerjaan</dt>
        <dd class="col-sm-8 mb-1">
          <span class="status-pill <?= e($statusMeta['class']) ?>"><?= e($statusMeta['label']) ?></span>
        </dd>

        <dt class="col-sm-4 text-muted">Pelapor</dt>
        <dd class="col-sm-8 mb-1">
          <div class="fw-semibold"><?= e($laporan['nama_pelapor']) ?> (<?= e($laporan['identitas_pelapor']) ?>)</div>
          <div class="text-muted">
            <?= e((string) ($laporan['unit_pelapor'] ?? '-')) ?> &bull;
            <?= e($laporan['email_pelapor']) ?> &bull;
            <?= e((string) ($laporan['hp_pelapor'] ?? '-')) ?>
          </div>
        </dd>

        <dt class="col-sm-4 text-muted">Petugas Penangan</dt>
        <dd class="col-sm-8 fw-semibold mb-1">
          <?php if (!empty($laporan['nama_petugas_penangan'])): ?>
            <?= e((string) $laporan['nama_petugas_penangan']) ?> (<?= e((string) $laporan['identitas_petugas']) ?>)
          <?php else: ?>
            Belum ditangani petugas
          <?php endif; ?>
        </dd>

        <dt class="col-sm-4 text-muted">Deskripsi Kerusakan</dt>
        <dd class="col-sm-8 mb-1" style="white-space: pre-line; line-height: 1.6;"><?= e($laporan['deskripsi']) ?></dd>

        <dt class="col-sm-4 text-muted">Catatan Petugas</dt>
        <dd class="col-sm-8 mb-0" style="white-space: pre-line;">
          <?= !empty($laporan['catatan_petugas']) ? e((string) $laporan['catatan_petugas']) : '-' ?>
        </dd>
      </dl>

      <?php if (!empty($laporan['foto'])): ?>
        <div class="pt-3 border-top" style="border-color: var(--border-sage) !important;">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="small fw-bold" style="color: var(--sage-900);">Foto Bukti Kerusakan</span>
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
          <div class="small" style="color: var(--text-muted-sage);">Urutan pembaruan dari tabel riwayat_laporan</div>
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
              $prevLabel = !empty($rw['status_sebelumnya'])
                  ? laporan_status_meta((string) $rw['status_sebelumnya'])['label']
                  : 'Pengajuan Awal';
            ?>
            <div class="timeline-item">
              <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="status-pill <?= e($newMeta['class']) ?>"><?= e($newMeta['label']) ?></span>
                <span class="small text-muted">dari <?= e($prevLabel) ?></span>
              </div>
              <?php if (!empty($rw['catatan'])): ?>
                <div class="small mb-1" style="color: var(--text-dark);"><?= e((string) $rw['catatan']) ?></div>
              <?php endif; ?>
              <div class="small text-muted" style="font-size: 0.78rem;">
                <?= !empty($rw['created_at']) ? e(date('d M Y, H:i', strtotime((string) $rw['created_at']))) : '-' ?>
                <?php if (!empty($rw['nama_pengubah'])): ?>
                  &bull; Oleh: <?= e((string) $rw['nama_pengubah']) ?> (<?= e(ucfirst((string) $rw['role_pengubah'])) ?>)
                <?php endif; ?>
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
