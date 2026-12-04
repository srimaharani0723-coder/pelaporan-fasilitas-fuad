<?php
/**
 * Komponen Pembuka & Penutup Layout Dashboard Terpadu
 * Menjaga konsistensi desain sage green, mint, dan putih serta logo resmi UINSI.
 */

declare(strict_types=1);

/**
 * Merender bagian awal HTML & navbar dashboard untuk semua peran.
 */
function render_dashboard_start(string $pageTitle, array $user, string $roleBadge, string $prefix = '..'): void
{
    $logoUrl = $prefix . '/' . OFFICIAL_LOGO_RELATIVE;
    $cssUrl = $prefix . '/assets/css/style.css';
    $homeUrl = $prefix . '/index.php';
    $logoutUrl = $prefix . '/auth/logout.php';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — FUAD UINSI Samarinda</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($cssUrl) ?>">
  <noscript>
    <style>.reveal-item { opacity: 1 !important; transform: none !important; }</style>
  </noscript>
</head>
<body>
  <div class="bg-pattern-overlay" aria-hidden="true"></div>

  <div class="page-wrapper">
    <header id="siteHeader" class="site-header">
      <div class="container py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
          <a href="<?= e($homeUrl) ?>" class="brand-wrapper" aria-label="Beranda Sistem Pelaporan Fasilitas FUAD UINSI Samarinda">
            <div class="brand-logo-box">
              <img
                src="<?= e($logoUrl) ?>"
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

          <div class="d-flex align-items-center gap-2 gap-md-3">
            <span class="header-badge d-none d-sm-inline-flex">
              <span class="status-dot" aria-hidden="true"></span>
              <?= e($roleBadge) ?>
            </span>

            <div class="text-end d-none d-md-block">
              <div class="small fw-bold" style="color: var(--sage-900);"><?= e($user['nama_lengkap']) ?></div>
              <div class="text-muted" style="font-size: 0.75rem;"><?= e($user['nomor_identitas']) ?></div>
            </div>

            <form method="post" action="<?= e($logoutUrl) ?>" class="m-0">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <button type="submit" class="btn btn-sm logout-btn">
                <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>
                Keluar
              </button>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main class="dashboard-main flex-grow-1">
      <div class="container">
    <?php
}

/**
 * Merender footer dan penutup dokumen HTML dashboard.
 */
function render_dashboard_end(string $prefix = '..'): void
{
    $jsUrl = $prefix . '/assets/js/main.js';
    $currentYear = date('Y');
    ?>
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
  <script src="<?= e($jsUrl) ?>"></script>
</body>
</html>
    <?php
}
