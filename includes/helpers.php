<?php
/**
 * Fungsi pembantu umum untuk tampilan, upload gambar, status stok, dan notifikasi.
 */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function tgl_indo(?string $date): string
{
    if (empty($date) || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $m = (int) date('n', $ts);
    return date('d', $ts) . ' ' . ($bulan[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function cover_initial(string $title): string
{
    $trimmed = trim($title);
    if ($trimmed === '') {
        return 'B';
    }
    return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
}

function cover_presets(): array
{
    return [
        'purple'  => ['label' => 'Ungu Lavender', 'css' => 'linear-gradient(135deg, #6366f1 0%, #8b5cf6 55%, #a78bfa 100%)'],
        'coral'   => ['label' => 'Koral Hangat',  'css' => 'linear-gradient(135deg, #d97757 0%, #c86d51 55%, #e8997d 100%)'],
        'ocean'   => ['label' => 'Biru Samudra',  'css' => 'linear-gradient(135deg, #2563eb 0%, #3b6ea5 55%, #60a5fa 100%)'],
        'amber'   => ['label' => 'Emas Senja',    'css' => 'linear-gradient(135deg, #b45309 0%, #d97706 55%, #f59e0b 100%)'],
        'emerald' => ['label' => 'Hijau Zamrud',  'css' => 'linear-gradient(135deg, #059669 0%, #10b981 55%, #6ee7b7 100%)'],
        'crimson' => ['label' => 'Merah Delima',  'css' => 'linear-gradient(135deg, #be123c 0%, #e11d48 55%, #fb7185 100%)'],
        'plum'    => ['label' => 'Plum Misteri',  'css' => 'linear-gradient(135deg, #701a75 0%, #9333ea 55%, #c084fc 100%)'],
        'navy'    => ['label' => 'Biru Malam',    'css' => 'linear-gradient(135deg, #1e293b 0%, #334155 55%, #475569 100%)'],
    ];
}

function cover_gradient(?string $key): string
{
    $presets = cover_presets();
    if ($key && isset($presets[$key])) {
        return $presets[$key]['css'];
    }
    return $presets['purple']['css'];
}

function render_book_cover(array $book, string $sizeClass = 'cover-md'): string
{
    $judul = (string) ($book['judul'] ?? 'Buku');
    $coverFile = trim((string) ($book['cover_gambar'] ?? ''));

    if ($coverFile !== '' && is_file(dirname(__DIR__) . '/uploads/covers/' . $coverFile)) {
        $src = e(url('uploads/covers/' . $coverFile));
        return '<div class="book-cover ' . e($sizeClass) . ' has-img"><img src="' . $src . '" alt="' . e($judul) . '"></div>';
    }

    $grad = cover_gradient($book['warna_cover'] ?? 'purple');
    $init = e(cover_initial($judul));
    return '<div class="book-cover ' . e($sizeClass) . '" style="background:' . $grad . '"><span>' . $init . '</span></div>';
}

function badge_class(string $status): string
{
    return match ($status) {
        'Tersedia', 'Dikembalikan', 'Selesai', 'Aktif' => 'badge-success',
        'Dipinjam'                                     => 'badge-info',
        'Sedang Perbaikan'                             => 'badge-warning',
        'Terlambat', 'Nonaktif'                        => 'badge-danger',
        default                                        => 'badge-neutral',
    };
}

function sync_terlambat_status(PDO $pdo): void
{
    $pdo->exec("
        UPDATE pinjam_koleksi
        SET status = 'Terlambat'
        WHERE status = 'Dipinjam' AND batas_kembali < CURDATE()
    ");
}

function sync_koleksi_status(PDO $pdo, int $idKoleksi): void
{
    $stmt = $pdo->prepare("
        UPDATE koleksi
        SET status = CASE
            WHEN status = 'Sedang Perbaikan' THEN 'Sedang Perbaikan'
            WHEN stok > 0 THEN 'Tersedia'
            ELSE 'Dipinjam'
        END
        WHERE id_koleksi = ?
    ");
    $stmt->execute([$idKoleksi]);
}

function recalculate_koleksi_rating(PDO $pdo, int $idKoleksi): void
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS cnt, AVG(rating_ulasan) AS avg_rating
        FROM pinjam_koleksi
        WHERE id_koleksi = ? AND rating_ulasan IS NOT NULL
    ");
    $stmt->execute([$idKoleksi]);
    $row = $stmt->fetch();

    if ($row && (int) $row['cnt'] > 0) {
        $upd = $pdo->prepare("UPDATE koleksi SET rating = ?, jumlah_ulasan = ? WHERE id_koleksi = ?");
        $upd->execute([round((float) $row['avg_rating'], 1), (int) $row['cnt'], $idKoleksi]);
    }
}

function upload_cover_image(array $file, ?string $oldFilename = null): array
{
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => $oldFilename, 'error' => null];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'filename' => $oldFilename, 'error' => 'Gagal mengunggah gambar cover.'];
    }

    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'filename' => $oldFilename, 'error' => 'Ukuran gambar cover maksimal 2 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extMap[$mime])) {
        return ['ok' => false, 'filename' => $oldFilename, 'error' => 'Format cover harus JPG, PNG, atau WEBP.'];
    }

    $uploadDir = dirname(__DIR__) . '/uploads/covers';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $newFilename = 'cover_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    $dest = $uploadDir . '/' . $newFilename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'filename' => $oldFilename, 'error' => 'Tidak dapat menyimpan file cover ke server.'];
    }

    if ($oldFilename) {
        delete_cover_file($oldFilename);
    }

    return ['ok' => true, 'filename' => $newFilename, 'error' => null];
}

