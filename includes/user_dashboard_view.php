<?php

/**
 * Komponen Tampilan Dashboard Terpadu
 * Untuk Mahasiswa, Dosen, dan Petugas.
 */

require_once __DIR__ . '/dashboard_shell.php';

/**
 * Merender dashboard sesuai konfigurasi peran pengguna aktif.
 */
function render_member_dashboard(array $user, array $config): void
{
    $flash = flash_get();

    $registeredAt = !empty($user['created_at'])
        ? date('d M Y, H:i', strtotime((string) $user['created_at']))
        : '-';

    $approvedAt = !empty($user['disetujui_pada'])
        ? date('d M Y, H:i', strtotime((string) $user['disetujui_pada']))
        : '-';

    render_dashboard_start(
        $config['page_title'],
        $user,
        $config['role_badge'],
        '..'
    );
    ?>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e((string) $flash['type']) ?> rounded-3 shadow-sm mb-4" role="alert">
            <?= e((string) $flash['message']) ?>
        </div>
    <?php endif; ?>

    <!-- Banner Selamat Datang -->
    <section class="dashboard-hero-card mb-4 reveal-item">
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <span class="portal-role-tag d-inline-flex align-items-center gap-1 mb-2">
                    <i class="bi <?= e($config['icon']) ?>" aria-hidden="true"></i>
                    <span><?= e($config['role_badge']) ?></span>
                </span>

                <h1 class="h3 fw-bold mb-1" style="color: var(--sage-900);">
                    Selamat Datang, <?= e($user['nama_lengkap']) ?>
                </h1>

                <p class="mb-0 small" style="color: var(--text-muted-sage); max-width: 700px;">
                    <?= e($config['welcome_text']) ?>
                </p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="status-pill is-aktif">
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                    Akun Aktif &amp; Terverifikasi
                </span>
            </div>
        </div>
    </section>

    <div class="row g-4">

        <!-- Informasi Akun -->
        <div class="col-12 col-lg-5 reveal-item">
            <section class="dashboard-card h-100">

                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="stat-icon">
                        <i class="bi bi-person-vcard-fill" aria-hidden="true"></i>
                    </div>

                    <div>
                        <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">
                            Informasi Akun
                        </h2>
                        <div class="small" style="color: var(--text-muted-sage);">
                            Data terhubung dengan database
                        </div>
                    </div>
                </div>

                <dl class="row mb-0 small g-2">

                    <dt class="col-5 text-muted">Nama Lengkap</dt>
                    <dd class="col-7 fw-semibold mb-1">
                        <?= e($user['nama_lengkap']) ?>
                    </dd>

                    <dt class="col-5 text-muted">
                        <?= e($config['id_label']) ?>
                    </dt>
                    <dd class="col-7 fw-semibold mb-1">
                        <?= e($user['nomor_identitas']) ?>
                    </dd>

                    <dt class="col-5 text-muted">
                        <?= e($config['unit_label']) ?>
                    </dt>
                    <dd class="col-7 fw-semibold mb-1">
                        <?= e((string) ($user['unit_prodi'] ?? '-')) ?>
                    </dd>

                    <dt class="col-5 text-muted">Email</dt>
                    <dd class="col-7 fw-semibold mb-1 text-break">
                        <?= e($user['email']) ?>
                    </dd>

                    <dt class="col-5 text-muted">Nomor HP</dt>
                    <dd class="col-7 fw-semibold mb-1">
                        <?= e((string) ($user['no_hp'] ?? '-')) ?>
                    </dd>

                    <dt class="col-5 text-muted">Status Akun</dt>
                    <dd class="col-7 mb-1">
                        <span class="status-pill is-aktif">Aktif</span>
                    </dd>

                    <dt class="col-5 text-muted">Terdaftar Sejak</dt>
                    <dd class="col-7 mb-1">
                        <?= e($registeredAt) ?>
                    </dd>

                    <?php if ($user['role'] === 'petugas'): ?>
                        <dt class="col-5 text-muted">Disetujui Pada</dt>
                        <dd class="col-7 mb-0">
                            <?= e($approvedAt) ?>
                        </dd>
                    <?php endif; ?>

                </dl>
            </section>
        </div>

        <!-- Panel Fitur Portal -->
        <div class="col-12 col-lg-7 reveal-item">
            <section class="dashboard-card h-100">

                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="stat-icon">
                        <i class="bi <?= e($config['panel_icon']) ?>" aria-hidden="true"></i>
                    </div>

                    <div>
                        <h2 class="h6 fw-bold mb-0" style="color: var(--sage-900);">
                            <?= e($config['panel_title']) ?>
                        </h2>

                        <div class="small" style="color: var(--text-muted-sage);">
                            <?= e($config['panel_subtitle']) ?>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">

                    <?php foreach ($config['features'] as $feature): ?>

                        <div class="col-12 col-md-6">
                            <div class="stat-card <?= !empty($feature['url']) ? 'position-relative stat-card-clickable' : '' ?>">
                                <div class="d-flex align-items-start gap-3">

                                    <div class="stat-icon flex-shrink-0">
                                        <i class="bi <?= e($feature['icon']) ?>" aria-hidden="true"></i>
                                    </div>

                                    <div>
                                        <h3 class="h6 fw-bold mb-1" style="color: var(--sage-900);">
                                            <?= e($feature['title']) ?>
                                        </h3>

                                        <p class="small mb-0" style="color: var(--text-muted-sage); line-height: 1.5;">
                                            <?= e($feature['desc']) ?>
                                        </p>

                                        <?php if (!empty($feature['url'])): ?>
                                            <a href="<?= e((string) $feature['url']) ?>" class="btn btn-sm portal-feature-btn mt-2 stretched-link">
                                                <span><?= e((string) ($feature['btn_label'] ?? 'Buka Fitur')) ?></span>
                                                <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>

                                </div>
                            </div>
                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="status-notice-box">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <span><?= e($config['footer_note']) ?></span>
                </div>

            </section>
        </div>

    </div>

    <?php
    render_dashboard_end('..');
}
