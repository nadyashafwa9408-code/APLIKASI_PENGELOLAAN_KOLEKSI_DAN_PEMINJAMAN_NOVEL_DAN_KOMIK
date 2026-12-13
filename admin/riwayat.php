<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/report_helper.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'admin');
sync_terlambat_status($pdo);

$filters = parse_report_filters($_GET);
$report = fetch_riwayat_report($pdo, $filters);
$rows = $report['rows'];
$summary = $report['summary'];

$genres = $pdo->query('SELECT * FROM genre ORDER BY nama_genre ASC')->fetchAll();
$periodList = $pdo->query("SELECT DISTINCT DATE_FORMAT(tgl_pinjam, '%Y-%m') AS ym FROM pinjam_koleksi ORDER BY ym DESC")->fetchAll(PDO::FETCH_COLUMN);

$exportQuery = http_build_query($filters);

render_layout_start($pdo, $user, 'Riwayat & Laporan', 'riwayat');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">ARSIP &amp; REKAP PEMINJAMAN</div>
        <h1 class="page-title">Riwayat Peminjaman</h1>
        <p class="page-subtitle">Rekap seluruh transaksi peminjaman koleksi lengkap dengan ekspor CSV dan PDF.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('admin/export_csv.php?' . $exportQuery)) ?>" class="btn btn-outline">Export CSV</a>
        <a href="<?= e(url('admin/export_pdf.php?' . $exportQuery)) ?>" target="_blank" class="btn btn-primary">Export PDF</a>
    </div>
</div>

<div class="table-card">
    <form method="GET" action="<?= e(url('admin/riwayat.php')) ?>" class="table-toolbar">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" class="form-control" style="max-width:260px;" placeholder="Cari peminjam atau judul...">
        <div class="filter-row">
            <select name="genre" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="0">Semua Genre</option>
                <?php foreach ($genres as $g): ?>
                    <option value="<?= (int) $g['id_genre'] ?>" <?= $filters['genre'] === (int) $g['id_genre'] ? 'selected' : '' ?>><?= e($g['nama_genre']) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="status" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Dipinjam" <?= $filters['status'] === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                <option value="Terlambat" <?= $filters['status'] === 'Terlambat' ? 'selected' : '' ?>>Terlambat</option>
                <option value="Menunggu" <?= $filters['status'] === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option>
                <option value="Selesai" <?= $filters['status'] === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                <option value="Ditolak" <?= $filters['status'] === 'Ditolak' ? 'selected' : '' ?>>Ditolak</option>
            </select>

            <select name="periode" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Periode</option>
                <?php foreach ($periodList as $ym): ?>
                    <option value="<?= e($ym) ?>" <?= $filters['periode'] === $ym ? 'selected' : '' ?>>
                        <?= e(date('F Y', strtotime($ym . '-01'))) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-primary">Filter</button>
            <?php if ($filters['q'] !== '' || $filters['genre'] > 0 || $filters['status'] !== '' || $filters['periode'] !== ''): ?>
                <a href="<?= e(url('admin/riwayat.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Peminjam</th>
                    <th>Buku</th>
                    <th>Genre</th>
                    <th>Tanggal Pinjam</th>
                    <th>Tanggal Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <h3>Data tidak ditemukan</h3>
                                <p>Tidak ada transaksi yang sesuai dengan filter laporan.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $displayStatus = $r['status'] === 'Dikembalikan' ? 'Selesai' : $r['status']; ?>
                        <tr>
                            <td>
                                <div class="item-title"><?= e($r['nama_peminjam']) ?></div>
                                <div class="item-sub"><?= e($r['no_hp']) ?></div>
                            </td>
                            <td>
                                <div class="item-cell">
                                    <?= render_book_cover($r, 'cover-sm') ?>
                                    <div>
                                        <div class="item-title"><?= e($r['judul']) ?></div>
                                        <div class="item-sub"><?= e($r['penulis']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge badge-neutral"><?= e($r['nama_genre']) ?></span></td>
                            <td><?= e(tgl_indo($r['tgl_pinjam'])) ?></td>
                            <td><?= e(tgl_indo($r['tgl_kembali'])) ?></td>
                            <td><span class="badge <?= e(badge_class($displayStatus)) ?>"><?= e($displayStatus) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="summary-strip">
        <span>Total Transaksi: <strong><?= $summary['total'] ?></strong></span>
        <span>Sedang Dipinjam: <strong><?= $summary['dipinjam'] ?></strong></span>
        <span>Terlambat: <strong><?= $summary['terlambat'] ?></strong></span>
        <span>Menunggu: <strong><?= $summary['menunggu'] ?></strong></span>
        <span>Selesai: <strong><?= $summary['selesai'] ?></strong></span>
    </div>
</div>

<?php render_layout_end(); ?>
