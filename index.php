<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$loggedIn = current_user($pdo);
if ($loggedIn) {
    redirect($loggedIn['peran'] === 'admin' ? 'admin/dashboard.php' : 'peminjam/beranda.php');
}

$error = '';
$emailInput = 'peminjam@demo.com';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } else {
        $action = $_POST['action'] ?? 'login';

        if ($action === 'reset_password') {
            $identifier = trim((string) ($_POST['reset_identifier'] ?? ''));
            $newPass = (string) ($_POST['reset_password'] ?? '');
            $confirmPass = (string) ($_POST['reset_password_confirm'] ?? '');

            if ($identifier === '' || $newPass === '' || $confirmPass === '') {
                set_flash('error', 'Semua kolom reset kata sandi wajib diisi.');
            } elseif (strlen($newPass) < 6) {
                set_flash('error', 'Kata sandi baru minimal 6 karakter.');
            } elseif ($newPass !== $confirmPass) {
                set_flash('error', 'Konfirmasi kata sandi baru tidak cocok.');
            } else {
                $stmt = $pdo->prepare('SELECT id_teman, nama FROM teman WHERE email = ? OR username = ? LIMIT 1');
                $stmt->execute([$identifier, $identifier]);
                $target = $stmt->fetch();

                if (!$target) {
                    set_flash('error', 'Akun dengan email atau username tersebut tidak ditemukan.');
                } else {
                    $hash = password_hash($newPass, PASSWORD_DEFAULT);
                    $upd = $pdo->prepare('UPDATE teman SET password = ? WHERE id_teman = ?');
                    $upd->execute([$hash, (int) $target['id_teman']]);
                    set_flash('success', 'Kata sandi untuk ' . $target['nama'] . ' berhasil diperbarui. Silakan masuk.');
                }
            }
            redirect('index.php');
        }

        // Login normal
        $emailInput = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $remember = !empty($_POST['remember']);

        if ($emailInput === '' || $password === '') {
            $error = 'Email/username dan kata sandi wajib diisi.';
        } else {
            $stmt = $pdo->prepare('SELECT * FROM teman WHERE email = ? OR username = ? LIMIT 1');
            $stmt->execute([$emailInput, $emailInput]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password'])) {
                $error = 'Email/username atau kata sandi salah.';
            } elseif ($user['status'] !== 'Aktif') {
                $error = 'Akun Anda sedang dinonaktifkan. Hubungi Admin Buku.in.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id_teman'];
                if ($remember) {
                    set_remember_cookie($user);
                } else {
                    clear_remember_cookie();
                }
                set_flash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
                redirect($user['peran'] === 'admin' ? 'admin/dashboard.php' : 'peminjam/beranda.php');
            }
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk ke Buku.in</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="auth-page">
<div class="auth-container">
    <section class="auth-hero">
        <div>
            <div class="auth-brand">
                <span class="auth-brand-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16"/></svg>
                </span>
                <span>Buku.in</span>
            </div>

            <span class="auth-tag">PERPUSTAKAAN DIGITAL</span>
            <h1>Temukan cerita yang akan kamu ingat.</h1>
            <p>Kelola koleksi novel dan komik pribadi, pantau teman yang meminjam, dan nikmati pengalaman membaca yang lebih teratur.</p>
        </div>

        <div class="auth-illustration" aria-hidden="true">
            <div class="ill-book ill-1"></div>
            <div class="ill-book ill-2"></div>
            <div class="ill-book ill-3"></div>
            <div class="ill-book ill-4"></div>
        </div>

        <div class="auth-footnote">&#9734; Ruang kecil untuk cerita-cerita besar.</div>
    </section>

    <section class="auth-form-panel">
        <div class="auth-kicker">SELAMAT DATANG</div>
        <h2>Masuk ke Buku.in</h2>
        <p class="auth-sub">Gunakan akun Anda atau klik akun demo di bawah untuk menjelajahi aplikasi.</p>

        <?php if ($flash): ?>
            <div class="flash-alert flash-<?= e($flash['type']) ?>">
                <span><?= e($flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="flash-alert flash-error">
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('index.php')) ?>" id="loginForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">

            <div class="form-group">
                <label class="form-label" for="identifierInput">Email atau username <span class="req">*</span></label>
                <input type="text" id="identifierInput" name="identifier" class="form-control" value="<?= e($emailInput) ?>" required placeholder="contoh@email.com">
            </div>

            <div class="form-group">
                <label class="form-label" for="passwordInput">Kata sandi <span class="req">*</span></label>
                <div class="input-with-action">
                    <input type="password" id="passwordInput" name="password" class="form-control" value="demo123" required placeholder="Masukkan kata sandi">
                    <button type="button" class="input-action-btn" data-toggle-password="passwordInput">Lihat</button>
                </div>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;">
                <label style="display:inline-flex;align-items:center;gap:7px;font-size:13px;color:#4b5563;cursor:pointer;">
                    <input type="checkbox" name="remember" value="1">
                    <span>Ingat saya</span>
                </label>
                <button type="button" class="link-btn" data-open-modal="resetPasswordModal">Lupa kata sandi?</button>
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="padding:12px;">Masuk ke Akun</button>
        </form>

        <div class="demo-divider">Akun demo (password: <strong>demo123</strong>)</div>

        <div class="demo-grid">
            <button type="button" class="demo-card" onclick="fillDemo('peminjam@demo.com', 'demo123')">
                <span class="demo-avatar peminjam">NS</span>
                <span class="demo-info">
                    <strong>Peminjam</strong>
                    <span>peminjam@demo.com</span>
                </span>
            </button>
            <button type="button" class="demo-card" onclick="fillDemo('admin@demo.com', 'demo123')">
                <span class="demo-avatar admin">AD</span>
                <span class="demo-info">
                    <strong>Admin</strong>
                    <span>admin@demo.com</span>
                </span>
            </button>
        </div>
    </section>
</div>

<!-- Modal Reset Kata Sandi Sederhana -->
<div class="modal-overlay" id="resetPasswordModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3>Reset Kata Sandi</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('index.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <div class="modal-body">
                <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
                    Masukkan email atau username akun Anda untuk mengatur kata sandi baru secara langsung.
                </p>
                <div class="form-group">
                    <label class="form-label">Email atau Username <span class="req">*</span></label>
                    <input type="text" name="reset_identifier" class="form-control" required placeholder="peminjam@demo.com">
                </div>
                <div class="form-group">
                    <label class="form-label">Kata Sandi Baru <span class="req">*</span></label>
                    <input type="password" name="reset_password" class="form-control" minlength="6" required placeholder="Minimal 6 karakter">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Ulangi Kata Sandi Baru <span class="req">*</span></label>
                    <input type="password" name="reset_password_confirm" class="form-control" minlength="6" required placeholder="Ketik ulang kata sandi">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Sandi Baru</button>
            </div>
        </form>
    </div>
</div>

<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<script>
function fillDemo(email, pass) {
    document.getElementById('identifierInput').value = email;
    document.getElementById('passwordInput').value = pass;
    document.getElementById('loginForm').submit();
}
</script>
</body>
</html>
