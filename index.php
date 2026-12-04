<?php
/**
 * Halaman Utama (Portal Pemilihan Peran)
 * Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus
 * Fakultas Ushuluddin, Adab, dan Dakwah (FUAD) - UINSI Samarinda
 */

declare(strict_types=1);

// Logo resmi UINSI Samarinda
$logoPath = 'assets/img/logo-uinsi.png.png';

$systemTitle = 'Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus FUAD UINSI Samarinda';
$systemDescription = 'Platform layanan terpadu bagi civitas academica Fakultas Ushuluddin, Adab, dan Dakwah (FUAD) Universitas Islam Negeri Sultan Aji Muhammad Idris Samarinda untuk melaporkan kerusakan sarana dan prasarana kampus secara cepat, terstruktur, dan transparan.';

// Konfigurasi tiga portal peran pengguna
$portals = [
    [
        'slug'        => 'mahasiswa',
        'card_class'  => 'portal-mahasiswa',
        'role_label'  => 'Civitas Mahasiswa',
        'title'       => 'Portal Mahasiswa',
        'icon'        => 'bi-mortarboard-fill',
        'description' => 'Laporkan kerusakan fasilitas ruang kelas, laboratorium, perpustakaan, atau area umum kampus dengan mudah.',
        'highlights'  => [
            'Kirim laporan kerusakan beserta foto lokasi',
            'Pantau status verifikasi dan progres perbaikan',
            'Riwayat pelaporan tersimpan otomatis',
        ],
        'login_url'    => 'auth/login.php?role=mahasiswa',
        'register_url' => 'auth/register.php?role=mahasiswa',
        'button_text'  => 'Masuk Portal',
    ],
    [
        'slug'        => 'dosen',
        'card_class'  => 'portal-dosen',
        'role_label'  => 'Tenaga Pendidik',
        'title'       => 'Portal Dosen',
        'icon'        => 'bi-person-workspace',
        'description' => 'Ajukan laporan kendala sarana penunjang perkuliahan, ruang dosen, perangkat multimedia, maupun kelistrikan.',
        'highlights'  => [
            'Pelaporan cepat untuk ruang kuliah & ruang dosen',
            'Prioritas penanganan kendala kegiatan akademik',
            'Notifikasi pembaruan tindak lanjut fasilitas',
        ],
        'login_url'    => 'auth/login.php?role=dosen',
        'register_url' => 'auth/register.php?role=dosen',
        'button_text'  => 'Masuk Portal',
    ],
    [
        'slug'        => 'petugas',
        'card_class'  => 'portal-petugas',
        'role_label'  => 'Tim Sarpras',
        'title'       => 'Portal Petugas',
        'icon'        => 'bi-tools',
        'description' => 'Kelola, verifikasi, dan tindak lanjuti setiap laporan kerusakan fasilitas di lingkungan kampus FUAD secara terkoordinasi.',
        'highlights'  => [
            'Verifikasi dan kategorisasi laporan masuk',
            'Pembaruan status pengerjaan hingga selesai',
            'Rekapitulasi data pemeliharaan sarana kampus',
        ],
        'login_url'    => 'auth/login.php?role=petugas',
        'register_url' => 'auth/register.php?role=petugas',
        'button_text'  => 'Masuk Portal',
    ],
];

