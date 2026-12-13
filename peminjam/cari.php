<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/components.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

$q = trim((string) ($_GET['q'] ?? ''));
$genreId = (int) ($_GET['genre'] ?? 0);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$sort = trim((string) ($_GET['sort'] ?? 'terpopuler'));

$genres = $pdo->query('SELECT * FROM genre ORDER BY nama_genre ASC')->fetchAll();

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(k.judul LIKE ? OR k.penulis LIKE ? OR k.penerbit LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($genreId > 0) {
    $where[] = 'k.id_genre = ?';
    $params[] = $genreId;
}

if (in_array($statusFilter, ['Tersedia', 'Dipinjam'], true)) {
    $where[] = 'k.status = ?';
    $params[] = $statusFilter;
}

$orderSql = match ($sort) {
    'terbaru' => 'k.created_at DESC, k.id_koleksi DESC',
    'judul'   => 'k.judul ASC',
    default   => 'k.rating DESC, k.jumlah_ulasan DESC, k.id_koleksi DESC',
};

$sql = 'SELECT k.*, g.nama_genre FROM koleksi k JOIN genre g ON g.id_genre = k.id_genre';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderSql;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$wlStmt = $pdo->prepare('SELECT id_koleksi FROM wishlist WHERE id_teman = ?');
$wlStmt->execute([(int) $user['id_teman']]);
$wishlistIds = array_map('intval', $wlStmt->fetchAll(PDO::FETCH_COLUMN));

render_layout_start($pdo, $user, 'Cari Buku', 'cari', $q);
?>

<div class="page-header">
    <div>
        <div class="page-kicker">JELAJAHI KOLEKSI</div>
        <h1 class="page-title">Cari Buku</h1>
        <p class="page-subtitle">Temukan cerita berikutnya dari koleksi novel dan komik pilihan kami.</p>
    </div>
</div>

<form method="GET" action="<?= e(url('peminjam/cari.php')) ?>" class="filter-bar">
    <div class="filter-row">
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control" style="flex:1;min-width:220px;" placeholder="Cari judul, penulis, atau penerbit...">
        <select name="status" class="form-control" style="width:auto;min-width:150px;" onchange="this.form.submit()">
            <option value="">Semua Status</option>
            <option value="Tersedia" <?= $statusFilter === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
            <option value="Dipinjam" <?= $statusFilter === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam (Habis)</option>
        </select>
        <select name="sort" class="form-control" style="width:auto;min-width:170px;" onchange="this.form.submit()">
            <option value="terpopuler" <?= $sort === 'terpopuler' ? 'selected' : '' ?>>Urutkan: Terpopuler</option>
            <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Urutkan: Terbaru</option>
            <option value="judul" <?= $sort === 'judul' ? 'selected' : '' ?>>Urutkan: Judul A-Z</option>
        </select>
        <input type="hidden" name="genre" value="<?= $genreId ?>">
        <button type="submit" class="btn btn-primary">Cari</button>
        <?php if ($q !== '' || $genreId > 0 || $statusFilter !== ''): ?>
            <a href="<?= e(url('peminjam/cari.php')) ?>" class="btn btn-outline">Reset</a>
        <?php endif; ?>
    </div>

    <div class="chip-row">
        <a href="<?= e(url('peminjam/cari.php?' . http_build_query(['q' => $q, 'status' => $statusFilter, 'sort' => $sort]))) ?>"
           class="chip <?= $genreId === 0 ? 'active' : '' ?>">Semua</a>
        <?php foreach ($genres as $g): ?>
            <a href="<?= e(url('peminjam/cari.php?' . http_build_query(['q' => $q, 'genre' => (int) $g['id_genre'], 'status' => $statusFilter, 'sort' => $sort]))) ?>"
               class="chip <?= $genreId === (int) $g['id_genre'] ? 'active' : '' ?>">
                <?= e($g['nama_genre']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</form>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
    <strong><?= count($books) ?> buku ditemukan</strong>
    <span style="font-size:12.5px;color:var(--text-muted);">Diurutkan: <?= e(ucfirst($sort)) ?></span>
</div>

<?php if (empty($books)): ?>
    <div class="card empty-state">
        <h3>Data tidak ditemukan</h3>
        <p>Tidak ada koleksi yang sesuai dengan kata kunci atau filter yang Anda pilih.</p>
    </div>
<?php else: ?>
    <div class="books-grid">
        <?php foreach ($books as $book): ?>
            <?php render_book_card($book, in_array((int) $book['id_koleksi'], $wishlistIds, true), true); ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_layout_end(); ?>
