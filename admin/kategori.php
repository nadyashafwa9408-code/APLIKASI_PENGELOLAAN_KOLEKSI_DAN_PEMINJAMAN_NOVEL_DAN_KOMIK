<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/components.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'admin');
sync_terlambat_status($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('admin/kategori.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int) ($_POST['id_genre'] ?? 0);
        $nama = trim((string) ($_POST['nama_genre'] ?? ''));
        $ikon = trim((string) ($_POST['ikon'] ?? 'tag'));
        $warna = trim((string) ($_POST['warna'] ?? 'purple'));

        if ($nama === '') {
            set_flash('error', 'Nama kategori/genre wajib diisi.');
            redirect('admin/kategori.php');
        }

        $dup = $pdo->prepare('SELECT COUNT(*) FROM genre WHERE nama_genre = ? AND id_genre != ?');
        $dup->execute([$nama, $id]);
        if ((int) $dup->fetchColumn() > 0) {
            set_flash('error', 'Nama kategori "' . $nama . '" sudah ada.');
            redirect('admin/kategori.php');
        }

        if ($id > 0) {
            $upd = $pdo->prepare('UPDATE genre SET nama_genre = ?, ikon = ?, warna = ? WHERE id_genre = ?');
            $upd->execute([$nama, $ikon, $warna, $id]);
            set_flash('success', 'Kategori "' . $nama . '" berhasil diperbarui.');
        } else {
            $ins = $pdo->prepare('INSERT INTO genre (nama_genre, ikon, warna) VALUES (?, ?, ?)');
            $ins->execute([$nama, $ikon, $warna]);
            set_flash('success', 'Kategori baru "' . $nama . '" berhasil ditambahkan.');
        }
        redirect('admin/kategori.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id_genre'] ?? 0);
        if ($id > 0) {
            $used = $pdo->prepare('SELECT COUNT(*) FROM koleksi WHERE id_genre = ?');
            $used->execute([$id]);
            if ((int) $used->fetchColumn() > 0) {
                set_flash('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh koleksi buku.');
            } else {
                $del = $pdo->prepare('DELETE FROM genre WHERE id_genre = ?');
                $del->execute([$id]);
                set_flash('success', 'Kategori berhasil dihapus.');
            }
        }
        redirect('admin/kategori.php');
    }
}

$genres = $pdo->query("
    SELECT g.*, COUNT(k.id_koleksi) AS total_buku
    FROM genre g
    LEFT JOIN koleksi k ON k.id_genre = g.id_genre
    GROUP BY g.id_genre
    ORDER BY g.nama_genre ASC
")->fetchAll();

render_layout_start($pdo, $user, 'Kategori & Genre', 'kategori');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">ORGANISASI KOLEKSI</div>
        <h1 class="page-title">Kategori &amp; Genre</h1>
        <p class="page-subtitle">Atur kategori agar koleksi lebih mudah ditemukan.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openGenreModal()">+ Tambah Kategori</button>
</div>

<?php if (empty($genres)): ?>
    <div class="card empty-state">
        <h3>Data tidak ditemukan</h3>
        <p>Belum ada kategori yang tersimpan.</p>
    </div>
<?php else: ?>
    <div class="genre-grid-2">
        <?php foreach ($genres as $g): ?>
            <div class="genre-card">
                <div class="genre-left">
                    <span class="genre-badge-icon" style="background:<?= e(genre_color_css($g['warna'])) ?>">
                        <?= genre_icon_svg($g['ikon']) ?>
                    </span>
                    <div>
                        <div class="item-title" style="font-size:16px;"><?= e($g['nama_genre']) ?></div>
                        <div class="item-sub"><?= (int) $g['total_buku'] ?> buku</div>
                    </div>
                </div>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm"
                            onclick='openGenreModal(<?= json_encode($g, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
                    <form method="POST" action="<?= e(url('admin/kategori.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id_genre" value="<?= (int) $g['id_genre'] ?>">
                        <button type="submit" class="btn btn-outline btn-sm" style="color:#ef4444;"
                                data-confirm="Hapus kategori '<?= e($g['nama_genre']) ?>'?">Hapus</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal Tambah / Edit Kategori -->
<div class="modal-overlay" id="genreModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3 id="genreModalTitle">Tambah Kategori</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('admin/kategori.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id_genre" id="genreIdInput" value="0">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Nama Kategori / Genre <span class="req">*</span></label>
                    <input type="text" name="nama_genre" id="genreNama" class="form-control" required placeholder="Mis. Horor">
                </div>
                <div class="form-grid-2">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">Ikon</label>
                        <select name="ikon" id="genreIkon" class="form-control">
                            <option value="star">Bintang</option>
                            <option value="heart">Hati</option>
                            <option value="search">Kaca Pembesar</option>
                            <option value="bolt">Petir</option>
                            <option value="book">Buku</option>
                            <option value="clock">Jam</option>
                            <option value="spark">Kilau</option>
                            <option value="feather">Pena</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">Warna Badge</label>
                        <select name="warna" id="genreWarna" class="form-control">
                            <option value="purple">Ungu</option>
                            <option value="coral">Koral</option>
                            <option value="ocean">Biru</option>
                            <option value="amber">Emas</option>
                            <option value="emerald">Hijau</option>
                            <option value="plum">Plum</option>
                            <option value="navy">Navy</option>
                            <option value="crimson">Merah</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openGenreModal(g = null) {
    const modal = document.getElementById('genreModal');
    const title = document.getElementById('genreModalTitle');
    if (g) {
        title.textContent = 'Edit Kategori';
        document.getElementById('genreIdInput').value = g.id_genre;
        document.getElementById('genreNama').value = g.nama_genre || '';
        document.getElementById('genreIkon').value = g.ikon || 'star';
        document.getElementById('genreWarna').value = g.warna || 'purple';
    } else {
        title.textContent = 'Tambah Kategori';
        document.getElementById('genreIdInput').value = 0;
        document.getElementById('genreNama').value = '';
        document.getElementById('genreIkon').value = 'star';
        document.getElementById('genreWarna').value = 'purple';
    }
    modal.classList.add('open');
}
</script>

<?php render_layout_end(); ?>
