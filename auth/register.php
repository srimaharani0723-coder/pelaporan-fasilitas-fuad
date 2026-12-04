<?php
/**
 * Halaman Registrasi Portal (Mahasiswa, Dosen, Petugas)
 * - Mahasiswa & Dosen: registrasi mandiri dan akun langsung aktif.
 * - Petugas: registrasi mandiri dengan status menunggu persetujuan admin.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

init_session();

// Jika sudah login, arahkan langsung ke dashboard perannya
if ($loggedUser = current_user()) {
    header('Location: ' . role_dashboard_path($loggedUser['role']));
    exit;
}

$logoPath = '../' . OFFICIAL_LOGO_RELATIVE;

$rolesConfig = [
    'mahasiswa' => [
        'label'          => 'Mahasiswa',
        'title'          => 'Registrasi Akun Mahasiswa',
        'subtitle'       => 'Daftar menggunakan NIM dan email aktif. Akun mahasiswa langsung aktif setelah registrasi.',
        'icon'           => 'bi-mortarboard-fill',
        'id_label'       => 'NIM (Nomor Induk Mahasiswa)',
        'id_placeholder' => 'Contoh: 2211201045',
        'unit_label'     => 'Program Studi (FUAD)',
        'status_info'    => 'Akun Mahasiswa langsung aktif dan dapat segera digunakan untuk masuk portal.',
        'status_badge'   => 'Otomatis Aktif',
    ],
    'dosen' => [
        'label'          => 'Dosen',
        'title'          => 'Registrasi Akun Dosen',
        'subtitle'       => 'Daftar menggunakan NIDN/NIP dan email aktif. Akun dosen langsung aktif setelah registrasi.',
        'icon'           => 'bi-person-workspace',
        'id_label'       => 'NIDN / NIP',
        'id_placeholder' => 'Contoh: 198504122015031002',
        'unit_label'     => 'Program Studi / Homebase',
        'status_info'    => 'Akun Dosen langsung aktif dan dapat segera digunakan untuk masuk portal.',
        'status_badge'   => 'Otomatis Aktif',
    ],
    'petugas' => [
        'label'          => 'Petugas',
        'title'          => 'Registrasi Akun Petugas Sarpras',
        'subtitle'       => 'Daftar sebagai petugas pemeliharaan fasilitas FUAD. Akun perlu disetujui Admin sebelum login.',
        'icon'           => 'bi-tools',
        'id_label'       => 'ID / NIP Petugas',
        'id_placeholder' => 'Contoh: PTG-FUAD-01',
        'unit_label'     => 'Unit / Bidang Tugas',
        'status_info'    => 'Pendaftaran Petugas berstatus Menunggu Persetujuan Admin sebelum dapat digunakan untuk login.',
        'status_badge'   => 'Menunggu Persetujuan Admin',
    ],
];

$requestedRole = strtolower(trim((string) ($_GET['role'] ?? $_POST['role'] ?? 'mahasiswa')));
$activeRole = array_key_exists($requestedRole, $rolesConfig) ? $requestedRole : 'mahasiswa';
$currentRole = $rolesConfig[$activeRole];
$unitOptions = role_unit_options($activeRole);

$errors = [];
$formData = [
    'nama_lengkap'    => '',
    'nomor_identitas' => '',
    'unit_prodi'      => '',
    'email'           => '',
    'no_hp'           => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesi formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman dan coba lagi.';
    }

    $formData['nama_lengkap'] = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $formData['nomor_identitas'] = strtoupper(trim((string) ($_POST['nomor_identitas'] ?? '')));
    $formData['unit_prodi'] = trim((string) ($_POST['unit_prodi'] ?? ''));
    $formData['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $formData['no_hp'] = trim((string) ($_POST['no_hp'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    if (mb_strlen($formData['nama_lengkap']) < 3 || mb_strlen($formData['nama_lengkap']) > 120) {
        $errors[] = 'Nama lengkap harus diisi antara 3 hingga 120 karakter.';
    }

    if (!preg_match('/^[A-Za-z0-9._-]{4,50}$/', $formData['nomor_identitas'])) {
        $errors[] = $currentRole['id_label'] . ' harus terdiri dari 4-50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
    }

    if (!in_array($formData['unit_prodi'], $unitOptions, true)) {
        $errors[] = 'Silakan pilih ' . $currentRole['unit_label'] . ' yang tersedia.';
    }

    if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($formData['email']) > 120) {
        $errors[] = 'Format alamat email tidak valid.';
    }

    if (!preg_match('/^[0-9+\-\s]{9,20}$/', $formData['no_hp'])) {
        $errors[] = 'Nomor HP/WhatsApp harus terdiri dari 9 hingga 20 karakter angka yang valid.';
    }

    if (mb_strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[] = 'Kata sandi minimal 8 karakter dan wajib mengandung kombinasi huruf dan angka.';
    }

    if (!hash_equals($password, $passwordConfirm)) {
        $errors[] = 'Konfirmasi kata sandi tidak cocok.';
    }

    if (empty($errors)) {
        try {
            $pdo = get_db();

            // Cek duplikasi nomor identitas atau email
            $checkStmt = $pdo->prepare(
                'SELECT nomor_identitas, email
                 FROM pengguna
                 WHERE nomor_identitas = :ident OR email = :email
                 LIMIT 1'
            );
            $checkStmt->execute([
                ':ident' => $formData['nomor_identitas'],
                ':email' => $formData['email'],
            ]);
            $existing = $checkStmt->fetch();

            if ($existing) {
                if (strcasecmp((string) $existing['nomor_identitas'], $formData['nomor_identitas']) === 0) {
                    $errors[] = $currentRole['id_label'] . ' sudah terdaftar dalam sistem.';
                }
                if (strcasecmp((string) $existing['email'], $formData['email']) === 0) {
                    $errors[] = 'Alamat email sudah digunakan oleh akun lain.';
                }
            } else {
                // Mahasiswa & Dosen langsung aktif; Petugas menunggu persetujuan admin
                $statusAkun = ($activeRole === 'petugas') ? 'pending' : 'aktif';
                $disetujuiPada = ($statusAkun === 'aktif') ? date('Y-m-d H:i:s') : null;
                $catatanAdmin = ($statusAkun === 'aktif')
                    ? 'Aktivasi otomatis saat registrasi ' . $currentRole['label']
                    : 'Menunggu persetujuan administrator';

                $insertStmt = $pdo->prepare(
                    'INSERT INTO pengguna (
                        nama_lengkap, nomor_identitas, email, no_hp, unit_prodi,
                        password_hash, role, status_akun, catatan_admin, disetujui_pada
                    ) VALUES (
                        :nama_lengkap, :nomor_identitas, :email, :no_hp, :unit_prodi,
                        :password_hash, :role, :status_akun, :catatan_admin, :disetujui_pada
                    )'
                );

                $insertStmt->execute([
                    ':nama_lengkap'    => $formData['nama_lengkap'],
                    ':nomor_identitas' => $formData['nomor_identitas'],
                    ':email'           => $formData['email'],
                    ':no_hp'           => $formData['no_hp'],
                    ':unit_prodi'      => $formData['unit_prodi'],
                    ':password_hash'   => password_hash($password, PASSWORD_DEFAULT),
                    ':role'            => $activeRole,
                    ':status_akun'     => $statusAkun,
                    ':catatan_admin'   => $catatanAdmin,
                    ':disetujui_pada'  => $disetujuiPada,
                ]);

                if ($activeRole === 'petugas') {
                    flash_set(
                        'info',
                        'Pendaftaran akun Petugas berhasil dikirim! Akun Anda saat ini berstatus Menunggu Persetujuan Admin sebelum dapat digunakan untuk login.'
                    );
                } else {
                    flash_set(
                        'success',
                        'Registrasi akun ' . $currentRole['label'] . ' berhasil dan langsung aktif! Silakan login menggunakan identitas Anda.'
                    );
                }

                header('Location: login.php?role=' . urlencode($activeRole));
                exit;
            }
        } catch (Throwable $e) {
            $errors[] = 'Terjadi kesalahan saat menyimpan data registrasi. Pastikan database MySQL db_pelaporan_fuad sudah aktif.';
        }
    }
}

$pageTitle = $currentRole['title'] . ' — FUAD UINSI Samarinda';
$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/style.css">
  <noscript>
    <style>.reveal-item { opacity: 1 !important; transform: none !important; }</style>
  </noscript>
</head>
<body>
  <div class="bg-pattern-overlay" aria-hidden="true"></div>

  <div class="page-wrapper">
    <header id="siteHeader" class="site-header">
      <div class="container py-3">
        <div class="d-flex align-items-center justify-content-between gap-3">
          <a href="../index.php" class="brand-wrapper" aria-label="Kembali ke Beranda Sistem Pelaporan Fasilitas FUAD UINSI Samarinda">
            <div class="brand-logo-box">
              <img
                src="<?= e($logoPath) ?>"
                alt="Logo Resmi UINSI Samarinda"
                class="brand-logo-img"
                width="1536"
                height="1152"
              >
            </div>
            <div>
              <div class="brand-title">UINSI Samarinda</div>
              <div class="brand-subtitle">Fakultas Ushuluddin, Adab, dan Dakwah (FUAD)</div>
            </div>
          </a>

          <a href="../index.php" class="back-home-link">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Beranda</span>
          </a>
        </div>
      </div>
    </header>

    <main class="login-section">
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-12 col-md-10 col-lg-6">
            <div class="login-card reveal-item">
              <div class="text-center mb-3">
                <div class="login-logo-frame">
                  <img
                    src="<?= e($logoPath) ?>"
                    alt="Logo Resmi UINSI Samarinda"
                    class="login-logo-img"
                    width="1536"
                    height="1152"
                  >
                </div>

                <div class="d-flex justify-content-center gap-2 flex-wrap mb-2">
                  <span class="portal-role-tag d-inline-flex align-items-center gap-1">
                    <i class="bi <?= e($currentRole['icon']) ?>" aria-hidden="true"></i>
                    <span><?= e($currentRole['label']) ?></span>
                  </span>
                  <span class="portal-role-tag d-inline-flex align-items-center gap-1">
                    <i class="bi <?= $activeRole === 'petugas' ? 'bi-hourglass-split' : 'bi-check-circle-fill' ?>" aria-hidden="true"></i>
                    <span><?= e($currentRole['status_badge']) ?></span>
                  </span>
                </div>

                <h1 class="h4 fw-bold mb-2" style="color: var(--sage-900);">
                  <?= e($currentRole['title']) ?>
                </h1>
                <p class="small mb-0" style="color: var(--text-muted-sage); line-height: 1.6;">
                  <?= e($currentRole['subtitle']) ?>
                </p>
              </div>

              <!-- Switcher Peran Registrasi -->
              <nav class="role-switcher" aria-label="Pilih peran registrasi">
                <?php foreach ($rolesConfig as $slug => $roleItem): ?>
                  <a
                    href="register.php?role=<?= e($slug) ?>"
                    class="role-switch-link <?= $slug === $activeRole ? 'is-active' : '' ?>"
                  >
                    <i class="bi <?= e($roleItem['icon']) ?>" aria-hidden="true"></i>
                    <span><?= e($roleItem['label']) ?></span>
                  </a>
                <?php endforeach; ?>
              </nav>

              <div class="status-notice-box mb-3">
                <i class="bi <?= $activeRole === 'petugas' ? 'bi-shield-exclamation' : 'bi-info-circle-fill' ?>" aria-hidden="true"></i>
                <span><?= e($currentRole['status_info']) ?></span>
              </div>

              <?php if (!empty($errors)): ?>
                <div class="alert alert-danger small rounded-3 py-2 px-3 mb-3" role="alert">
                  <div class="fw-semibold mb-1">Periksa kembali data pendaftaran Anda:</div>
                  <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $err): ?>
                      <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>

              <form method="post" action="register.php?role=<?= e($activeRole) ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="role" value="<?= e($activeRole) ?>">

                <div class="row g-3">
                  <div class="col-12">
                    <label for="nama_lengkap" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      Nama Lengkap <?= $activeRole === 'dosen' ? '&amp; Gelar' : '' ?>
                    </label>
                    <input
                      type="text"
                      class="form-control login-form-control"
                      id="nama_lengkap"
                      name="nama_lengkap"
                      value="<?= e($formData['nama_lengkap']) ?>"
                      placeholder="Masukkan nama lengkap"
                      required
                    >
                  </div>

                  <div class="col-12 col-sm-6">
                    <label for="nomor_identitas" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      <?= e($currentRole['id_label']) ?>
                    </label>
                    <input
                      type="text"
                      class="form-control login-form-control"
                      id="nomor_identitas"
                      name="nomor_identitas"
                      value="<?= e($formData['nomor_identitas']) ?>"
                      placeholder="<?= e($currentRole['id_placeholder']) ?>"
                      required
                    >
                  </div>

                  <div class="col-12 col-sm-6">
                    <label for="no_hp" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      Nomor HP / WhatsApp
                    </label>
                    <input
                      type="tel"
                      class="form-control login-form-control"
                      id="no_hp"
                      name="no_hp"
                      value="<?= e($formData['no_hp']) ?>"
                      placeholder="Contoh: 081234567890"
                      required
                    >
                  </div>

                  <div class="col-12">
                    <label for="unit_prodi" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      <?= e($currentRole['unit_label']) ?>
                    </label>
                    <select
                      class="form-select login-form-control"
                      id="unit_prodi"
                      name="unit_prodi"
                      required
                    >
                      <option value="">-- Pilih <?= e($currentRole['unit_label']) ?> --</option>
                      <?php foreach ($unitOptions as $unit): ?>
                        <option value="<?= e($unit) ?>" <?= $formData['unit_prodi'] === $unit ? 'selected' : '' ?>>
                          <?= e($unit) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div class="col-12">
                    <label for="email" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      Alamat Email
                    </label>
                    <input
                      type="email"
                      class="form-control login-form-control"
                      id="email"
                      name="email"
                      value="<?= e($formData['email']) ?>"
                      placeholder="nama@uinsi.ac.id"
                      required
                      autocomplete="email"
                    >
                  </div>

                  <div class="col-12 col-sm-6">
                    <label for="password" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      Kata Sandi
                    </label>
                    <div class="input-group">
                      <input
                        type="password"
                        class="form-control login-form-control"
                        id="password"
                        name="password"
                        placeholder="Min. 8 karakter (huruf &amp; angka)"
                        required
                        autocomplete="new-password"
                      >
                      <button
                        type="button"
                        class="btn login-input-group-btn js-toggle-password"
                        data-target="password"
                        aria-label="Tampilkan atau sembunyikan kata sandi"
                      >
                        <i class="bi bi-eye" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>

                  <div class="col-12 col-sm-6">
                    <label for="password_confirm" class="form-label small fw-semibold" style="color: var(--sage-800);">
                      Konfirmasi Kata Sandi
                    </label>
                    <div class="input-group">
                      <input
                        type="password"
                        class="form-control login-form-control"
                        id="password_confirm"
                        name="password_confirm"
                        placeholder="Ulangi kata sandi"
                        required
                        autocomplete="new-password"
                      >
                      <button
                        type="button"
                        class="btn login-input-group-btn js-toggle-password"
                        data-target="password_confirm"
                        aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi"
                      >
                        <i class="bi bi-eye" aria-hidden="true"></i>
                      </button>
                    </div>
                  </div>
                </div>

                <div class="mt-4">
                  <button type="submit" class="portal-btn">
                    <span>Daftar sebagai <?= e($currentRole['label']) ?></span>
                    <i class="bi bi-person-plus-fill" aria-hidden="true"></i>
                  </button>
                </div>
              </form>

              <div class="text-center mt-3 pt-3 border-top" style="border-color: var(--border-sage) !important;">
                <span class="small" style="color: var(--text-muted-sage);">Sudah memiliki akun <?= e($currentRole['label']) ?>?</span>
                <a href="login.php?role=<?= e($activeRole) ?>" class="small fw-bold text-decoration-none ms-1" style="color: var(--sage-800);">
                  Masuk Portal
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <footer class="site-footer">
      <div class="container">
        <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-2 text-center text-md-start">
          <div>
            &copy; <?= e($currentYear) ?>
            <span class="footer-accent">Fakultas Ushuluddin, Adab, dan Dakwah — UINSI Samarinda</span>
          </div>
          <div>
            <span>Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus</span>
          </div>
        </div>
      </div>
    </footer>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
  <script src="../assets/js/main.js"></script>
</body>
</html>
