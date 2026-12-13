<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('peminjam/peminjaman.php');
    }

    $action = $_POST['action'] ?? '';
    $idPinjam = (int) ($_POST['id_pinjam'] ?? 0);

    if ($action === 'batal' && $idPinjam > 0) {
        $del = $pdo->prepare("DELETE FROM pinjam_koleksi WHERE id_pinjam = ? AND id_teman = ? AND status = 'Menunggu'");
        $del->execute([$idPinjam, (int) $user['id_teman']]);
        if ($del->rowCount() > 0) {
            set_flash('success', 'Pengajuan peminjaman berhasil dibatalkan.');
        } else {
            set_flash('error', 'Hanya pengajuan berstatus Menunggu yang dapat dibatalkan.');
        }
        redirect('peminjam/peminjaman.php');
    }

    if ($action === 'beri_ulasan' && $idPinjam > 0) {
        $rating = (int) ($_POST['rating_ulasan'] ?? 0);
        $ulasan = trim((string) ($_POST['ulasan'] ?? ''));

        $check = $pdo->prepare("SELECT id_koleksi FROM pinjam_koleksi WHERE id_pinjam = ? AND id_teman = ? AND status = 'Dikembalikan'");
        $check->execute([$idPinjam, (int) $user['id_teman']]);
        $row = $check->fetch();

        if (!$row) {
            set_flash('error', 'Ulasan hanya dapat diberikan setelah buku dikembalikan.');
        } elseif ($rating < 1 || $rating > 5) {
            set_flash('error', 'Pilih rating antara 1 sampai 5 bintang.');
        } else {
            $upd = $pdo->prepare('UPDATE pinjam_koleksi SET rating_ulasan = ?, ulasan = ? WHERE id_pinjam = ?');
            $upd->execute([$rating, $ulasan !== '' ? $ulasan : null, $idPinjam]);
            recalculate_koleksi_rating($pdo, (int) $row['id_koleksi']);
            set_flash('success', 'Terima kasih! Rating dan ulasan Anda telah disimpan.');
        }
        redirect('peminjam/peminjaman.php');
    }
}

$tab = trim((string) ($_GET['tab'] ?? 'Semua'));
$validTabs = ['Semua', 'Dipinjam', 'Menunggu', 'Terlambat', 'Selesai'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'Semua';
}

$where = ['p.id_teman = ?'];
$params = [(int) $user['id_teman']];

if ($tab === 'Selesai') {
    $where[] = "p.status = 'Dikembalikan'";
} elseif ($tab !== 'Semua') {
    $where[] = 'p.status = ?';
    $params[] = $tab;
}

$stmt = $pdo->prepare("
    SELECT p.*, k.judul, k.penulis, k.cover_gambar, k.warna_cover
    FROM pinjam_koleksi p
    JOIN koleksi k ON k.id_koleksi = p.id_koleksi
    WHERE " . implode(' AND ', $where) . "
    ORDER BY p.created_at DESC, p.id_pinjam DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

render_layout_start($pdo, $user, 'Status Peminjaman', 'peminjaman');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">AKTIVITAS SAYA</div>
        <h1 class="page-title">Status Peminjaman</h1>
        <p class="page-subtitle">Pantau proses dan tenggat buku yang Anda pinjam.</p>
    </div>
    <a href="<?= e(url('peminjam/cari.php')) ?>" class="btn btn-primary">+ Pinjam Buku</a>
</div>

<div class="chip-row" style="margin-bottom:18px;">
    <?php foreach ($validTabs as $t): ?>
        <a href="<?= e(url('peminjam/peminjaman.php?tab=' . urlencode($t))) ?>"
           class="chip <?= $tab === $t ? 'active' : '' ?>"><?= e($t) ?></a>
    <?php endforeach; ?>
</div>

<div class="table-card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Judul Buku</th>
                    <th>Tanggal Pinjam</th>
                    <th>Batas Kembali</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <h3>Data tidak ditemukan</h3>
                                <p>Belum ada transaksi peminjaman pada kategori ini.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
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
                            <td><?= e(tgl_indo($r['batas_kembali'])) ?></td>
                            <td><span class="badge <?= e(badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                            <td>
                                <?php if ($r['status'] === 'Menunggu'): ?>
                                    <form method="POST" action="<?= e(url('peminjam/peminjaman.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="batal">
                                        <input type="hidden" name="id_pinjam" value="<?= (int) $r['id_pinjam'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" data-confirm="Batalkan pengajuan peminjaman buku ini?">Batalkan</button>
                                    </form>
                                <?php elseif ($r['status'] === 'Dikembalikan' && empty($r['rating_ulasan'])): ?>
                                    <button type="button" class="btn btn-outline btn-sm"
                                            onclick="openReviewModal(<?= (int) $r['id_pinjam'] ?>, <?= e(json_encode($r['judul'])) ?>)">
                                        Beri Rating
                                    </button>
                                <?php elseif (!empty($r['rating_ulasan'])): ?>
                                    <span style="color:#f59e0b;font-weight:700;">&#9733; <?= (int) $r['rating_ulasan'] ?>/5</span>
                                <?php else: ?>
                                    <a href="<?= e(url('peminjam/detail_buku.php?id=' . (int) $r['id_koleksi'])) ?>" class="btn btn-outline btn-sm">Detail Buku</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Beri Rating & Ulasan -->
<div class="modal-overlay" id="reviewModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3>Beri Rating Buku</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('peminjam/peminjaman.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="beri_ulasan">
            <input type="hidden" name="id_pinjam" id="reviewPinjamId">
            <div class="modal-body">
                <p id="reviewBookTitle" style="font-weight:700;margin-bottom:14px;"></p>
                <div class="form-group">
                    <label class="form-label">Rating <span class="req">*</span></label>
                    <select name="rating_ulasan" class="form-control" required>
                        <option value="5">5 - Sangat Bagus</option>
                        <option value="4">4 - Bagus</option>
                        <option value="3">3 - Cukup</option>
                        <option value="2">2 - Kurang</option>
                        <option value="1">1 - Buruk</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Ulasan Singkat (opsional)</label>
                    <textarea name="ulasan" class="form-control" rows="3" placeholder="Bagikan kesan Anda setelah membaca buku ini..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Kirim Rating</button>
            </div>
        </form>
    </div>
</div>

<script>
function openReviewModal(idPinjam, judul) {
    document.getElementById('reviewPinjamId').value = idPinjam;
    document.getElementById('reviewBookTitle').textContent = judul;
    document.getElementById('reviewModal').classList.add('open');
}
</script>

<?php render_layout_end(); ?>
