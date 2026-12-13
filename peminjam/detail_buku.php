<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

$id = (int) ($_GET['id'] ?? $_POST['id_koleksi'] ?? 0);
$stmt = $pdo->prepare('SELECT k.*, g.nama_genre FROM koleksi k JOIN genre g ON g.id_genre = k.id_genre WHERE k.id_koleksi = ?');
$stmt->execute([$id]);
$book = $stmt->fetch();

if (!$book) {
    set_flash('error', 'Data buku tidak ditemukan.');
    redirect('peminjam/cari.php');
}

// Proses pengajuan peminjaman oleh peminjam
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajukan_pinjam') {
    if (!verify_csrf()) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('peminjam/detail_buku.php?id=' . $id);
    }

    $tglPinjam = trim((string) ($_POST['tgl_pinjam'] ?? date('Y-m-d')));
    $batasKembali = trim((string) ($_POST['batas_kembali'] ?? ''));
    $catatan = trim((string) ($_POST['catatan'] ?? ''));

    // Cek apakah peminjam sudah memiliki pengajuan aktif untuk buku yang sama
    $dupCheck = $pdo->prepare("
        SELECT COUNT(*) FROM pinjam_koleksi
        WHERE id_teman = ? AND id_koleksi = ? AND status IN ('Menunggu', 'Dipinjam', 'Terlambat')
    ");
    $dupCheck->execute([(int) $user['id_teman'], $id]);

    if ((int) $book['stok'] <= 0 || $book['status'] !== 'Tersedia') {
        set_flash('error', 'Maaf, stok buku ini sedang kosong / dipinjam semua.');
    } elseif ((int) $dupCheck->fetchColumn() > 0) {
        set_flash('warning', 'Anda masih memiliki pengajuan atau peminjaman aktif untuk buku ini.');
    } elseif ($tglPinjam === '' || $batasKembali === '') {
        set_flash('error', 'Tanggal pinjam dan batas kembali wajib dipilih.');
    } elseif ($batasKembali < $tglPinjam) {
        set_flash('error', 'Batas kembali tidak boleh lebih awal dari tanggal pinjam.');
    } else {
        $ins = $pdo->prepare("
            INSERT INTO pinjam_koleksi (id_koleksi, id_teman, tgl_pinjam, batas_kembali, status, catatan)
            VALUES (?, ?, ?, ?, 'Menunggu', ?)
        ");
        $ins->execute([$id, (int) $user['id_teman'], $tglPinjam, $batasKembali, $catatan !== '' ? $catatan : null]);

        notify_admins(
            $pdo,
            $id,
            'Pengajuan Peminjaman Baru',
            $user['nama'] . ' mengajukan peminjaman "' . $book['judul'] . '" hingga ' . tgl_indo($batasKembali) . '.',
            'transaksi'
        );

        set_flash('success', 'Pengajuan peminjaman berhasil dikirim dan menunggu persetujuan Admin.');
        redirect('peminjam/peminjaman.php');
    }

    redirect('peminjam/detail_buku.php?id=' . $id);
}

$wlStmt = $pdo->prepare('SELECT 1 FROM wishlist WHERE id_teman = ? AND id_koleksi = ?');
$wlStmt->execute([(int) $user['id_teman'], $id]);
$inWishlist = (bool) $wlStmt->fetchColumn();

$revStmt = $pdo->prepare("
    SELECT p.rating_ulasan, p.ulasan, p.tgl_kembali, t.nama
    FROM pinjam_koleksi p
    JOIN teman t ON t.id_teman = p.id_teman
    WHERE p.id_koleksi = ? AND p.rating_ulasan IS NOT NULL
    ORDER BY p.id_pinjam DESC
    LIMIT 6
");
$revStmt->execute([$id]);
$reviews = $revStmt->fetchAll();

$isAvailable = ((int) $book['stok']) > 0 && $book['status'] === 'Tersedia';

render_layout_start($pdo, $user, $book['judul'], 'cari');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">DETAIL KOLEKSI</div>
        <h1 class="page-title"><?= e($book['judul']) ?></h1>
    </div>
    <a href="<?= e(url('peminjam/cari.php')) ?>" class="btn btn-outline">&lsaquo; Kembali ke Katalog</a>
</div>

<div class="card" style="margin-bottom:20px;">
    <div class="detail-book-grid">
        <div>
            <?= render_book_cover($book, 'cover-detail') ?>
            <div style="margin-top:12px;display:flex;gap:8px;">
                <form action="<?= e(url('actions/wishlist_toggle.php')) ?>" method="POST" style="width:100%;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id_koleksi" value="<?= (int) $book['id_koleksi'] ?>">
                    <button type="submit" class="btn btn-outline btn-block">
                        <?= $inWishlist ? '&#9829; Tersimpan di Wishlist' : '&#9825; Simpan ke Wishlist' ?>
                    </button>
                </form>
            </div>
        </div>

        <div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                <span class="badge badge-info"><?= e($book['nama_genre']) ?></span>
                <span class="badge badge-neutral"><?= e($book['jenis']) ?></span>
                <span class="badge <?= badge_class($isAvailable ? 'Tersedia' : 'Dipinjam') ?>">
                    <?= $isAvailable ? 'Tersedia (' . (int) $book['stok'] . ' eksemplar)' : 'Stok Habis / Dipinjam' ?>
                </span>
            </div>

            <h2 style="font-size:24px;font-weight:800;"><?= e($book['judul']) ?></h2>
            <p style="color:var(--text-muted);margin-bottom:10px;">
                oleh <strong><?= e($book['penulis']) ?></strong> &middot;
                <span style="color:#f59e0b;font-weight:700;">&#9733; <?= e(number_format((float) $book['rating'], 1)) ?></span>
                (<?= (int) $book['jumlah_ulasan'] ?> ulasan)
            </p>

            <p style="color:#374151;margin-bottom:16px;">
                <?= e($book['deskripsi'] ?: 'Belum ada sinopsis untuk koleksi ini.') ?>
            </p>

            <div class="spec-grid">
                <div class="spec-box"><span>Penerbit</span><strong><?= e($book['penerbit']) ?></strong></div>
                <div class="spec-box"><span>Volume / Seri</span><strong><?= e($book['volume']) ?></strong></div>
                <div class="spec-box"><span>Tahun Terbit</span><strong><?= e((string) $book['tahun']) ?></strong></div>
                <div class="spec-box"><span>Kondisi Fisik</span><strong><?= e($book['kondisi']) ?></strong></div>
                <div class="spec-box"><span>Stok Tersedia</span><strong><?= (int) $book['stok'] ?> eksemplar</strong></div>
                <div class="spec-box"><span>Status</span><strong><?= e($book['status']) ?></strong></div>
            </div>

            <?php if ($isAvailable): ?>
                <form method="POST" action="<?= e(url('peminjam/detail_buku.php?id=' . (int) $book['id_koleksi'])) ?>" style="background:#f9fafb;border:1px solid var(--border-color);border-radius:14px;padding:18px;margin-top:16px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="ajukan_pinjam">
                    <input type="hidden" name="id_koleksi" value="<?= (int) $book['id_koleksi'] ?>">
                    <h3 style="font-size:15px;font-weight:800;margin-bottom:12px;">Ajukan Peminjaman Buku</h3>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Tanggal Pinjam <span class="req">*</span></label>
                            <input type="date" name="tgl_pinjam" id="tglPinjamInput" class="form-control" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Pilih Durasi Cepat</label>
                            <select id="durasiSelect" class="form-control" onchange="applyDuration()">
                                <option value="3">3 Hari</option>
                                <option value="7" selected>7 Hari (Standar)</option>
                                <option value="14">14 Hari</option>
                                <option value="custom">Pilih Tanggal Sendiri</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Batas Kembali <span class="req">*</span></label>
                            <input type="date" name="batas_kembali" id="batasKembaliInput" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Catatan untuk Admin (opsional)</label>
                            <input type="text" name="catatan" class="form-control" placeholder="Mis. diambil sepulang kuliah">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Ajukan Peminjaman</button>
                </form>
            <?php else: ?>
                <div class="flash-alert flash-warning" style="margin-top:16px;margin-bottom:0;">
                    <span>Buku ini sedang dipinjam semua. Simpan ke Wishlist agar mudah dicek kembali nanti.</span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="panel-header">
        <h3>Ulasan Peminjam</h3>
    </div>
    <?php if (empty($reviews)): ?>
        <p style="color:var(--text-muted);">Belum ada ulasan tertulis dari peminjam untuk buku ini.</p>
    <?php else: ?>
        <?php foreach ($reviews as $rev): ?>
            <div class="list-row">
                <div>
                    <div class="item-title"><?= e($rev['nama']) ?> &middot; <span style="color:#f59e0b;">&#9733; <?= (int) $rev['rating_ulasan'] ?>/5</span></div>
                    <div class="item-sub"><?= e($rev['ulasan'] ?: 'Tidak ada komentar.') ?></div>
                </div>
                <span style="font-size:12px;color:var(--text-muted);"><?= e(tgl_indo($rev['tgl_kembali'])) ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function applyDuration() {
    const startEl = document.getElementById('tglPinjamInput');
    const durEl = document.getElementById('durasiSelect');
    const endEl = document.getElementById('batasKembaliInput');
    if (!startEl || !durEl || !endEl || durEl.value === 'custom') return;
    const base = new Date(startEl.value || new Date().toISOString().slice(0, 10));
    base.setDate(base.getDate() + parseInt(durEl.value, 10));
    endEl.value = base.toISOString().slice(0, 10);
}
document.getElementById('tglPinjamInput')?.addEventListener('change', applyDuration);
</script>

<?php render_layout_end(); ?>
