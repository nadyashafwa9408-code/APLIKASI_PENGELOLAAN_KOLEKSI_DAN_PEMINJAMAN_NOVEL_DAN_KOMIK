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
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $noHp = trim((string) ($_POST['no_hp'] ?? ''));
        $peran = ($_POST['peran'] ?? 'peminjam') === 'admin' ? 'admin' : 'peminjam';
        $status = ($_POST['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        $password = (string) ($_POST['password'] ?? '');

        if ($nama === '' || $username === '' || $email === '' || $noHp === '') {
            set_flash('error', 'Nama, username, email, dan no. HP wajib diisi.');
            redirect('admin/pengguna.php');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Format email tidak valid.');
            redirect('admin/pengguna.php');
        }
        if ($id === 0 && strlen($password) < 6) {
            set_flash('error', 'Kata sandi pengguna baru minimal 6 karakter.');
            redirect('admin/pengguna.php');
        }
        if ($id > 0 && $password !== '' && strlen($password) < 6) {
            set_flash('error', 'Kata sandi baru minimal 6 karakter.');
            redirect('admin/pengguna.php');
        }

        $dup = $pdo->prepare('SELECT COUNT(*) FROM teman WHERE (email = ? OR username = ?) AND id_teman != ?');
        $dup->execute([$email, $username, $id]);
        if ((int) $dup->fetchColumn() > 0) {
            set_flash('error', 'Email atau username sudah digunakan pengguna lain.');
            redirect('admin/pengguna.php');
        }

        if ($id > 0) {
            if ($id === (int) $user['id_teman'] && $status === 'Nonaktif') {
                set_flash('error', 'Anda tidak dapat menonaktifkan akun Admin yang sedang dipakai.');
                redirect('admin/pengguna.php');
            }

            if ($password !== '') {
                $upd = $pdo->prepare('UPDATE teman SET nama = ?, username = ?, email = ?, no_hp = ?, peran = ?, status = ?, password = ? WHERE id_teman = ?');
                $upd->execute([$nama, $username, $email, $noHp, $peran, $status, password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $upd = $pdo->prepare('UPDATE teman SET nama = ?, username = ?, email = ?, no_hp = ?, peran = ?, status = ? WHERE id_teman = ?');
                $upd->execute([$nama, $username, $email, $noHp, $peran, $status, $id]);
            }
            set_flash('success', 'Data pengguna "' . $nama . '" berhasil diperbarui.');
        } else {
            $ins = $pdo->prepare("
                INSERT INTO teman (nama, username, email, password, no_hp, peran, status, tgl_bergabung)
                VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())
            ");
            $ins->execute([$nama, $username, $email, password_hash($password, PASSWORD_DEFAULT), $noHp, $peran, $status]);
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
                $pdo->prepare('DELETE FROM teman WHERE id_teman = ?')->execute([$id]);
                set_flash('success', 'Pengguna berhasil dihapus.');
            }
        }
        redirect('admin/pengguna.php');
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$peranFilter = trim((string) ($_GET['peran'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(t.nama LIKE ? OR t.email LIKE ? OR t.username LIKE ? OR t.no_hp LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($peranFilter, ['admin', 'peminjam'], true)) {
    $where[] = 't.peran = ?';
    $params[] = $peranFilter;
}
if (in_array($statusFilter, ['Aktif', 'Nonaktif'], true)) {
    $where[] = 't.status = ?';
    $params[] = $statusFilter;
}

$sql = "
    SELECT t.id_teman, t.nama, t.username, t.email, t.no_hp, t.peran, t.status, t.tgl_bergabung,
           COUNT(p.id_pinjam) AS total_pinjam
    FROM teman t
    LEFT JOIN pinjam_koleksi p ON p.id_teman = t.id_teman AND p.status != 'Ditolak'
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' GROUP BY t.id_teman ORDER BY t.id_teman ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$usersList = $stmt->fetchAll();

render_layout_start($pdo, $user, 'Kelola Pengguna', 'pengguna');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">AKSES &amp; KEANGGOTAAN</div>
        <h1 class="page-title">Kelola Pengguna</h1>
        <p class="page-subtitle">Pantau akun peminjam/teman dan hak akses anggota.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="openUserModal()">+ Tambah Pengguna</button>
</div>

<div class="table-card">
    <form method="GET" action="<?= e(url('admin/pengguna.php')) ?>" class="table-toolbar">
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control" style="max-width:300px;" placeholder="Cari nama, email, atau no. HP...">
        <div class="filter-row">
            <select name="peran" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Peran</option>
                <option value="peminjam" <?= $peranFilter === 'peminjam' ? 'selected' : '' ?>>Peminjam</option>
                <option value="admin" <?= $peranFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
            </select>
            <select name="status" class="form-control" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Aktif" <?= $statusFilter === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="Nonaktif" <?= $statusFilter === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
            <?php if ($q !== '' || $peranFilter !== '' || $statusFilter !== ''): ?>
                <a href="<?= e(url('admin/pengguna.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Pengguna</th>
                    <th>No. HP</th>
                    <th>Peran</th>
                    <th>Total Pinjam</th>
                    <th>Status</th>
                    <th>Bergabung</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($usersList)): ?>
                    <tr>
                        <td colspan="7">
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
                                        <div class="item-sub"><?= e($u['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($u['no_hp']) ?></td>
                            <td><span class="badge <?= $u['peran'] === 'admin' ? 'badge-neutral' : 'badge-info' ?>"><?= e(ucfirst($u['peran'])) ?></span></td>
                            <td><?= (int) $u['total_pinjam'] ?> buku</td>
                            <td><span class="badge <?= e(badge_class($u['status'])) ?>"><?= e($u['status']) ?></span></td>
                            <td><?= e(tgl_indo($u['tgl_bergabung'])) ?></td>
                            <td>
                                <div class="action-group">
                                    <button type="button" class="btn btn-outline btn-sm"
                                            onclick='openUserModal(<?= json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
                                    <?php if ((int) $u['id_teman'] !== (int) $user['id_teman']): ?>
                                        <form method="POST" action="<?= e(url('admin/pengguna.php')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_teman" value="<?= (int) $u['id_teman'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color:#ef4444;"
                                                    data-confirm="Yakin ingin menghapus pengguna '<?= e($u['nama']) ?>'?">Hapus</button>
                                        </form>
                                    <?php endif; ?>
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
    <div class="modal-card">
        <div class="modal-header">
            <h3 id="userModalTitle">Tambah Pengguna</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('admin/pengguna.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id_teman" id="userIdInput" value="0">
            <div class="modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Nama Lengkap <span class="req">*</span></label>
                        <input type="text" name="nama" id="userNama" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Username <span class="req">*</span></label>
                        <input type="text" name="username" id="userUsername" class="form-control" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Email <span class="req">*</span></label>
                        <input type="email" name="email" id="userEmail" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. HP / WhatsApp <span class="req">*</span></label>
                        <input type="text" name="no_hp" id="userHp" class="form-control" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Peran</label>
                        <select name="peran" id="userPeran" class="form-control">
                            <option value="peminjam">Peminjam</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status Akun</label>
                        <select name="status" id="userStatus" class="form-control">
                            <option value="Aktif">Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" id="userPassLabel">Kata Sandi <span class="req">*</span></label>
                    <input type="password" name="password" id="userPassword" class="form-control" minlength="6" placeholder="Minimal 6 karakter">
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
    const passInput = document.getElementById('userPassword');
    const passLabel = document.getElementById('userPassLabel');

    if (u) {
        title.textContent = 'Edit Pengguna';
        document.getElementById('userIdInput').value = u.id_teman;
        document.getElementById('userNama').value = u.nama || '';
        document.getElementById('userUsername').value = u.username || '';
        document.getElementById('userEmail').value = u.email || '';
        document.getElementById('userHp').value = u.no_hp || '';
        document.getElementById('userPeran').value = u.peran || 'peminjam';
        document.getElementById('userStatus').value = u.status || 'Aktif';
        passInput.value = '';
        passInput.required = false;
        passLabel.textContent = 'Kata Sandi Baru (kosongkan jika tidak diubah)';
    } else {
        title.textContent = 'Tambah Pengguna';
        document.getElementById('userIdInput').value = 0;
        document.getElementById('userNama').value = '';
        document.getElementById('userUsername').value = '';
        document.getElementById('userEmail').value = '';
        document.getElementById('userHp').value = '';
        document.getElementById('userPeran').value = 'peminjam';
        document.getElementById('userStatus').value = 'Aktif';
        passInput.value = '';
        passInput.required = true;
        passLabel.innerHTML = 'Kata Sandi <span class="req">*</span>';
    }
    modal.classList.add('open');
}
</script>

<?php render_layout_end(); ?>
