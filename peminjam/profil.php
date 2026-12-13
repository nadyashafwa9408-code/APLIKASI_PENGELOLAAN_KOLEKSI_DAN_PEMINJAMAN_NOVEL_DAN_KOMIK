<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'peminjam');
sync_terlambat_status($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profil') {
    if (!verify_csrf()) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('peminjam/profil.php');
    }

    $nama = trim((string) ($_POST['nama'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $noHp = trim((string) ($_POST['no_hp'] ?? ''));
    $genreFav = trim((string) ($_POST['genre_favorit'] ?? ''));
    $bahasa = trim((string) ($_POST['bahasa_bacaan'] ?? ''));
    $pengingat = !empty($_POST['pengingat_tenggat']) ? 1 : 0;
    $newPass = (string) ($_POST['new_password'] ?? '');

    if ($nama === '' || $username === '' || $email === '' || $noHp === '') {
        set_flash('error', 'Nama, username, email, dan nomor HP wajib diisi.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Format email tidak valid.');
    } elseif ($newPass !== '' && strlen($newPass) < 6) {
        set_flash('error', 'Kata sandi baru minimal 6 karakter.');
    } else {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM teman WHERE (email = ? OR username = ?) AND id_teman != ?');
        $dup->execute([$email, $username, (int) $user['id_teman']]);
        if ((int) $dup->fetchColumn() > 0) {
            set_flash('error', 'Username atau email sudah dipakai akun lain.');
        } else {
            if ($newPass !== '') {
                $upd = $pdo->prepare("
                    UPDATE teman
                    SET nama = ?, username = ?, email = ?, no_hp = ?, genre_favorit = ?, bahasa_bacaan = ?, pengingat_tenggat = ?, password = ?
                    WHERE id_teman = ?
                ");
                $upd->execute([
                    $nama, $username, $email, $noHp,
                    $genreFav !== '' ? $genreFav : 'Fiksi & Pengembangan Diri',
                    $bahasa !== '' ? $bahasa : 'Bahasa Indonesia',
                    $pengingat,
                    password_hash($newPass, PASSWORD_DEFAULT),
                    (int) $user['id_teman'],
                ]);
            } else {
                $upd = $pdo->prepare("
                    UPDATE teman
                    SET nama = ?, username = ?, email = ?, no_hp = ?, genre_favorit = ?, bahasa_bacaan = ?, pengingat_tenggat = ?
                    WHERE id_teman = ?
                ");
                $upd->execute([
                    $nama, $username, $email, $noHp,
                    $genreFav !== '' ? $genreFav : 'Fiksi & Pengembangan Diri',
                    $bahasa !== '' ? $bahasa : 'Bahasa Indonesia',
                    $pengingat,
                    (int) $user['id_teman'],
                ]);
            }
            set_flash('success', 'Profil dan preferensi berhasil diperbarui.');
        }
    }
    redirect('peminjam/profil.php');
}

$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_pinjam,
        SUM(CASE WHEN status = 'Dikembalikan' THEN 1 ELSE 0 END) AS buku_selesai
    FROM pinjam_koleksi
    WHERE id_teman = ?
");
$statsStmt->execute([(int) $user['id_teman']]);
$stats = $statsStmt->fetch();

$wlCntStmt = $pdo->prepare('SELECT COUNT(*) FROM wishlist WHERE id_teman = ?');
$wlCntStmt->execute([(int) $user['id_teman']]);
$wlCount = (int) $wlCntStmt->fetchColumn();

render_layout_start($pdo, $user, 'Profil Saya', 'profil');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">AKUN SAYA</div>
        <h1 class="page-title">Profil Saya</h1>
        <p class="page-subtitle">Kelola informasi pribadi dan preferensi bacaan Anda.</p>
    </div>
</div>

<div class="card profile-header-card">
    <div style="display:flex;align-items:center;gap:18px;">
        <span class="avatar-circle avatar-lg"><?= e(user_initials($user['nama'])) ?></span>
        <div>
            <h2 style="font-size:21px;font-weight:800;"><?= e($user['nama']) ?></h2>
            <div style="color:var(--text-muted);margin-bottom:6px;"><?= e($user['email']) ?></div>
            <span class="badge badge-info">Peminjam</span>
        </div>
    </div>
    <button type="button" class="btn btn-outline" data-open-modal="editProfileModal">Edit Profil</button>
</div>

<div class="stats-grid-3">
    <div class="stat-card">
        <span class="stat-icon purple">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16"/></svg>
        </span>
        <div>
            <div class="stat-label">Total Peminjaman</div>
            <div class="stat-value"><?= (int) ($stats['total_pinjam'] ?? 0) ?></div>
            <div class="stat-sub">Sejak <?= e(tgl_indo($user['tgl_bergabung'])) ?></div>
        </div>
    </div>

    <div class="stat-card">
        <span class="stat-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 13 4 4L19 7"/></svg>
        </span>
        <div>
            <div class="stat-label">Buku Selesai</div>
            <div class="stat-value"><?= (int) ($stats['buku_selesai'] ?? 0) ?></div>
            <div class="stat-sub">Dikembalikan ke koleksi</div>
        </div>
    </div>

    <div class="stat-card">
        <span class="stat-icon red">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20.5s-7-4.5-9-9a5.2 5.2 0 0 1 9-4.5 5.2 5.2 0 0 1 9 4.5c-2 4.5-9 9-9 9Z"/></svg>
        </span>
        <div>
            <div class="stat-label">Wishlist</div>
            <div class="stat-value"><?= $wlCount ?></div>
            <div class="stat-sub">Tersimpan untuk nanti</div>
        </div>
    </div>
</div>

<div class="dashboard-split">
    <div class="card">
        <div class="panel-header"><h3>Informasi Pribadi</h3></div>
        <div class="kv-row"><span class="kv-label">Username</span><span class="kv-val">@<?= e($user['username']) ?></span></div>
        <div class="kv-row"><span class="kv-label">Email</span><span class="kv-val"><?= e($user['email']) ?></span></div>
        <div class="kv-row"><span class="kv-label">No. HP / WhatsApp</span><span class="kv-val"><?= e($user['no_hp']) ?></span></div>
        <div class="kv-row"><span class="kv-label">Tanggal bergabung</span><span class="kv-val"><?= e(tgl_indo($user['tgl_bergabung'])) ?></span></div>
    </div>

    <div class="card">
        <div class="panel-header"><h3>Preferensi</h3></div>
        <div class="kv-row"><span class="kv-label">Genre favorit</span><span class="kv-val"><?= e($user['genre_favorit']) ?></span></div>
        <div class="kv-row"><span class="kv-label">Bahasa bacaan</span><span class="kv-val"><?= e($user['bahasa_bacaan']) ?></span></div>
        <div class="kv-row">
            <span class="kv-label">Pengingat tenggat</span>
            <span class="badge <?= (int) $user['pengingat_tenggat'] === 1 ? 'badge-success' : 'badge-neutral' ?>">
                <?= (int) $user['pengingat_tenggat'] === 1 ? 'Aktif' : 'Nonaktif' ?>
            </span>
        </div>
    </div>
</div>

<!-- Modal Edit Profil -->
<div class="modal-overlay" id="editProfileModal" aria-hidden="true">
    <div class="modal-card">
        <div class="modal-header">
            <h3>Edit Profil Saya</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('peminjam/profil.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profil">
            <div class="modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Nama Lengkap <span class="req">*</span></label>
                        <input type="text" name="nama" class="form-control" value="<?= e($user['nama']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Username <span class="req">*</span></label>
                        <input type="text" name="username" class="form-control" value="<?= e($user['username']) ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Email <span class="req">*</span></label>
                        <input type="email" name="email" class="form-control" value="<?= e($user['email']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">No. HP <span class="req">*</span></label>
                        <input type="text" name="no_hp" class="form-control" value="<?= e($user['no_hp']) ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Genre Favorit</label>
                        <input type="text" name="genre_favorit" class="form-control" value="<?= e($user['genre_favorit']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Bahasa Bacaan</label>
                        <input type="text" name="bahasa_bacaan" class="form-control" value="<?= e($user['bahasa_bacaan']) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Kata Sandi Baru (kosongkan jika tidak diubah)</label>
                    <input type="password" name="new_password" class="form-control" minlength="6" placeholder="Minimal 6 karakter">
                </div>
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" name="pengingat_tenggat" value="1" <?= (int) $user['pengingat_tenggat'] === 1 ? 'checked' : '' ?>>
                    <span>Aktifkan pengingat tenggat pengembalian</span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<?php render_layout_end(); ?>
