<?php
/**
 * Detail Laporan, Verifikasi, & Pembaruan Status Perbaikan — Portal Petugas Sarpras
 * Hanya dapat diakses oleh pengguna dengan role 'petugas' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$user = require_role(['petugas'], '..');
$petugasId = (int) $user['id'];
$pdo = get_db();

$laporanId = (int) ($_GET['id'] ?? $_POST['laporan_id'] ?? 0);
if ($laporanId <= 0) {
    flash_set('warning', 'Laporan yang diminta tidak valid.');
    header('Location: laporan.php');
    exit;
}

// Proses verifikasi atau pembaruan status laporan
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('danger', 'Token keamanan formulir tidak valid. Silakan coba lagi.');
        header('Location: detail_laporan.php?id=' . $laporanId);
        exit;
    }

    $actionType = trim((string) ($_POST['action_type'] ?? ''));
    $catatan = trim((string) ($_POST['catatan_petugas'] ?? ''));
    $targetStatus = '';

    if ($actionType === 'verify') {
        $targetStatus = 'terverifikasi';
        if ($catatan === '') {
            $catatan = 'Laporan telah diverifikasi oleh petugas sarpras (' . $user['nama_lengkap'] . ').';
        }
    } elseif ($actionType === 'reject') {
        $targetStatus = 'ditolak';
        if ($catatan === '') {
            flash_set('warning', 'Mohon isi catatan alasan penolakan laporan terlebih dahulu.');
            header('Location: detail_laporan.php?id=' . $laporanId);
            exit;
        }
    } elseif ($actionType === 'update_status') {
        $targetStatus = trim((string) ($_POST['status'] ?? ''));
    }

    if (!in_array($targetStatus, laporan_all_statuses(), true)) {
        flash_set('warning', 'Pilihan status laporan tidak valid.');
        header('Location: detail_laporan.php?id=' . $laporanId);
        exit;
    }

    $result = update_laporan_status($pdo, $laporanId, $petugasId, $targetStatus, $catatan);
    if ($result['ok']) {
        $meta = laporan_status_meta($targetStatus);
        flash_set(
            'success',
            'Status laporan ' . $result['kode_laporan'] . ' berhasil diperbarui menjadi "' . $meta['label'] . '" dan tercatat di riwayat.'
        );
    } else {
        flash_set('danger', (string) ($result['error'] ?? 'Gagal memperbarui status laporan.'));
    }

    header('Location: detail_laporan.php?id=' . $laporanId);
    exit;
}

// Ambil detail laporan + identitas pelapor + petugas penangan
$detailStmt = $pdo->prepare(
    'SELECT l.*,
            COALESCE(p.nama_lengkap, \'Pengguna Terhapus\') AS nama_pelapor,
            COALESCE(p.nomor_identitas, \'-\') AS identitas_pelapor,
            COALESCE(p.email, \'-\') AS email_pelapor,
            p.no_hp AS hp_pelapor,
            p.unit_prodi AS unit_pelapor,
            COALESCE(p.role, \'-\') AS role_pelapor,
            ptg.nama_lengkap AS nama_petugas_penangan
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
    header('Location: laporan.php');
    exit;
}

// Ambil riwayat perubahan status dari tabel riwayat_laporan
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

$statusMeta = laporan_status_meta((string) $laporan['status']);
$allStatuses = laporan_all_statuses();
$flash = flash_get();

render_dashboard_start('Detail Laporan ' . $laporan['kode_laporan'], $user, 'Portal Petugas Sarpras', '..');
?>

<?php if ($flash): ?>
  <div class="alert alert-<?= e((string) $flash['type']) ?> rounded-3 shadow-sm mb-4" role="alert">
    <?= e((string) $flash['message']) ?>
  </div>
<?php endif; ?>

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
        Dilaporkan oleh <strong><?= e($laporan['nama_pelapor']) ?></strong>
        (<?= e(ucfirst((string) $laporan['role_pelapor'])) ?> &bull; <?= e($laporan['identitas_pelapor']) ?>)
        pada <?= !empty($laporan['created_at']) ? e(date('d M Y, H:i', strtotime((string) $laporan['created_at']))) : '-' ?>
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
      <a href="laporan.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        Daftar Laporan
      </a>
      <a href="dashboard.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-house me-1" aria-hidden="true"></i>
        Dashboard
      </a>
    </div>
  </div>
</section>

<div class="row g-4">
  <!-- Kolom Kiri: Detail Kerusakan & Foto -->
  <div class="col-12 col-lg-7 reveal-item">
    <section class="dashboard-card mb-4">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Informasi Kerusakan Fasilitas</h2>
          <div class="small" style="color: var(--text-muted-sage);">Detail lengkap laporan dari pelapor</div>
        </div>
      </div>

      <dl class="row small g-2 mb-3">
        <dt class="col-sm-4 text-muted">Kode Laporan</dt>
        <dd class="col-sm-8 fw-bold mb-1"><?= e($laporan['kode_laporan']) ?></dd>

        <dt class="col-sm-4 text-muted">Kategori Kerusakan</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['kategori']) ?></dd>

        <dt class="col-sm-4 text-muted">Lokasi</dt>
        <dd class="col-sm-8 fw-semibold mb-1"><?= e($laporan['lokasi']) ?></dd>

        <dt class="col-sm-4 text-muted">Status Saat Ini</dt>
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
          <?= !empty($laporan['nama_petugas_penangan']) ? e((string) $laporan['nama_petugas_penangan']) : 'Belum ditugaskan' ?>
        </dd>

        <dt class="col-sm-4 text-muted">Deskripsi Kerusakan</dt>
        <dd class="col-sm-8 mb-1" style="white-space: pre-line; line-height: 1.6;"><?= e($laporan['deskripsi']) ?></dd>

        <dt class="col-sm-4 text-muted">Catatan Petugas Terakhir</dt>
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

    <!-- Riwayat Perubahan Status -->
    <section class="dashboard-card">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Riwayat Perubahan Status</h2>
          <div class="small" style="color: var(--text-muted-sage);">Log resmi dari tabel riwayat_laporan</div>
        </div>
      </div>

      <?php if (empty($riwayatList)): ?>
        <div class="status-notice-box">
          <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
          <span>Belum ada catatan riwayat perubahan status.</span>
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

  <!-- Kolom Kanan: Verifikasi & Pembaruan Status -->
  <div class="col-12 col-lg-5 reveal-item">
    <?php if ($laporan['status'] === 'menunggu_verifikasi'): ?>
      <section class="dashboard-card mb-4">
        <div class="d-flex align-items-center gap-2 mb-3">
          <div class="stat-icon">
            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
          </div>
          <div>
            <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Verifikasi Laporan Masuk</h2>
            <div class="small" style="color: var(--text-muted-sage);">Tentukan validitas laporan sebelum penjadwalan perbaikan</div>
          </div>
        </div>

        <form method="post" action="detail_laporan.php?id=<?= $laporanId ?>">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="laporan_id" value="<?= $laporanId ?>">

          <div class="mb-3">
            <label for="catatan_verifikasi" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Catatan Verifikasi / Alasan Penolakan
            </label>
            <textarea
              id="catatan_verifikasi"
              name="catatan_petugas"
              rows="3"
              class="form-control login-form-control"
              placeholder="Opsional untuk verifikasi; wajib diisi jika laporan ditolak..."
            ></textarea>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <button type="submit" name="action_type" value="verify" class="btn btn-success flex-grow-1 fw-semibold">
              <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Verifikasi Laporan
            </button>
            <button type="submit" name="action_type" value="reject" class="btn btn-outline-danger flex-grow-1 fw-semibold">
              <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Tolak Laporan
            </button>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <section class="dashboard-card">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Pembaruan Status Perbaikan</h2>
          <div class="small" style="color: var(--text-muted-sage);">Perbarui status pengerjaan dan catatan teknis petugas</div>
        </div>
      </div>

      <form method="post" action="detail_laporan.php?id=<?= $laporanId ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="laporan_id" value="<?= $laporanId ?>">
        <input type="hidden" name="action_type" value="update_status">

        <div class="mb-3">
          <label for="status" class="form-label small fw-semibold" style="color: var(--sage-800);">
            Status Laporan (ENUM Database) <span class="text-danger">*</span>
          </label>
          <select id="status" name="status" class="form-select login-form-control" required>
            <?php foreach ($allStatuses as $st): ?>
              <?php $optMeta = laporan_status_meta($st); ?>
              <option value="<?= e($st) ?>" <?= $laporan['status'] === $st ? 'selected' : '' ?>>
                <?= e($optMeta['label']) ?> (<?= e($st) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-4">
          <label for="catatan_perbaikan" class="form-label small fw-semibold" style="color: var(--sage-800);">
            Catatan Perbaikan Petugas
          </label>
          <textarea
            id="catatan_perbaikan"
            name="catatan_petugas"
            rows="4"
            class="form-control login-form-control"
            placeholder="Tuliskan jadwal penanganan, tindakan perbaikan, komponen yang diganti, atau keterangan selesai..."
          ><?= e((string) ($laporan['catatan_petugas'] ?? '')) ?></textarea>
        </div>

        <button type="submit" class="portal-btn">
          <span>Simpan Perubahan Status</span>
          <i class="bi bi-save2-fill" aria-hidden="true"></i>
        </button>
      </form>
    </section>
  </div>
</div>

<?php
render_dashboard_end('..');
