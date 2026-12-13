<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

$stmt = $pdo->prepare("
    SELECT w.id_wishlist, k.*, g.nama_genre
    FROM wishlist w
    JOIN koleksi k ON k.id_koleksi = w.id_koleksi
    JOIN genre g ON g.id_genre = k.id_genre
    WHERE w.id_teman = ?
    ORDER BY w.created_at DESC
");
$stmt->execute([(int) $user['id_teman']]);
$items = $stmt->fetchAll();

render_layout_start($pdo, $user, 'Wishlist', 'wishlist');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">KOLEKSI SAYA</div>
        <h1 class="page-title">Wishlist</h1>
        <p class="page-subtitle">Buku yang Anda simpan untuk dibaca nanti.</p>
    </div>
    <a href="<?= e(url('peminjam/cari.php')) ?>" class="btn btn-outline">Jelajahi Koleksi</a>
</div>

<?php if (empty($items)): ?>
    <div class="card empty-state">
        <h3>Wishlist masih kosong</h3>
        <p>Tekan ikon hati pada katalog buku untuk menyimpan buku favorit Anda ke sini.</p>
        <a href="<?= e(url('peminjam/cari.php')) ?>" class="btn btn-primary" style="margin-top:12px;">Cari Buku</a>
    </div>
<?php else: ?>
    <div class="wishlist-list">
        <?php foreach ($items as $item): ?>
            <?php $isAvailable = ((int) $item['stok']) > 0 && $item['status'] === 'Tersedia'; ?>
            <div class="wishlist-item">
                <div class="item-cell">
                    <?= render_book_cover($item, 'cover-md') ?>
                    <div>
                        <div class="item-title"><?= e($item['judul']) ?></div>
                        <div class="item-sub" style="margin-bottom:6px;"><?= e($item['penulis']) ?></div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <span class="badge badge-neutral"><?= e($item['nama_genre']) ?></span>
                            <span class="badge <?= badge_class($isAvailable ? 'Tersedia' : 'Dipinjam') ?>">
                                <?= $isAvailable ? 'Tersedia' : 'Dipinjam' ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="action-group">
                    <a href="<?= e(url('peminjam/detail_buku.php?id=' . (int) $item['id_koleksi'])) ?>" class="btn btn-outline btn-sm">Lihat Detail</a>
                    <form action="<?= e(url('actions/wishlist_toggle.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id_koleksi" value="<?= (int) $item['id_koleksi'] ?>">
                        <button type="submit" class="btn btn-outline btn-sm" style="color:#ef4444;" data-confirm="Hapus buku ini dari Wishlist?" title="Hapus">Hapus</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_layout_end(); ?>