$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= htmlspecialchars($systemDescription, ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars($systemTitle, ENT_QUOTES, 'UTF-8') ?></title>

  <!-- Google Fonts: Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- Bootstrap 5.3 CSS & Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

  <!-- Custom Stylesheet -->
  <link rel="stylesheet" href="assets/css/style.css">
  <noscript>
    <style>.reveal-item { opacity: 1 !important; transform: none !important; }</style>
  </noscript>
</head>
<body>
  <div class="bg-pattern-overlay" aria-hidden="true"></div>

  <div class="page-wrapper">
    <!-- Header Institusi -->
    <header id="siteHeader" class="site-header">
      <div class="container py-3">
        <div class="d-flex align-items-center justify-content-between gap-3">
          <a href="index.php" class="brand-wrapper" aria-label="Beranda Sistem Pelaporan Fasilitas FUAD UINSI Samarinda">
            <div class="brand-logo-box">
              <img
                src="<?= htmlspecialchars($logoPath, ENT_QUOTES, 'UTF-8') ?>"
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

          <div class="d-flex align-items-center gap-2">
            <span class="header-badge d-none d-md-inline-flex">
              <span class="status-dot" aria-hidden="true"></span>
              Layanan Sarana &amp; Prasarana Kampus
            </span>
            <a href="auth/login.php?role=admin" class="header-admin-link">
              <i class="bi bi-shield-lock" aria-hidden="true"></i>
              <span>Admin</span>
            </a>
          </div>
        </div>
      </div>
    </header>

    <!-- Konten Utama -->
    <main class="flex-grow-1">
      <!-- Hero Section -->
      <section class="hero-section text-center">
        <div class="container">
          <div class="reveal-item">
            <div class="hero-pill">
              <i class="bi bi-building-check" aria-hidden="true"></i>
              <span>Portal Resmi Pelaporan Fasilitas FUAD</span>
            </div>
          </div>

          <h1 class="hero-title reveal-item">
            Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus
            <span class="text-highlight">FUAD UINSI Samarinda</span>
          </h1>

          <p class="hero-description reveal-item">
            <?= htmlspecialchars($systemDescription, ENT_QUOTES, 'UTF-8') ?>
          </p>

          <div class="info-strip reveal-item" aria-label="Keunggulan sistem">
            <span class="info-strip-item">
              <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
              Pelaporan Cepat &amp; Praktis
            </span>
            <span class="info-strip-item">
              <i class="bi bi-eye-fill" aria-hidden="true"></i>
              Status Perbaikan Terpantau
            </span>
            <span class="info-strip-item">
              <i class="bi bi-shield-check" aria-hidden="true"></i>
              Terintegrasi Tim Sarpras FUAD
            </span>
          </div>
        </div>
      </section>

      <!-- Tiga Card Portal Peran -->
      <section class="portals-section" aria-labelledby="portal-heading">
        <div class="container">
          <h2 id="portal-heading" class="visually-hidden">Pilih Portal Login Sesuai Peran</h2>

          <div class="row g-4 justify-content-center align-items-stretch">
            <?php foreach ($portals as $portal): ?>
              <div class="col-12 col-md-6 col-lg-4 reveal-item">
                <article class="portal-card <?= htmlspecialchars($portal['card_class'], ENT_QUOTES, 'UTF-8') ?>">
                  <div class="portal-card-header">
                    <div class="portal-icon-wrap" aria-hidden="true">
                      <i class="bi <?= htmlspecialchars($portal['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    </div>
                    <span class="portal-role-tag">
                      <?= htmlspecialchars($portal['role_label'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </div>

                  <h3 class="portal-title">
                    <?= htmlspecialchars($portal['title'], ENT_QUOTES, 'UTF-8') ?>
                  </h3>

                  <p class="portal-desc">
                    <?= htmlspecialchars($portal['description'], ENT_QUOTES, 'UTF-8') ?>
                  </p>

                  <ul class="portal-features">
                    <?php foreach ($portal['highlights'] as $item): ?>
                      <li>
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($item, ENT_QUOTES, 'UTF-8') ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>

                  <a
                    href="<?= htmlspecialchars($portal['login_url'], ENT_QUOTES, 'UTF-8') ?>"
                    class="portal-btn"
                    aria-label="<?= htmlspecialchars($portal['button_text'] . ' - ' . $portal['title'], ENT_QUOTES, 'UTF-8') ?>"
                  >
                    <span><?= htmlspecialchars($portal['button_text'], ENT_QUOTES, 'UTF-8') ?></span>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                  </a>

                  <div class="portal-register-note">
                    <span>Belum punya akun?</span>
                    <a href="<?= htmlspecialchars($portal['register_url'], ENT_QUOTES, 'UTF-8') ?>">
                      Daftar di sini
                    </a>
                  </div>
                </article>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
    </main>

    <!-- Footer -->
    <footer class="site-footer">
      <div class="container">
        <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-2 text-center text-md-start">
          <div>
            &copy; <?= htmlspecialchars($currentYear, ENT_QUOTES, 'UTF-8') ?>
            <span class="footer-accent">Fakultas Ushuluddin, Adab, dan Dakwah — UINSI Samarinda</span>
          </div>
          <div>
            <span>Sistem Informasi Pelaporan Kerusakan Fasilitas Kampus</span>
          </div>
        </div>
      </div>
    </footer>
  </div>

  <!-- Bootstrap 5.3 JS Bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
  <!-- Custom JavaScript -->
  <script src="assets/js/main.js"></script>
</body>
</html>
