<?php
/**
 * Halaman Login Multi-Peran (Mahasiswa, Dosen, Petugas, Admin)
 * Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus
 * Fakultas Ushuluddin, Adab, dan Dakwah (FUAD) - UINSI Samarinda
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

init_session();

// Jika sudah login, arahkan langsung ke dashboard sesuai peran
if ($loggedUser = current_user()) {
    header('Location: ' . role_dashboard_path($loggedUser['role']));
    exit;
}

$logoPath = '../' . OFFICIAL_LOGO_RELATIVE;

$rolesConfig = [
    'mahasiswa' => [
        'label'          => 'Mahasiswa',
        'title'          => 'Login Portal Mahasiswa',
        'subtitle'       => 'Masuk menggunakan NIM atau Email aktif untuk melaporkan dan memantau kerusakan fasilitas kampus.',
        'icon'           => 'bi-mortarboard-fill',
        'id_label'       => 'NIM / Email Mahasiswa',
        'id_placeholder' => 'Contoh: 2211201045 atau nama@uinsi.ac.id',
        'allow_register' => true,
    ],
    'dosen' => [
        'label'          => 'Dosen',
        'title'          => 'Login Portal Dosen',
        'subtitle'       => 'Masuk menggunakan NIDN/NIP atau Email aktif untuk melaporkan kendala sarana penunjang perkuliahan.',
        'icon'           => 'bi-person-workspace',
        'id_label'       => 'NIDN / NIP / Email Dosen',
        'id_placeholder' => 'Contoh: 198504122015031002',
        'allow_register' => true,
    ],
    'petugas' => [
        'label'          => 'Petugas',
        'title'          => 'Login Portal Petugas',
        'subtitle'       => 'Masuk menggunakan akun Tim Sarpras FUAD yang telah disetujui oleh Administrator.',
        'icon'           => 'bi-tools',
        'id_label'       => 'ID Petugas / Email',
        'id_placeholder' => 'Contoh: PTG-FUAD-01',
        'allow_register' => true,
    ],
    'admin' => [
        'label'          => 'Admin',
        'title'          => 'Login Administrator',
        'subtitle'       => 'Masuk ke panel administrator untuk memverifikasi dan menyetujui pendaftaran akun petugas.',
        'icon'           => 'bi-shield-lock-fill',
        'id_label'       => 'ID Admin / Email',
        'id_placeholder' => 'Contoh: ADMIN001 atau admin@fuad.uinsi.ac.id',
        'allow_register' => false,
    ],
];

$requestedRole = strtolower(trim((string) ($_GET['role'] ?? $_POST['role'] ?? 'mahasiswa')));
$activeRole = array_key_exists($requestedRole, $rolesConfig) ? $requestedRole : 'mahasiswa';
$currentRole = $rolesConfig[$activeRole];

$flash = flash_get();
$statusMessage = $flash['message'] ?? '';
$statusType = $flash['type'] ?? '';

if ($statusMessage === '') {
    $notice = (string) ($_GET['notice'] ?? '');
    if ($notice === 'logout') {
        $statusType = 'success';
        $statusMessage = 'Anda telah berhasil keluar dari sistem.';
    } elseif ($notice === 'auth') {
        $statusType = 'warning';
        $statusMessage = 'Silakan login terlebih dahulu menggunakan akun yang aktif untuk mengakses halaman tersebut.';
    }
}

$identifierValue = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $identifierValue = trim((string) ($_POST['identifier'] ?? ''));
    $passwordValue = (string) ($_POST['password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $statusType = 'danger';
        $statusMessage = 'Sesi formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman.';
    } elseif (($waitSeconds = is_login_rate_limited($activeRole)) !== null) {
        $statusType = 'warning';
        $statusMessage = 'Terlalu banyak percobaan login gagal. Silakan tunggu ' . $waitSeconds . ' detik sebelum mencoba lagi.';
    } elseif ($identifierValue === '' || $passwordValue === '') {
        $statusType = 'warning';
        $statusMessage = 'Mohon lengkapi ' . $currentRole['id_label'] . ' dan kata sandi terlebih dahulu.';
    } else {
        try {
            $pdo = get_db();
            $stmt = $pdo->prepare(
                'SELECT id, nama_lengkap, nomor_identitas, email, unit_prodi, password_hash, role, status_akun, catatan_admin
                 FROM pengguna
                 WHERE (nomor_identitas = :ident_num OR email = :ident_email)
                   AND role = :role
                 LIMIT 1'
            );
            $stmt->execute([
                ':ident_num'   => strtoupper($identifierValue),
                ':ident_email' => strtolower($identifierValue),
                ':role'        => $activeRole,
            ]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($passwordValue, (string) $user['password_hash'])) {
                record_failed_login($activeRole);
                $statusType = 'danger';
                $statusMessage = 'Identitas atau kata sandi tidak sesuai untuk portal ' . $currentRole['label'] . '.';
            } elseif ($user['status_akun'] === 'pending') {
                $statusType = 'warning';
                $statusMessage = 'Akun ' . $currentRole['label'] . ' Anda masih berstatus Menunggu Persetujuan Admin. Silakan coba login kembali setelah disetujui.';
            } elseif ($user['status_akun'] === 'ditolak') {
                $statusType = 'danger';
                $reason = trim((string) ($user['catatan_admin'] ?? ''));
                $statusMessage = 'Pendaftaran akun Anda ditolak oleh Admin.'
                    . ($reason !== '' ? ' Catatan: ' . $reason : '');
            } else {
                if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                    $rehashStmt = $pdo->prepare('UPDATE pengguna SET password_hash = :hash WHERE id = :id');
                    $rehashStmt->execute([
                        ':hash' => password_hash($passwordValue, PASSWORD_DEFAULT),
                        ':id'   => (int) $user['id'],
                    ]);
                }

                clear_failed_login($activeRole);
                login_user_session($user);
                flash_set('success', 'Selamat datang, ' . $user['nama_lengkap'] . '!');
                header('Location: ' . role_dashboard_path($user['role']));
                exit;
            }
        } catch (Throwable $e) {
            $statusType = 'danger';
            $statusMessage = 'Tidak dapat terhubung ke database db_pelaporan_fuad. Pastikan MySQL XAMPP aktif dan skema sudah diimpor.';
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
          <div class="col-12 col-sm-10 col-md-8 col-lg-5">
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

                <div class="d-flex justify-content-center mb-2">
                  <span class="portal-role-tag d-inline-flex align-items-center gap-1">
                    <i class="bi <?= e($currentRole['icon']) ?>" aria-hidden="true"></i>
                    <span><?= e($currentRole['label']) ?></span>
                  </span>
                </div>

                <h1 class="h4 fw-bold mb-2" style="color: var(--sage-900);">
                  <?= e($currentRole['title']) ?>
                </h1>
                <p class="small mb-0" style="color: var(--text-muted-sage); line-height: 1.6;">
                  <?= e($currentRole['subtitle']) ?>
                </p>
              </div>

              <!-- Switcher Peran -->
              <nav class="role-switcher role-switcher-4" aria-label="Pilih peran login">
                <?php foreach ($rolesConfig as $slug => $roleItem): ?>
                  <a
                    href="login.php?role=<?= e($slug) ?>"
                    class="role-switch-link <?= $slug === $activeRole ? 'is-active' : '' ?>"
                  >
                    <i class="bi <?= e($roleItem['icon']) ?>" aria-hidden="true"></i>
                    <span><?= e($roleItem['label']) ?></span>
                  </a>
                <?php endforeach; ?>
              </nav>

              <?php if ($statusMessage !== ''): ?>
                <div class="alert alert-<?= e($statusType) ?> small rounded-3 py-2 px-3 mb-3" role="alert">
                  <?= e($statusMessage) ?>
                </div>
              <?php endif; ?>

              <form method="post" action="login.php?role=<?= e($activeRole) ?>" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="role" value="<?= e($activeRole) ?>">

                <div class="mb-3">
                  <label for="identifier" class="form-label small fw-semibold" style="color: var(--sage-800);">
                    <?= e($currentRole['id_label']) ?>
                  </label>
                  <input
                    type="text"
                    class="form-control login-form-control"
                    id="identifier"
                    name="identifier"
                    value="<?= e($identifierValue) ?>"
                    placeholder="<?= e($currentRole['id_placeholder']) ?>"
                    required
                    autocomplete="username"
                  >
                </div>

                <div class="mb-4">
                  <label for="password" class="form-label small fw-semibold" style="color: var(--sage-800);">
                    Kata Sandi
                  </label>
                  <div class="input-group">
                    <input
                      type="password"
                      class="form-control login-form-control"
                      id="password"
                      name="password"
                      placeholder="Masukkan kata sandi"
                      required
                      autocomplete="current-password"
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

                <button type="submit" class="portal-btn">
                  <span>Masuk sebagai <?= e($currentRole['label']) ?></span>
                  <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                </button>
              </form>

              <?php if ($currentRole['allow_register']): ?>
                <div class="text-center mt-3 pt-3 border-top" style="border-color: var(--border-sage) !important;">
                  <span class="small" style="color: var(--text-muted-sage);">Belum punya akun <?= e($currentRole['label']) ?>?</span>
                  <a href="register.php?role=<?= e($activeRole) ?>" class="small fw-bold text-decoration-none ms-1" style="color: var(--sage-800);">
                    Daftar Sekarang
                  </a>
                </div>
              <?php else: ?>
                <div class="text-center mt-3 pt-3 border-top" style="border-color: var(--border-sage) !important;">
                  <span class="small" style="color: var(--text-muted-sage);">
                    Akun Administrator dikelola secara internal oleh pihak kampus.
                  </span>
                </div>
              <?php endif; ?>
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
