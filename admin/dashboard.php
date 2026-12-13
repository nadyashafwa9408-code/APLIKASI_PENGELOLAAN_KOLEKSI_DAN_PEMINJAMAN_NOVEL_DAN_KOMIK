<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'admin');
sync_terlambat_status($pdo);

$koleksiStats = $pdo->query("
    SELECT
        COUNT(*) AS total_judul,
        COALESCE(SUM(stok), 0) AS total_eksemplar,
        SUM(CASE WHEN stok > 0 AND status = 'Tersedia' THEN 1 ELSE 0 END) AS judul_tersedia
    FROM koleksi
")->fetch();

$loanStats = $pdo->query("
    SELECT
        SUM(CASE WHEN status = 'Dipinjam' THEN 1 ELSE 0 END) AS sedang_dipinjam,
        SUM(CASE WHEN status = 'Terlambat' THEN 1 ELSE 0 END) AS terlambat,
        SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) AS menunggu
    FROM pinjam_koleksi
")->fetch();

$popularBooks = $pdo->query("
    SELECT k.*, COUNT(p.id_pinjam) AS total_pinjam
    FROM koleksi k
    LEFT JOIN pinjam_koleksi p ON p.id_koleksi = k.id_koleksi AND p.status != 'Ditolak'
    GROUP BY k.id_koleksi
    ORDER BY total_pinjam DESC, k.rating DESC
    LIMIT 4
")->fetchAll();

$recentLoans = $pdo->query("
    SELECT p.*, k.judul, t.nama AS nama_peminjam
    FROM pinjam_koleksi p
    JOIN koleksi k ON k.id_koleksi = p.id_koleksi
    JOIN teman t ON t.id_teman = p.id_teman
    ORDER BY p.created_at DESC, p.id_pinjam DESC
    LIMIT 4
")->fetchAll();

$genreInsights = $pdo->query("
    SELECT g.nama_genre, COUNT(p.id_pinjam) AS jumlah_pinjam
    FROM genre g
    LEFT JOIN koleksi k ON k.id_genre = g.id_genre
    LEFT JOIN pinjam_koleksi p ON p.id_koleksi = k.id_koleksi AND p.status != 'Ditolak'
    GROUP BY g.id_genre
    ORDER BY jumlah_pinjam DESC, g.nama_genre ASC
    LIMIT 7
")->fetchAll();

$topGenreName = $genreInsights[0]['nama_genre'] ?? 'Fiksi';
$maxGenreLoan = max(1, (int) ($genreInsights[0]['jumlah_pinjam'] ?? 1));

$totalJudul = (int) ($koleksiStats['total_judul'] ?? 0);
$judulTersedia = (int) ($koleksiStats['judul_tersedia'] ?? 0);
$persenTersedia = $totalJudul > 0 ? round(($judulTersedia / $totalJudul) * 100) : 0;

render_layout_start($pdo, $user, 'Dashboard Admin', 'dashboard');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">RINGKASAN HARI INI</div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Halo, selamat datang kembali, <?= e($user['nama']) ?>.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('admin/buku.php')) ?>" class="btn btn-outline">Kelola Buku</a>
        <a href="<?= e(url('admin/peminjaman.php')) ?>" class="btn btn-primary">Cek Peminjaman</a>
    </div>
</div>

<div class="stats-grid-4">
    <div class="stat-card">
        <span class="stat-icon purple">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16"/></svg>
        </span>
        <div>
            <div class="stat-label">Total koleksi</div>
            <div class="stat-value"><?= $totalJudul ?></div>
            <div class="stat-sub"><?= (int) ($koleksiStats['total_eksemplar'] ?? 0) ?> eksemplar tersedia</div>
        </div>
    </div>

    <div class="stat-card">
        <span class="stat-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 13 4 4L19 7"/></svg>
        </span>
        <div>
            <div class="stat-label">Buku tersedia</div>
            <div class="stat-value"><?= $judulTersedia ?></div>
            <div class="stat-sub"><?= $persenTersedia ?>% dari judul koleksi</div>
        </div>
    </div>

    <div class="stat-card">
        <span class="stat-icon amber">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        </span>
        <div>
            <div class="stat-label">Sedang dipinjam</div>
            <div class="stat-value"><?= (int) ($loanStats['sedang_dipinjam'] ?? 0) ?></div>
            <div class="stat-sub"><?= (int) ($loanStats['menunggu'] ?? 0) ?> pengajuan menunggu</div>
        </div>
    </div>

    <div class="stat-card">
        <span class="stat-icon red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
        </span>
        <div>
            <div class="stat-label">Terlambat</div>
            <div class="stat-value"><?= (int) ($loanStats['terlambat'] ?? 0) ?></div>
            <div class="stat-sub">Perlu ditindaklanjuti</div>
        </div>
    </div>
</div>

<div class="dashboard-split">
    <div class="card">
        <div class="panel-header">
            <div>
                <h3>Buku terpopuler</h3>
                <div class="item-sub">Paling sering dipinjam</div>
            </div>
            <a href="<?= e(url('admin/buku.php')) ?>" class="link-more">Lihat semua &rsaquo;</a>
        </div>

        <?php foreach ($popularBooks as $idx => $pb): ?>
            <div class="list-row">
                <div class="item-cell">
                    <span class="rank-num"><?= $idx + 1 ?></span>
                    <?= render_book_cover($pb, 'cover-sm') ?>
                    <div>
                        <div class="item-title"><?= e($pb['judul']) ?></div>
                        <div class="item-sub"><?= (int) $pb['total_pinjam'] ?> kali dipinjam</div>
                    </div>
                </div>
                <span class="badge <?= $pb['jenis'] === 'Komik' ? 'badge-neutral' : 'badge-info' ?>">
                    <?= e(strtolower($pb['jenis'])) ?>
                </span>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <div class="panel-header">
            <div>
                <h3>Peminjaman terbaru</h3>
                <div class="item-sub">Aktivitas yang perlu dipantau</div>
            </div>
            <a href="<?= e(url('admin/peminjaman.php')) ?>" class="link-more">Lihat semua &rsaquo;</a>
        </div>

        <?php if (empty($recentLoans)): ?>
            <p style="color:var(--text-muted);">Belum ada aktivitas peminjaman.</p>
        <?php else: ?>
            <?php foreach ($recentLoans as $rl): ?>
                <div class="list-row">
                    <div class="item-cell">
                        <span class="stat-icon purple" style="width:38px;height:38px;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/></svg>
                        </span>
                        <div>
                            <div class="item-title"><?= e($rl['nama_peminjam']) ?></div>
                            <div class="item-sub"><?= e($rl['judul']) ?></div>
                        </div>
                    </div>
                    <div style="text-align:right;">
                        <span class="badge <?= e(badge_class($rl['status'])) ?>"><?= e($rl['status']) ?></span>
                        <div class="item-sub" style="margin-top:3px;"><?= e(tgl_indo($rl['tgl_pinjam'])) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="insight-banner">
    <div>
        <div class="page-kicker">WAWASAN KOLEKSI</div>
        <h3 style="font-size:18px;font-weight:800;margin-bottom:4px;">Genre <?= e($topGenreName) ?> paling diminati</h3>
        <p style="color:var(--text-muted);font-size:13.5px;">Berdasarkan riwayat peminjaman aktif dan selesai di basis data Buku.in.</p>
    </div>
    <div class="mini-bars" aria-label="Grafik popularitas genre">
        <?php foreach ($genreInsights as $gi): ?>
            <?php $h = max(16, (int) round(((int) $gi['jumlah_pinjam'] / $maxGenreLoan) * 54)); ?>
            <div class="mini-bar" style="height:<?= $h ?>px;" title="<?= e($gi['nama_genre']) ?>: <?= (int) $gi['jumlah_pinjam'] ?> peminjaman"></div>
        <?php endforeach; ?>
    </div>
</div>

<?php render_layout_end(); ?>
