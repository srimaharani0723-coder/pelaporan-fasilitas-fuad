<?php
/**
 * Halaman Pengajuan Laporan Sarana Perkuliahan — Portal Dosen
 * Hanya dapat diakses oleh pengguna dengan role 'dosen' dan status_akun 'aktif'.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_shell.php';
require_once __DIR__ . '/../includes/laporan_helper.php';

$user = require_role(['dosen'], '..');
$pelaporId = (int) $user['id'];

$kategoriOptions = laporan_kategori_options();
$tingkatOptions = [
    'Ringan (Masih bisa digunakan, perlu perbaikan ringan)',
    'Sedang (Mengganggu perkuliahan/kerja, perlu penanganan segera)',
    'Berat / Mendesak (Tidak dapat digunakan sama sekali / berisiko)',
];

$formData = [
    'kategori'          => '',
    'nama_fasilitas'    => '',
    'lokasi'            => '',
    'tingkat_kerusakan' => '',
    'deskripsi'         => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash_set('danger', 'Ukuran foto atau data yang diunggah terlalu besar dan melebihi batas server. Gunakan foto maksimal 2 MB.');
    } else {
    $formData['kategori']          = trim((string) ($_POST['kategori'] ?? ''));
    $formData['nama_fasilitas']    = trim((string) ($_POST['nama_fasilitas'] ?? ''));
    $formData['lokasi']            = trim((string) ($_POST['lokasi'] ?? ''));
    $formData['tingkat_kerusakan'] = trim((string) ($_POST['tingkat_kerusakan'] ?? ''));
    $formData['deskripsi']         = trim((string) ($_POST['deskripsi'] ?? ''));

    $errors = [];

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token keamanan formulir tidak valid atau kedaluwarsa. Silakan coba lagi.';
    }

    if (!in_array($formData['kategori'], $kategoriOptions, true)) {
        $errors[] = 'Silakan pilih kategori fasilitas yang tersedia.';
    }

    if (mb_strlen($formData['nama_fasilitas']) < 3 || mb_strlen($formData['nama_fasilitas']) > 150) {
        $errors[] = 'Nama fasilitas harus diisi antara 3 hingga 150 karakter.';
    }

    if (mb_strlen($formData['lokasi']) < 3 || mb_strlen($formData['lokasi']) > 200) {
        $errors[] = 'Lokasi kerusakan harus diisi antara 3 hingga 200 karakter.';
    }

    if (!in_array($formData['tingkat_kerusakan'], $tingkatOptions, true)) {
        $errors[] = 'Silakan pilih tingkat kerusakan fasilitas.';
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
        $fullDeskripsi = "Tingkat Kerusakan: " . $formData['tingkat_kerusakan'] . "\n\n" . $formData['deskripsi'];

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
                ':judul'        => $formData['nama_fasilitas'],
                ':kategori'     => $formData['kategori'],
                ':lokasi'       => $formData['lokasi'],
                ':deskripsi'    => $fullDeskripsi,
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
                ':catatan'           => 'Laporan sarana perkuliahan diajukan oleh dosen (' . $formData['tingkat_kerusakan'] . ').',
                ':diubah_oleh'       => $pelaporId,
            ]);

            $pdo->commit();

            flash_set(
                'success',
                'Laporan sarana perkuliahan berhasil dikirim dengan kode ' . $kodeLaporan . ' (Status: Menunggu Verifikasi).'
            );
            header('Location: riwayat_laporan.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $savedFullPath = $uploadDir . DIRECTORY_SEPARATOR . $uploadedFilename;
            if (is_file($savedFullPath)) {
                @unlink($savedFullPath);
            }
            flash_set('danger', 'Gagal menyimpan laporan ke database. Silakan coba kembali.');
        }
    } else {
        flash_set('danger', implode(' ', $errors));
    }
    }
}

$flash = flash_get();

render_dashboard_start('Laporan Sarana Perkuliahan', $user, 'Portal Dosen', '..');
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
        <i class="bi bi-projector-fill" aria-hidden="true"></i>
        <span>Laporan Sarana Perkuliahan</span>
      </span>
      <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
        Ajukan Laporan Kerusakan Fasilitas Dosen
      </h1>
      <p class="mb-0 small" style="color: var(--text-muted-sage);">
        Pelapor tercatat otomatis atas nama <strong><?= e($user['nama_lengkap']) ?></strong> (<?= e($user['nomor_identitas']) ?>).
      </p>
    </div>

    <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
      <a href="riwayat_laporan.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
        Progres Tindak Lanjut
      </a>
      <a href="dashboard.php" class="btn btn-sm logout-btn text-decoration-none">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        Dashboard
      </a>
    </div>
  </div>
</section>

<div class="row g-4">
  <div class="col-12 col-lg-8 reveal-item">
    <section class="dashboard-card">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-file-earmark-plus-fill" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Formulir Pengajuan Laporan Dosen</h2>
          <div class="small" style="color: var(--text-muted-sage);">Lengkapi informasi sarana perkuliahan atau ruang dosen yang mengalami kerusakan</div>
        </div>
      </div>

      <form method="post" action="buat_laporan.php" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6">
            <label for="kategori" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Kategori Fasilitas <span class="text-danger">*</span>
            </label>
            <select id="kategori" name="kategori" class="form-select login-form-control" required>
              <option value="">-- Pilih Kategori Fasilitas --</option>
              <?php foreach ($kategoriOptions as $kat): ?>
                <option value="<?= e($kat) ?>" <?= $formData['kategori'] === $kat ? 'selected' : '' ?>>
                  <?= e($kat) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-12 col-md-6">
            <label for="tingkat_kerusakan" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Tingkat Kerusakan <span class="text-danger">*</span>
            </label>
            <select id="tingkat_kerusakan" name="tingkat_kerusakan" class="form-select login-form-control" required>
              <option value="">-- Pilih Tingkat Kerusakan --</option>
              <?php foreach ($tingkatOptions as $tkt): ?>
                <option value="<?= e($tkt) ?>" <?= $formData['tingkat_kerusakan'] === $tkt ? 'selected' : '' ?>>
                  <?= e($tkt) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6">
            <label for="nama_fasilitas" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Nama Fasilitas <span class="text-danger">*</span>
            </label>
            <input
              type="text"
              class="form-control login-form-control"
              id="nama_fasilitas"
              name="nama_fasilitas"
              value="<?= e($formData['nama_fasilitas']) ?>"
              placeholder="Contoh: Proyektor LCD Epson / AC Split / Mikrofon"
              maxlength="150"
              required
            >
          </div>

          <div class="col-12 col-md-6">
            <label for="lokasi" class="form-label small fw-semibold" style="color: var(--sage-800);">
              Lokasi Kerusakan <span class="text-danger">*</span>
            </label>
            <input
              type="text"
              class="form-control login-form-control"
              id="lokasi"
              name="lokasi"
              value="<?= e($formData['lokasi']) ?>"
              placeholder="Contoh: Ruang Kuliah 205 / Ruang Dosen Lt. 1"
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
            placeholder="Jelaskan kendala atau kerusakan secara spesifik untuk memudahkan penanganan petugas..."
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

        <button type="submit" class="portal-btn w-auto px-4">
          <span>Kirim Laporan Kerusakan</span>
          <i class="bi bi-send-fill" aria-hidden="true"></i>
        </button>
      </form>
    </section>
  </div>

  <div class="col-12 col-lg-4 reveal-item">
    <section class="dashboard-card h-100">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="stat-icon">
          <i class="bi bi-person-badge-fill" aria-hidden="true"></i>
        </div>
        <div>
          <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">Identitas Pelapor</h2>
          <div class="small" style="color: var(--text-muted-sage);">Terisi otomatis dari akun dosen</div>
        </div>
      </div>

      <dl class="row small g-2 mb-3">
        <dt class="col-5 text-muted">Nama Dosen</dt>
        <dd class="col-7 fw-semibold mb-1"><?= e($user['nama_lengkap']) ?></dd>

        <dt class="col-5 text-muted">NIDN / NIP</dt>
        <dd class="col-7 fw-semibold mb-1"><?= e($user['nomor_identitas']) ?></dd>

        <dt class="col-5 text-muted">Prodi / Homebase</dt>
        <dd class="col-7 fw-semibold mb-1"><?= e((string) ($user['unit_prodi'] ?? '-')) ?></dd>

        <dt class="col-5 text-muted">Email</dt>
        <dd class="col-7 text-break mb-0"><?= e($user['email']) ?></dd>
      </dl>

      <div class="status-notice-box">
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        <span>Laporan yang Anda kirim akan berstatus awal <strong>Menunggu Verifikasi</strong> dan dapat dipantau di menu <strong>Progres Tindak Lanjut</strong>.</span>
      </div>
    </section>
  </div>
</div>

<?php
render_dashboard_end('..');