function delete_cover_file(?string $filename): void
{
    $clean = basename((string) $filename);
    if ($clean === '') {
        return;
    }
    $path = dirname(__DIR__) . '/uploads/covers/' . $clean;
    if (is_file($path)) {
        @unlink($path);
    }
}

function notify_user(PDO $pdo, int $idTeman, ?int $idKoleksi, string $judul, string $pesan, string $tipe = 'transaksi'): void
{
    $stmt = $pdo->prepare("
        INSERT INTO notifikasi (id_teman, id_koleksi, judul, pesan, tipe)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$idTeman, $idKoleksi, $judul, $pesan, $tipe]);
}

function notify_all_peminjam(PDO $pdo, ?int $idKoleksi, string $judul, string $pesan, string $tipe = 'buku_baru'): void
{
    $users = $pdo->query("SELECT id_teman FROM teman WHERE peran = 'peminjam' AND status = 'Aktif'")->fetchAll();
    if (!$users) {
        return;
    }
    $stmt = $pdo->prepare("
        INSERT INTO notifikasi (id_teman, id_koleksi, judul, pesan, tipe)
        VALUES (?, ?, ?, ?, ?)
    ");
    foreach ($users as $u) {
        $stmt->execute([(int) $u['id_teman'], $idKoleksi, $judul, $pesan, $tipe]);
    }
}

function notify_admins(PDO $pdo, ?int $idKoleksi, string $judul, string $pesan, string $tipe = 'transaksi'): void
{
    $admins = $pdo->query("SELECT id_teman FROM teman WHERE peran = 'admin' AND status = 'Aktif'")->fetchAll();
    if (!$admins) {
        return;
    }
    $stmt = $pdo->prepare("
        INSERT INTO notifikasi (id_teman, id_koleksi, judul, pesan, tipe)
        VALUES (?, ?, ?, ?, ?)
    ");
    foreach ($admins as $a) {
        $stmt->execute([(int) $a['id_teman'], $idKoleksi, $judul, $pesan, $tipe]);
    }
}

function get_user_notifications(PDO $pdo, int $idTeman, int $limit = 8): array
{
    $stmt = $pdo->prepare("
        SELECT * FROM notifikasi
        WHERE id_teman = ?
        ORDER BY sudah_dibaca ASC, created_at DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, $idTeman, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $items = $stmt->fetchAll();

    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM notifikasi WHERE id_teman = ? AND sudah_dibaca = 0");
    $cntStmt->execute([$idTeman]);
    $unread = (int) $cntStmt->fetchColumn();

    return [
        'items'        => $items,
        'unread_count' => $unread,
    ];
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $initials .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
        }
    }
    return $initials !== '' ? $initials : 'U';
}
