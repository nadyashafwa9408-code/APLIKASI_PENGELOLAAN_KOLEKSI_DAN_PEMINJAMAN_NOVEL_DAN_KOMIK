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
        redirect('admin/pengguna.php');
    }

    $action = $_POST['action'] ?? '';
 
    if ($action === 'save') {
        $id = (int) ($_POST['id_teman'] ?? 0);
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $noHp = trim((string) ($_POST['no_hp'] ?? ''));
        $status = ($_POST['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';

        if ($nama === '' || $noHp === '') {
            set_flash('error', 'Nama lengkap dan no. HP wajib diisi.');
            redirect('admin/pengguna.php');
        }
        $hpLength = function_exists('mb_strlen') ? mb_strlen($noHp) : strlen($noHp);
        if ($hpLength > 13) {
            set_flash('error', 'No. HP maksimal 13 karakter.');
            redirect('admin/pengguna.php');
        }

        if ($id > 0) {
            $upd = $pdo->prepare("UPDATE teman SET nama = ?, no_hp = ?, status = ? WHERE id_teman = ? AND peran = 'peminjam'");
            $upd->execute([$nama, $noHp, $status, $id]);
            set_flash('success', 'Data pengguna "' . $nama . '" berhasil diperbarui.');
        } else {
            $ins = $pdo->prepare("
                INSERT INTO teman (nama, username, email, password, no_hp, peran, status, tgl_bergabung)
                VALUES (?, NULL, NULL, NULL, ?, 'peminjam', ?, CURDATE())
            ");
            $ins->execute([$nama, $noHp, $status]);
            set_flash('success', 'Pengguna baru "' . $nama . '" berhasil ditambahkan.');
        }
        redirect('admin/pengguna.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id_teman'] ?? 0);
        if ($id === (int) $user['id_teman']) {
            set_flash('error', 'Akun yang sedang login tidak dapat dihapus.');
        } elseif ($id > 0) {
            $used = $pdo->prepare('SELECT COUNT(*) FROM pinjam_koleksi WHERE id_teman = ?');
            $used->execute([$id]);
            if ((int) $used->fetchColumn() > 0) {
                set_flash('error', 'Pengguna tidak dapat dihapus karena memiliki riwayat peminjaman. Ubah statusnya menjadi Nonaktif.');
            } else {
                $pdo->prepare("DELETE FROM teman WHERE id_teman = ? AND peran = 'peminjam'")->execute([$id]);
                set_flash('success', 'Pengguna berhasil dihapus.');
            }
        }
        redirect('admin/pengguna.php');
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

$where = ["t.peran = 'peminjam'"];
$params = [];
if ($q !== '') {
    $where[] = '(t.nama LIKE ? OR t.no_hp LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}
if (in_array($statusFilter, ['Aktif', 'Nonaktif'], true)) {
    $where[] = 't.status = ?';
    $params[] = $statusFilter;
}

$sql = "
    SELECT t.id_teman, t.nama, t.no_hp, t.status, t.tgl_bergabung,
           COUNT(p.id_pinjam) AS total_pinjam
    FROM teman t
    LEFT JOIN pinjam_koleksi p ON p.id_teman = t.id_teman
    WHERE " . implode(' AND ', $where) . "
    GROUP BY t.id_teman
    ORDER BY t.id_teman ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$usersList = $stmt->fetchAll();

render_layout_start($pdo, $user, 'Kelola Pengguna', 'pengguna');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">DATA TEMAN &amp; PEMINJAM</div>
        <h1 class="page-title">Kelola Pengguna</h1>
        <p class="page-subtitle">Kelola data teman atau peminjam buku koleksi Anda.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openUserModal()">+ Tambah Pengguna</button>
</div>

<div class="table-card">
    <form method="GET" action="<?= e(url('admin/pengguna.php')) ?>" class="table-toolbar">
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control" style="max-width:300px;" placeholder="Cari nama atau no. HP...">
        <div class="filter-row">
            <select name="status" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Aktif" <?= $statusFilter === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="Nonaktif" <?= $statusFilter === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <?php if ($q !== '' || $statusFilter !== ''): ?>
                <a href="<?= e(url('admin/pengguna.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Nama Peminjam</th>
                    <th>No. HP</th>
                    <th>Total Pinjam</th>
                    <th>Status</th>
                    <th>Bergabung</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($usersList)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <h3>Data tidak ditemukan</h3>
                                <p>Tidak ada pengguna yang sesuai dengan kata kunci atau filter.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($usersList as $u): ?>
                        <tr>
                            <td>
                                <div class="item-cell">
                                    <span class="avatar-circle"><?= e(user_initials($u['nama'])) ?></span>
                                    <div>
                                        <div class="item-title"><?= e($u['nama']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($u['no_hp']) ?></td>
                            <td><?= (int) $u['total_pinjam'] ?> buku</td>
                            <td><span class="badge <?= e(badge_class($u['status'])) ?>"><?= e($u['status']) ?></span></td>
                            <td><?= e(tgl_indo($u['tgl_bergabung'])) ?></td>
                            <td>
                                <div class="action-group">
                                    <button type="button" class="btn btn-outline btn-sm"
                                            onclick='openUserModal(<?= json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
                                    <form method="POST" action="<?= e(url('admin/pengguna.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id_teman" value="<?= (int) $u['id_teman'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" style="color:#ef4444;"
                                                data-confirm="Yakin ingin menghapus pengguna '<?= e($u['nama']) ?>'?">Hapus</button>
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

<!-- Modal Tambah / Edit Pengguna -->
<div class="modal-overlay" id="userModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3 id="userModalTitle">Tambah Pengguna</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('admin/pengguna.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id_teman" id="userIdInput" value="0">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Nama Lengkap <span class="req">*</span></label>
                    <input type="text" name="nama" id="userNama" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">No. HP / WhatsApp <span class="req">*</span></label>
                    <input type="text" name="no_hp" id="userHp" class="form-control" maxlength="13" required>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Status Akun</label>
                    <select name="status" id="userStatus" class="form-control">
                        <option value="Aktif">Aktif</option>
                        <option value="Nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
            </div>
        </form>
    </div>
</div>

<script>
function openUserModal(u = null) {
    const modal = document.getElementById('userModal');
    const title = document.getElementById('userModalTitle');

    if (u) {
        title.textContent = 'Edit Pengguna';
        document.getElementById('userIdInput').value = u.id_teman;
        document.getElementById('userNama').value = u.nama || '';
        document.getElementById('userHp').value = u.no_hp || '';
        document.getElementById('userStatus').value = u.status || 'Aktif';
    } else {
        title.textContent = 'Tambah Pengguna';
        document.getElementById('userIdInput').value = 0;
        document.getElementById('userNama').value = '';
        document.getElementById('userHp').value = '';
        document.getElementById('userStatus').value = 'Aktif';
    }
    modal.classList.add('open');
}
</script>

<?php render_layout_end(); ?>
