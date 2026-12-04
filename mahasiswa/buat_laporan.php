<?php
/**
 * Halaman Pengajuan Laporan Kerusakan Fasilitas — Portal Mahasiswa
 * Hanya dapat diakses oleh akun mahasiswa yang login dan berstatus aktif.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$user = require_role(['mahasiswa'], '..');
$pelaporId = (int) $user['id'];
$kategoriOptions = laporan_kategori_options();

$formData = [
    'judul'     => '',
    'kategori'  => '',
    'lokasi'    => '',
    'deskripsi' => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash_set('danger', 'Ukuran foto atau data yang diunggah terlalu besar dan melebihi batas server. Gunakan foto maksimal 2 MB.');
    } else {
    $formData['judul']     = trim((string) ($_POST['judul'] ?? ''));
    $formData['kategori']  = trim((string) ($_POST['kategori'] ?? ''));
    $formData['lokasi']    = trim((string) ($_POST['lokasi'] ?? ''));
    $formData['deskripsi'] = trim((string) ($_POST['deskripsi'] ?? ''));

    $errors = [];

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan formulir tidak valid atau kedaluwarsa. Silakan coba lagi.';
    }

    if (mb_strlen($formData['judul']) < 5 || mb_strlen($formData['judul']) > 150) {
        $errors[] = 'Judul laporan harus diisi antara 5 hingga 150 karakter.';
    }

    if (!in_array($formData['kategori'], $kategoriOptions, true)) {
        $errors[] = 'Silakan pilih kategori kerusakan yang tersedia.';
    }

    if (mb_strlen($formData['lokasi']) < 3 || mb_strlen($formData['lokasi']) > 200) {
        $errors[] = 'Lokasi kerusakan harus diisi antara 3 hingga 200 karakter.';
    }

    if (mb_strlen($formData['deskripsi']) < 5 || mb_strlen($formData['deskripsi']) > 2000) {
        $errors[] = 'Deskripsi kerusakan harus diisi minimal 5 karakter (maksimal 2000 karakter).';
    }

    $uploadedFilename = null;
    $uploadDir = __DIR__ . '/../uploads/laporan';

    if (empty($errors)) {
        $uploadResult = validate_and_save_laporan_foto($_FILES['foto'] ?? [], $uploadDir);
        if (!$uploadResult['ok']) {
            $errors[] = (string) $uploadResult['error'];
        } else {
            $uploadedFilename = (string) $uploadResult['filename'];
        }
    }

    if (empty($errors) && $uploadedFilename !== null) {
        $pdo = get_db();
        $savedRelativePath = 'uploads/laporan/' . $uploadedFilename;

        try {
            $pdo->beginTransaction();

            $kodeLaporan = generate_kode_laporan($pdo);

            $insertLaporan = $pdo->prepare(
                'INSERT INTO laporan (
                    kode_laporan, pelapor_id, judul, kategori, lokasi, deskripsi, foto, status
                ) VALUES (
                    :kode_laporan, :pelapor_id, :judul, :kategori, :lokasi, :deskripsi, :foto, :status
                )'
            );
            $insertLaporan->execute([
                ':kode_laporan' => $kodeLaporan,
                ':pelapor_id'   => $pelaporId,
                ':judul'        => $formData['judul'],
                ':kategori'     => $formData['kategori'],
                ':lokasi'       => $formData['lokasi'],
                ':deskripsi'    => $formData['deskripsi'],
                ':foto'         => $savedRelativePath,
                ':status'       => LAPORAN_STATUS_INITIAL,
            ]);

            $laporanId = (int) $pdo->lastInsertId();

            $insertRiwayat = $pdo->prepare(
                'INSERT INTO riwayat_laporan (
                    laporan_id, status_sebelumnya, status_baru, catatan, diubah_oleh
                ) VALUES (
                    :laporan_id, :status_sebelumnya, :status_baru, :catatan, :diubah_oleh
                )'
            );
            $insertRiwayat->execute([
                ':laporan_id'        => $laporanId,
                ':status_sebelumnya' => null,
                ':status_baru'       => LAPORAN_STATUS_INITIAL,
                ':catatan'           => 'Laporan kerusakan diajukan oleh mahasiswa.',
                ':diubah_oleh'       => $pelaporId,
            ]);

            $pdo->commit();

            flash_set(
                'success',
                'Laporan kerusakan berhasil dikirim dengan kode ' . $kodeLaporan . ' (Status: Menunggu Verifikasi).'
            );
            header('Location: dashboard.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $savedFullPath = $uploadDir . DIRECTORY_SEPARATOR . $uploadedFilename;
            if (is_file($savedFullPath)) {
                @unlink($savedFullPath);
            }
            flash_set('danger', 'Gagal menyimpan laporan kerusakan ke database. Silakan coba kembali.');
        }
    } else {
        flash_set('danger', implode(' ', $errors));
    }
    }
}

// Ambil 5 laporan terbaru milik mahasiswa yang sedang login
$recentReports = [];
try {
    $pdo = get_db();
    $listStmt = $pdo->prepare(
        'SELECT id, kode_laporan, judul, kategori, lokasi, foto, status, created_at
         FROM laporan
         WHERE pelapor_id = :pelapor_id
         ORDER BY created_at DESC
         LIMIT 5'
    );
    $listStmt->execute([':pelapor_id' => $pelaporId]);
    $recentReports = $listStmt->fetchAll();
} catch (Throwable $e) {
    $recentReports = [];
}

$flash = flash_get();

render_dashboard_start('Ajukan Laporan Kerusakan', $user, 'Portal Mahasiswa', '..');
?>

<?php if ($flash): ?>
  <div class="alert alert-<?= e((string) $flash['type']) ?> rounded-3 shadow-sm mb-4" role="alert">
    <?= e((string) $flash['message']) ?>
  </div>
<?php endif; ?>

<section class="dashboard-hero-card mb-4 reveal-item">
  <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
    <div>
      <span class="portal-role-tag d-inline-flex align-items-center gap-1 mb-2">
        <i class="bi bi-megaphone-fill" aria-hidden="true"></i>
        <span>Pengajuan Laporan Fasilitas</span>
      </span>
      <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
        Ajukan Laporan Kerusakan Fasilitas
      </h1>
      <p class="mb-0 small" style="color: var(--text-muted-sage);">
        Pelapor tercatat otomatis atas nama <strong><?= e($user['nama_lengkap']) ?></strong> (<?= e($user['nomor_identitas']) ?>).
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
      <a href="riwayat_laporan.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
        Pantau Status Perbaikan
      </a>
      <a href="dashboard.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        Kembali ke Dashboard
      </a>
    </div>
  </div>
</section>

<div class="row g-4">
  <div class="col-12 col-lg-7 reveal-item">
    <section class="dashboard-card">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-file-earmark-plus-fill" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Formulir Laporan Kerusakan</h2>
          <div class="small" style="color: var(--text-muted-sage);">Lengkapi seluruh detail kerusakan dan foto bukti</div>
        </div>
      </div>

      <form method="post" action="buat_laporan.php" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="mb-3">
          <label for="judul" class="form-label small fw-semibold" style="color: var(--sage-800);">
            Judul Laporan <span class="text-danger">*</span>
          </label>
          <input
            type="text"
            class="form-control login-form-control"
            id="judul"
            name="judul"
            value="<?= e($formData['judul']) ?>"
            placeholder="Contoh: AC Ruang Kuliah 204 Tidak Dingin"
            maxlength="150"
            required
          >
        </div>

        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6">
            <label for="kategori" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Kategori Kerusakan <span class="text-danger">*</span>
            </label>
            <select
              class="form-select login-form-control"
              id="kategori"
              name="kategori"
              required
            >
              <option value="">-- Pilih Kategori --</option>
              <?php foreach ($kategoriOptions as $kat): ?>
                <option value="<?= e($kat) ?>" <?= $formData['kategori'] === $kat ? 'selected' : '' ?>>
                  <?= e($kat) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-12 col-md-6">
            <label for="lokasi" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Lokasi Fasilitas <span class="text-danger">*</span>
            </label>
            <input
              type="text"
              class="form-control login-form-control"
              id="lokasi"
              name="lokasi"
              value="<?= e($formData['lokasi']) ?>"
              placeholder="Contoh: Gedung FUAD Lt. 2 Ruang 204"
              maxlength="200"
              required
            >
          </div>
        </div>

        <div class="mb-3">
          <label for="deskripsi" class="form-label small fw-semibold" style="color: var(--sage-800);">
            Deskripsi Kerusakan <span class="text-danger">*</span>
          </label>
          <textarea
            class="form-control login-form-control"
            id="deskripsi"
            name="deskripsi"
            rows="4"
            placeholder="Jelaskan kondisi kerusakan secara ringkas dan jelas (minimal 10 karakter)..."
            maxlength="2000"
            required
          ><?= e($formData['deskripsi']) ?></textarea>
        </div>

        <div class="mb-4">
          <label for="foto" class="form-label small fw-semibold" style="color: var(--sage-800);">
            Foto Kerusakan <span class="text-danger">*</span>
          </label>
          <input
            type="file"
            class="form-control login-form-control"
            id="foto"
            name="foto"
            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            required
          >
          <div class="form-text small" style="color: var(--text-muted-sage);">
            Format yang diizinkan: JPG, JPEG, PNG, atau WEBP dengan ukuran maksimal 2 MB.
          </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <button type="submit" class="portal-btn w-auto px-4">
            <span>Kirim Laporan Kerusakan</span>
            <i class="bi bi-send-fill" aria-hidden="true"></i>
          </button>
        </div>
      </form>
    </section>
  </div>

  <div class="col-12 col-lg-5 reveal-item">
    <section class="dashboard-card h-100">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Riwayat Pengajuan Terbaru</h2>
          <div class="small" style="color: var(--text-muted-sage);">5 laporan terakhir yang Anda kirim</div>
        </div>
      </div>

      <?php if (empty($recentReports)): ?>
        <div class="status-notice-box">
          <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
          <span>Anda belum pernah mengajukan laporan kerusakan fasilitas.</span>
        </div>
      <?php else: ?>
        <div class="d-flex flex-column gap-3">
          <?php foreach ($recentReports as $rep): ?>
            <?php $statusMeta = laporan_status_meta((string) $rep['status']); ?>
            <div class="stat-card p-3">
              <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                <span class="small fw-bold" style="color: var(--sage-700);">
                  <?= e($rep['kode_laporan']) ?>
                </span>
                <span class="status-pill <?= e($statusMeta['class']) ?>">
                  <?= e($statusMeta['label']) ?>
                </span>
              </div>
              <div class="fw-bold small mb-1" style="color: var(--sage-900);">
                <?= e($rep['judul']) ?>
              </div>
              <div class="small text-muted mb-1">
                <i class="bi bi-tag me-1" aria-hidden="true"></i><?= e($rep['kategori']) ?>
                &bull;
                <i class="bi bi-geo-alt me-1" aria-hidden="true"></i><?= e($rep['lokasi']) ?>
              </div>
              <div class="d-flex align-items-center justify-content-between small text-muted mt-2">
                <span>
                  <?= !empty($rep['created_at']) ? e(date('d M Y, H:i', strtotime((string) $rep['created_at']))) : '-' ?>
                </span>
                <div class="d-flex align-items-center gap-3">
                  <?php if (!empty($rep['foto'])): ?>
                    <a href="<?= e('../' . $rep['foto']) ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none" style="color: var(--sage-700);">
                      <i class="bi bi-image me-1" aria-hidden="true"></i>Foto
                    </a>
                  <?php endif; ?>
                  <a href="detail_laporan.php?id=<?= (int) $rep['id'] ?>" class="fw-semibold text-decoration-none" style="color: var(--sage-800);">
                    Detail <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                  </a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-3 text-end">
          <a href="riwayat_laporan.php" class="small fw-semibold text-decoration-none" style="color: var(--sage-800);">
            Lihat Semua Riwayat Laporan <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
          </a>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php
render_dashboard_end('..');
