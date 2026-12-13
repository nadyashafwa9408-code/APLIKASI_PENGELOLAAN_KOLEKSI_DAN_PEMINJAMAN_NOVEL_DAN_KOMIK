<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

$q = trim((string) ($_GET['q'] ?? ''));
$periode = trim((string) ($_GET['periode'] ?? ''));

$periods = $pdo->prepare("
    SELECT DISTINCT DATE_FORMAT(tgl_pinjam, '%Y-%m') AS ym
    FROM pinjam_koleksi
    WHERE id_teman = ?
    ORDER BY ym DESC
");
$periods->execute([(int) $user['id_teman']]);
$periodList = $periods->fetchAll(PDO::FETCH_COLUMN);

$where = ['p.id_teman = ?'];
$params = [(int) $user['id_teman']];

if ($q !== '') {
    $where[] = '(k.judul LIKE ? OR k.penulis LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}

if ($periode !== '' && preg_match('/^\d{4}-\d{2}$/', $periode)) {
    $where[] = "DATE_FORMAT(p.tgl_pinjam, '%Y-%m') = ?";
    $params[] = $periode;
}

$stmt = $pdo->prepare("
    SELECT p.*, k.judul, k.penulis, k.cover_gambar, k.warna_cover
    FROM pinjam_koleksi p
    JOIN koleksi k ON k.id_koleksi = p.id_koleksi
    WHERE " . implode(' AND ', $where) . "
    ORDER BY p.tgl_pinjam DESC, p.id_pinjam DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

render_layout_start($pdo, $user, 'Riwayat Peminjaman', 'riwayat');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">ARSIP PEMINJAMAN</div>
        <h1 class="page-title">Riwayat Peminjaman</h1>
        <p class="page-subtitle">Lihat kembali buku-buku yang pernah Anda pinjam.</p>
    </div>
</div>

<div class="table-card">
    <form method="GET" action="<?= e(url('peminjam/riwayat.php')) ?>" class="table-toolbar">
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control" style="max-width:340px;" placeholder="Cari dalam riwayat...">
        <div class="filter-row">
            <select name="periode" class="form-control" style="width:auto;min-width:170px;" onchange="this.form.submit()">
                <option value="">Semua Periode</option>
                <?php foreach ($periodList as $ym): ?>
                    <option value="<?= e($ym) ?>" <?= $periode === $ym ? 'selected' : '' ?>>
                        <?= e(date('F Y', strtotime($ym . '-01'))) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <?php if ($q !== '' || $periode !== ''): ?>
                <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Buku</th>
                    <th>Tanggal Pinjam</th>
                    <th>Tanggal Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="4">
                            <div class="empty-state">
                                <h3>Data tidak ditemukan</h3>
                                <p>Belum ada riwayat peminjaman yang sesuai dengan filter.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $displayStatus = $r['status'] === 'Dikembalikan' ? 'Selesai' : $r['status']; ?>
                        <tr>
                            <td>
                                <div class="item-cell">
                                    <?= render_book_cover($r, 'cover-sm') ?>
                                    <div>
                                        <a href="<?= e(url('peminjam/detail_buku.php?id=' . (int) $r['id_koleksi'])) ?>" class="item-title"><?= e($r['judul']) ?></a>
                                        <div class="item-sub"><?= e($r['penulis']) ?></div>
                                    </div>
                                </div>
                            </td>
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
        <span>Total riwayat ditampilkan: <strong><?= count($rows) ?></strong> transaksi</span>
    </div>
</div>

<?php render_layout_end(); ?>
