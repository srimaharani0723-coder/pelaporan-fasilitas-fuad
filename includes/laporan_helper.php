<?php
/**
 * Helper Pengajuan & Pengelolaan Laporan Kerusakan Fasilitas
 * Mengikuti struktur tabel `laporan` dan `riwayat_laporan` pada db_pelaporan_fuad.
 */

declare(strict_types=1);

const LAPORAN_STATUS_INITIAL = 'menunggu_verifikasi';
const LAPORAN_MAX_FOTO_BYTES = 2 * 1024 * 1024; // 2 MB

/**
 * Daftar kategori kerusakan fasilitas kampus FUAD UINSI Samarinda.
 *
 * @return array<int, string>
 */
function laporan_kategori_options(): array
{
    return [
        'Kelistrikan & Penerangan',
        'AC & Pendingin Ruangan',
        'Proyektor & Perangkat Multimedia',
        'Meubelair (Meja, Kursi, Papan Tulis)',
        'Pintu, Jendela & Bangunan',
        'Sanitasi & Toilet',
        'Jaringan Internet & Wi-Fi',
        'Fasilitas Lainnya',
    ];
}

/**
 * Daftar seluruh nilai ENUM status yang valid pada tabel `laporan`.
 *
 * @return array<int, string>
 */
function laporan_all_statuses(): array
{
    return [
        'menunggu_verifikasi',
        'terverifikasi',
        'dijadwalkan',
        'dikerjakan',
        'selesai',
        'ditolak',
    ];
}

/**
 * Pemetaan nilai ENUM status tabel `laporan` ke label dan class badge UI.
 *
 * @return array{label: string, class: string}
 */
function laporan_status_meta(string $status): array
{
    $map = [
        'menunggu_verifikasi' => ['label' => 'Menunggu Verifikasi', 'class' => 'is-pending'],
        'ditolak'             => ['label' => 'Ditolak', 'class' => 'is-ditolak'],
        'terverifikasi'       => ['label' => 'Terverifikasi', 'class' => 'is-terverifikasi'],
        'dijadwalkan'         => ['label' => 'Dijadwalkan', 'class' => 'is-dijadwalkan'],
        'dikerjakan'          => ['label' => 'Dikerjakan', 'class' => 'is-dikerjakan'],
        'selesai'             => ['label' => 'Selesai', 'class' => 'is-aktif'],
    ];

    return $map[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'class' => 'is-pending'];
}

/**
 * Memperbarui status laporan dan mencatatnya ke tabel `riwayat_laporan` dalam satu transaksi.
 *
 * @return array{ok: bool, kode_laporan?: string, error?: string}
 */
function update_laporan_status(PDO $pdo, int $laporanId, int $petugasId, string $statusBaru, string $catatan = ''): array
{
    if ($laporanId <= 0 || !in_array($statusBaru, laporan_all_statuses(), true)) {
        return ['ok' => false, 'error' => 'Data atau status laporan tidak valid.'];
    }

    $catatanBersih = trim($catatan);
    if ($catatanBersih === '') {
        $meta = laporan_status_meta($statusBaru);
        $catatanBersih = 'Status laporan diperbarui menjadi ' . $meta['label'] . '.';
    }

    if (mb_strlen($catatanBersih) > 2000) {
        $catatanBersih = mb_substr($catatanBersih, 0, 2000);
    }

    try {
        $pdo->beginTransaction();

        $selectStmt = $pdo->prepare(
            'SELECT id, kode_laporan, status FROM laporan WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $selectStmt->execute([':id' => $laporanId]);
        $existing = $selectStmt->fetch();

        if (!$existing) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Laporan tidak ditemukan.'];
        }

        $statusSebelumnya = (string) $existing['status'];

        $updateStmt = $pdo->prepare(
            'UPDATE laporan
             SET status = :status,
                 petugas_id = :petugas_id,
                 catatan_petugas = :catatan_petugas
             WHERE id = :id'
        );
        $updateStmt->execute([
            ':status'          => $statusBaru,
            ':petugas_id'      => $petugasId,
            ':catatan_petugas' => $catatanBersih,
            ':id'              => $laporanId,
        ]);

        $riwayatStmt = $pdo->prepare(
            'INSERT INTO riwayat_laporan (
                laporan_id, status_sebelumnya, status_baru, catatan, diubah_oleh
            ) VALUES (
                :laporan_id, :status_sebelumnya, :status_baru, :catatan, :diubah_oleh
            )'
        );
        $riwayatStmt->execute([
            ':laporan_id'        => $laporanId,
            ':status_sebelumnya' => $statusSebelumnya,
            ':status_baru'       => $statusBaru,
            ':catatan'           => $catatanBersih,
            ':diubah_oleh'       => $petugasId,
        ]);

        $pdo->commit();

        return [
            'ok'           => true,
            'kode_laporan' => (string) $existing['kode_laporan'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Gagal memperbarui status laporan ke database.'];
    }
}

/**
 * Menghasilkan kode laporan unik dengan format LAP-YYYYMMDD-XXXXXX (maks 30 karakter).
 */
function generate_kode_laporan(PDO $pdo): string
{
    $checkStmt = $pdo->prepare('SELECT 1 FROM laporan WHERE kode_laporan = :kode LIMIT 1');

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $kode = 'LAP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $checkStmt->execute([':kode' => $kode]);
        if (!$checkStmt->fetchColumn()) {
            return $kode;
        }
    }

    throw new RuntimeException('Gagal menghasilkan kode laporan unik.');
}

/**
 * Memvalidasi jenis, ukuran, dan isi file foto lalu menyimpannya ke folder tujuan.
 *
 * @return array{ok: bool, filename?: string, error?: string}
 */
function validate_and_save_laporan_foto(array $file, string $uploadDir): array
{
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Foto kerusakan wajib diunggah.'];
    }

    if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran foto melebihi batas maksimal 2 MB.'];
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Terjadi kesalahan saat mengunggah foto kerusakan.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Berkas foto unggahan tidak valid.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > LAPORAN_MAX_FOTO_BYTES) {
        return ['ok' => false, 'error' => 'Ukuran foto harus lebih dari 0 byte dan maksimal 2 MB.'];
    }

    $originalExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedOriginalExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($originalExt, $allowedOriginalExts, true)) {
        return ['ok' => false, 'error' => 'Format file foto harus berupa JPG, JPEG, PNG, atau WEBP.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo ? finfo_file($finfo, $tmpPath) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!is_string($mimeType) || !isset($mimeToExt[$mimeType])) {
        return ['ok' => false, 'error' => 'Jenis file tidak diizinkan. Gunakan gambar JPG, PNG, atau WEBP yang valid.'];
    }

    $imageInfo = @getimagesize($tmpPath);
    if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
        return ['ok' => false, 'error' => 'File yang diunggah bukan gambar yang valid atau file rusak.'];
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['ok' => false, 'error' => 'Direktori penyimpanan foto tidak dapat dibuat.'];
    }

    $safeFilename = 'laporan-' . date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $mimeToExt[$mimeType];
    $destination = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $safeFilename;

    if (!move_uploaded_file($tmpPath, $destination)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan foto kerusakan ke server.'];
    }

    return ['ok' => true, 'filename' => $safeFilename];
}
