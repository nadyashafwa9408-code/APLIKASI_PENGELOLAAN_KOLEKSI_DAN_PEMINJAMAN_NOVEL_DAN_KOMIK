<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/components.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

$genres = $pdo->query("
    SELECT g.*, COUNT(k.id_koleksi) AS total_buku
    FROM genre g
    LEFT JOIN koleksi k ON k.id_genre = g.id_genre
    GROUP BY g.id_genre
    ORDER BY total_buku DESC, g.nama_genre ASC
    LIMIT 6
")->fetchAll();

$latestBooks = $pdo->query("
    SELECT k.*, g.nama_genre
    FROM koleksi k
    JOIN genre g ON g.id_genre = k.id_genre
    ORDER BY k.created_at DESC, k.id_koleksi DESC
    LIMIT 8
")->fetchAll();

$wlStmt = $pdo->prepare('SELECT id_koleksi FROM wishlist WHERE id_teman = ?');
$wlStmt->execute([(int) $user['id_teman']]);
$wishlistIds = array_map('intval', $wlStmt->fetchAll(PDO::FETCH_COLUMN));

$firstName = explode(' ', trim($user['nama']))[0] ?: $user['nama'];

render_layout_start($pdo, $user, 'Beranda', 'beranda');
?>

<section class="hero-banner">
    <div>
        <div class="page-kicker">SELAMAT DATANG, <?= e(mb_strtoupper($firstName, 'UTF-8')) ?></div>
        <h1>Baca lebih banyak,<br>rasakan lebih banyak.</h1>
        <p>Temukan novel dan komik favoritmu di koleksi Buku.in dan ajukan peminjaman dengan mudah.</p>
        <a href="<?= e(url('peminjam/cari.php')) ?>" class="btn btn-primary">Jelajahi Koleksi &rsaquo;</a>
    </div>
    <div class="auth-illustration" style="margin:0;max-width:260px;height:145px;" aria-hidden="true">
        <div class="ill-book ill-1"></div>
        <div class="ill-book ill-2"></div>
        <div class="ill-book ill-3"></div>
    </div>
</section>

<div class="section-header">
    <div>
        <div class="page-kicker">JELAJAHI BERDASARKAN</div>
        <h2>Kategori pilihan</h2>
    </div>
    <a href="<?= e(url('peminjam/cari.php')) ?>" class="link-more">Lihat semua &rsaquo;</a>
</div>

<div class="genre-grid-3">
    <?php foreach ($genres as $g): ?>
        <a href="<?= e(url('peminjam/cari.php?genre=' . (int) $g['id_genre'])) ?>" class="genre-card genre-card-center">
            <span class="genre-badge-icon" style="background:<?= e(genre_color_css($g['warna'])) ?>">
                <?= genre_icon_svg($g['ikon']) ?>
            </span>
            <div>
                <div style="font-weight:700;font-size:15px;"><?= e($g['nama_genre']) ?></div>
                <div style="font-size:12.5px;color:var(--text-muted);"><?= (int) $g['total_buku'] ?> buku</div>
            </div>
        </a>
    <?php endforeach; ?>
</div>

<div class="section-header">
    <div>
        <div class="page-kicker">BARU DITAMBAHKAN</div>
        <h2>Buku terbaru</h2>
    </div>
    <a href="<?= e(url('peminjam/cari.php?sort=terbaru')) ?>" class="link-more">Lihat semua &rsaquo;</a>
</div>

<div class="books-grid">
    <?php foreach ($latestBooks as $book): ?>
        <?php render_book_card($book, in_array((int) $book['id_koleksi'], $wishlistIds, true), true); ?>
    <?php endforeach; ?>
</div>

<?php render_layout_end(); ?>
