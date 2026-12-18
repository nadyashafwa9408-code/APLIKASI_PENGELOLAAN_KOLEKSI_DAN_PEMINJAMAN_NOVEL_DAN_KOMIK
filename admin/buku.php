<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'admin');
sync_terlambat_status($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('admin/buku.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int) ($_POST['id_koleksi'] ?? 0);
        $judul = trim((string) ($_POST['judul'] ?? ''));
        $penulis = trim((string) ($_POST['penulis'] ?? ''));
        $penerbit = trim((string) ($_POST['penerbit'] ?? ''));
        $idGenre = (int) ($_POST['id_genre'] ?? 0);
        $jenis = ($_POST['jenis'] ?? 'Novel') === 'Komik' ? 'Komik' : 'Novel';
        $volume = trim((string) ($_POST['volume'] ?? '1'));
        $tahun = (int) ($_POST['tahun'] ?? date('Y'));
        $kondisi = trim((string) ($_POST['kondisi'] ?? 'Baik'));
        $stok = max(0, (int) ($_POST['stok'] ?? 1));
        $statusInput = trim((string) ($_POST['status'] ?? 'Tersedia'));
        $allowedStatuses = ['Tersedia', 'Dipinjam', 'Sedang Perbaikan'];
        $status = in_array($statusInput, $allowedStatuses, true) ? $statusInput : 'Tersedia';
        $warnaCover = trim((string) ($_POST['warna_cover'] ?? 'purple'));
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));

        if ($judul === '' || $penulis === '' || $idGenre <= 0 || $tahun < 1901 || $tahun > 2155) {
            set_flash('error', 'Judul, penulis, genre, dan tahun terbit (1901-2155) wajib diisi dengan benar.');
            redirect('admin/buku.php');
        }

        $oldCover = null;
        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT cover_gambar FROM koleksi WHERE id_koleksi = ?');
            $oldStmt->execute([$id]);
            $oldCover = $oldStmt->fetchColumn() ?: null;
        }

        $upload = upload_cover_image($_FILES['cover_gambar'] ?? [], $oldCover);
        if (!$upload['ok']) {
            set_flash('error', $upload['error']);
            redirect('admin/buku.php');
        }

        $coverFilename = $upload['filename'];
        if (!empty($_POST['hapus_cover']) && $coverFilename) {
            delete_cover_file($coverFilename);
            $coverFilename = null;
        }

        if ($id > 0) {
            $upd = $pdo->prepare("
                UPDATE koleksi
                SET id_genre = ?, judul = ?, penulis = ?, penerbit = ?, jenis = ?, volume = ?,
                    tahun = ?, kondisi = ?, stok = ?, cover_gambar = ?, warna_cover = ?, deskripsi = ?, status = ?
                WHERE id_koleksi = ?
            ");
            $upd->execute([
                $idGenre, $judul, $penulis, $penerbit !== '' ? $penerbit : '-',
                $jenis, $volume !== '' ? $volume : '1', $tahun, $kondisi !== '' ? $kondisi : 'Baik',
                $stok, $coverFilename, $warnaCover, $deskripsi !== '' ? $deskripsi : null, $status, $id,
            ]);
            set_flash('success', 'Data koleksi "' . $judul . '" berhasil diperbarui.');
        } else {
            $ins = $pdo->prepare("
                INSERT INTO koleksi (id_genre, judul, penulis, penerbit, jenis, volume, tahun, kondisi, stok, cover_gambar, warna_cover, deskripsi, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $idGenre, $judul, $penulis, $penerbit !== '' ? $penerbit : '-',
                $jenis, $volume !== '' ? $volume : '1', $tahun, $kondisi !== '' ? $kondisi : 'Baik',
                $stok, $coverFilename, $warnaCover, $deskripsi !== '' ? $deskripsi : null, $status,
            ]);

            set_flash('success', 'Koleksi baru "' . $judul . '" berhasil ditambahkan.');
        }
        redirect('admin/buku.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id_koleksi'] ?? 0);
        if ($id > 0) {
            $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM pinjam_koleksi WHERE id_koleksi = ?');
            $usedStmt->execute([$id]);
            if ((int) $usedStmt->fetchColumn() > 0) {
                set_flash('error', 'Buku tidak dapat dihapus karena masih tercatat dalam transaksi peminjaman.');
            } else {
                $oldStmt = $pdo->prepare('SELECT cover_gambar FROM koleksi WHERE id_koleksi = ?');
                $oldStmt->execute([$id]);
                $oldCover = $oldStmt->fetchColumn() ?: null;

                $del = $pdo->prepare('DELETE FROM koleksi WHERE id_koleksi = ?');
                $del->execute([$id]);
                delete_cover_file($oldCover);
                set_flash('success', 'Data koleksi berhasil dihapus.');
            }
        }
        redirect('admin/buku.php');
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$genreFilter = (int) ($_GET['genre'] ?? 0);
$jenisFilter = trim((string) ($_GET['jenis'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

$genres = $pdo->query('SELECT * FROM genre ORDER BY nama_genre ASC')->fetchAll();

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(k.judul LIKE ? OR k.penulis LIKE ? OR k.penerbit LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($genreFilter > 0) {
    $where[] = 'k.id_genre = ?';
    $params[] = $genreFilter;
}
if (in_array($jenisFilter, ['Novel', 'Komik'], true)) {
    $where[] = 'k.jenis = ?';
    $params[] = $jenisFilter;
}
if (in_array($statusFilter, ['Tersedia', 'Dipinjam', 'Sedang Perbaikan'], true)) {
    $where[] = 'k.status = ?';
    $params[] = $statusFilter;
}

$sql = 'SELECT k.*, g.nama_genre FROM koleksi k JOIN genre g ON g.id_genre = k.id_genre';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY k.id_koleksi DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

render_layout_start($pdo, $user, 'Kelola Buku', 'buku', $q);
?>

<div class="page-header">
    <div>
        <div class="page-kicker">MANAJEMEN KOLEKSI</div>
        <h1 class="page-title">Kelola Buku</h1>
        <p class="page-subtitle">Kelola data koleksi novel dan komik di Buku.in.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openBookModal()">+ Tambah Buku</button>
</div>

<div class="table-card">
    <form method="GET" action="<?= e(url('admin/buku.php')) ?>" class="table-toolbar">
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control" style="max-width:300px;" placeholder="Cari judul atau penulis...">
        <div class="filter-row">
            <select name="genre" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="0">Semua Genre</option>
                <?php foreach ($genres as $g): ?>
                    <option value="<?= (int) $g['id_genre'] ?>" <?= $genreFilter === (int) $g['id_genre'] ? 'selected' : '' ?>><?= e($g['nama_genre']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="jenis" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Jenis</option>
                <option value="Novel" <?= $jenisFilter === 'Novel' ? 'selected' : '' ?>>Novel</option>
                <option value="Komik" <?= $jenisFilter === 'Komik' ? 'selected' : '' ?>>Komik</option>
            </select>
            <select name="status" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Tersedia" <?= $statusFilter === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                <option value="Dipinjam" <?= $statusFilter === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                <option value="Sedang Perbaikan" <?= $statusFilter === 'Sedang Perbaikan' ? 'selected' : '' ?>>Sedang Perbaikan</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <?php if ($q !== '' || $genreFilter > 0 || $jenisFilter !== '' || $statusFilter !== ''): ?>
                <a href="<?= e(url('admin/buku.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Buku</th>
                    <th>Kategori</th>
                    <th>Jenis</th>
                    <th>Volume &amp; Kondisi</th>
                    <th>Stok</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($books)): ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <h3>Data tidak ditemukan</h3>
                                <p>Tidak ada koleksi buku yang sesuai dengan pencarian atau filter.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($books as $i => $b): ?>
                        <tr>
                            <td><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></td>
                            <td>
                                <div class="item-cell">
                                    <?= render_book_cover($b, 'cover-sm') ?>
                                    <div>
                                        <div class="item-title"><?= e($b['judul']) ?></div>
                                        <div class="item-sub"><?= e($b['penulis']) ?> &middot; <?= e((string) $b['tahun']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge badge-neutral"><?= e($b['nama_genre']) ?></span></td>
                            <td><?= e($b['jenis']) ?></td>
                            <td>
                                <div class="item-title" style="font-size:13px;"><?= e($b['volume']) ?></div>
                                <div class="item-sub"><?= e($b['kondisi']) ?></div>
                            </td>
                            <td><strong><?= (int) $b['stok'] ?></strong> eksemplar</td>
                            <td><span class="badge <?= e(badge_class($b['status'])) ?>"><?= e($b['status']) ?></span></td>
                            <td>
                                <div class="action-group">
                                    <button type="button" class="btn btn-outline btn-sm"
                                            onclick='openBookModal(<?= json_encode($b, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
                                    <form method="POST" action="<?= e(url('admin/buku.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id_koleksi" value="<?= (int) $b['id_koleksi'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" style="color:#ef4444;"
                                                data-confirm="Yakin ingin menghapus buku '<?= e($b['judul']) ?>'?">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah / Edit Buku -->
<div class="modal-overlay" id="bookModal" aria-hidden="true">
    <div class="modal-card">
        <div class="modal-header">
            <h3 id="bookModalTitle">Tambah Buku Baru</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('admin/buku.php')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id_koleksi" id="bookIdInput" value="0">
            <div class="modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Judul Buku <span class="req">*</span></label>
                        <input type="text" name="judul" id="bookJudul" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Penulis <span class="req">*</span></label>
                        <input type="text" name="penulis" id="bookPenulis" class="form-control" required>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Penerbit</label>
                        <input type="text" name="penerbit" id="bookPenerbit" class="form-control" placeholder="Nama penerbit">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kategori / Genre <span class="req">*</span></label>
                        <select name="id_genre" id="bookGenre" class="form-control" required>
                            <?php foreach ($genres as $g): ?>
                                <option value="<?= (int) $g['id_genre'] ?>"><?= e($g['nama_genre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Jenis <span class="req">*</span></label>
                        <select name="jenis" id="bookJenis" class="form-control">
                            <option value="Novel">Novel</option>
                            <option value="Komik">Komik</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Volume / Seri</label>
                        <input type="text" name="volume" id="bookVolume" class="form-control" value="1" placeholder="Vol. 1 / Seri 1">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Tahun Terbit <span class="req">*</span></label>
                        <input type="number" name="tahun" id="bookTahun" class="form-control" min="1901" max="2155" value="<?= date('Y') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kondisi Fisik</label>
                        <select name="kondisi" id="bookKondisi" class="form-control">
                            <option value="Baik">Baik</option>
                            <option value="Cukup">Cukup</option>
                            <option value="Rusak Ringan">Rusak Ringan</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Stok Eksemplar <span class="req">*</span></label>
                        <input type="number" name="stok" id="bookStok" class="form-control" min="0" value="1" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status Buku <span class="req">*</span></label>
                        <select name="status" id="bookStatus" class="form-control" required>
                            <option value="Tersedia">Tersedia</option>
                            <option value="Dipinjam">Dipinjam</option>
                            <option value="Sedang Perbaikan">Sedang Perbaikan</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Warna Cover Default</label>
                        <select name="warna_cover" id="bookWarna" class="form-control">
                            <?php foreach (cover_presets() as $k => $p): ?>
                                <option value="<?= e($k) ?>"><?= e($p['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Upload Gambar Cover (opsional, JPG/PNG/WEBP maks 2 MB)</label>
                        <input type="file" name="cover_gambar" class="form-control" accept="image/jpeg,image/png,image/webp">
                        <label id="removeCoverWrap" style="display:none;margin-top:6px;font-size:12.5px;color:#ef4444;cursor:pointer;">
                            <input type="checkbox" name="hapus_cover" id="hapusCoverCheck" value="1"> Hapus gambar cover saat ini (kembali ke kartu gradien)
                        </label>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Sinopsis / Deskripsi</label>
                    <textarea name="deskripsi" id="bookDeskripsi" class="form-control" rows="2" placeholder="Ringkasan singkat isi buku..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Buku</button>
            </div>
        </form>
    </div>
</div>

<script>
function openBookModal(book = null) {
    const modal = document.getElementById('bookModal');
    const title = document.getElementById('bookModalTitle');
    const removeWrap = document.getElementById('removeCoverWrap');
    const removeCheck = document.getElementById('hapusCoverCheck');

    if (book) {
        title.textContent = 'Edit Buku';
        document.getElementById('bookIdInput').value = book.id_koleksi;
        document.getElementById('bookJudul').value = book.judul || '';
        document.getElementById('bookPenulis').value = book.penulis || '';
        document.getElementById('bookPenerbit').value = book.penerbit || '';
        document.getElementById('bookGenre').value = book.id_genre;
        document.getElementById('bookJenis').value = book.jenis || 'Novel';
        document.getElementById('bookVolume').value = book.volume || '1';
        document.getElementById('bookTahun').value = book.tahun || new Date().getFullYear();
        document.getElementById('bookKondisi').value = book.kondisi || 'Baik';
        document.getElementById('bookStok').value = book.stok ?? 1;
        document.getElementById('bookStatus').value = book.status || 'Tersedia';
        document.getElementById('bookWarna').value = book.warna_cover || 'purple';
        document.getElementById('bookDeskripsi').value = book.deskripsi || '';
        removeWrap.style.display = book.cover_gambar ? 'inline-flex' : 'none';
        removeCheck.checked = false;
    } else {
        title.textContent = 'Tambah Buku Baru';
        document.getElementById('bookIdInput').value = 0;
        document.getElementById('bookJudul').value = '';
        document.getElementById('bookPenulis').value = '';
        document.getElementById('bookPenerbit').value = '';
        document.getElementById('bookJenis').value = 'Novel';
        document.getElementById('bookVolume').value = '1';
        document.getElementById('bookTahun').value = new Date().getFullYear();
        document.getElementById('bookKondisi').value = 'Baik';
        document.getElementById('bookStok').value = 1;
        document.getElementById('bookStatus').value = 'Tersedia';
        document.getElementById('bookWarna').value = 'purple';
        document.getElementById('bookDeskripsi').value = '';
        removeWrap.style.display = 'none';
        removeCheck.checked = false;
    }

    modal.classList.add('open');
}
</script>

<?php render_layout_end(); ?>
