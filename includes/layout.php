<?php
/**
 * Komponen tata letak utama (Sidebar, Topbar, Notifikasi, Flash, Modal Konfirmasi).
 */

function nav_icon_svg(string $name): string
{
    return match ($name) {
        'home' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/></svg>',
        'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
        'book' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16"/><path d="M8 7h8"/></svg>',
        'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
        'heart' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20.5s-7-4.5-9-9a5.2 5.2 0 0 1 9-4.5 5.2 5.2 0 0 1 9 4.5c-2 4.5-9 9-9 9Z"/></svg>',
        'user' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>',
        'grid' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
        'tag' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.6 13.4 12.6 21.4a2 2 0 0 1-2.8 0l-6.4-6.4a2 2 0 0 1 0-2.8l8-8H19a2 2 0 0 1 2 2v7.6a2 2 0 0 1-.4.6Z"/><circle cx="15.5" cy="8.5" r="1.5"/></svg>',
        'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'bell' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
        'logout' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>',
        default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>',
    };
}

function render_layout_start(PDO $pdo, array $user, string $pageTitle, string $activeMenu, string $globalSearch = ''): void
{
    $isAdmin = $user['peran'] === 'admin';
    $menuItems = $isAdmin
        ? [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'grid', 'href' => 'admin/dashboard.php'],
            ['key' => 'buku', 'label' => 'Kelola Buku', 'icon' => 'book', 'href' => 'admin/buku.php'],
            ['key' => 'kategori', 'label' => 'Kategori', 'icon' => 'tag', 'href' => 'admin/kategori.php'],
            ['key' => 'peminjaman', 'label' => 'Peminjaman', 'icon' => 'clock', 'href' => 'admin/peminjaman.php'],
            ['key' => 'pengguna', 'label' => 'Pengguna', 'icon' => 'users', 'href' => 'admin/pengguna.php'],
            ['key' => 'riwayat', 'label' => 'Riwayat', 'icon' => 'clock', 'href' => 'admin/riwayat.php'],
        ]
        : [
            ['key' => 'beranda', 'label' => 'Beranda', 'icon' => 'home', 'href' => 'peminjam/beranda.php'],
            ['key' => 'cari', 'label' => 'Cari Buku', 'icon' => 'search', 'href' => 'peminjam/cari.php'],
            ['key' => 'peminjaman', 'label' => 'Peminjaman', 'icon' => 'book', 'href' => 'peminjam/peminjaman.php'],
            ['key' => 'riwayat', 'label' => 'Riwayat', 'icon' => 'clock', 'href' => 'peminjam/riwayat.php'],
            ['key' => 'wishlist', 'label' => 'Wishlist', 'icon' => 'heart', 'href' => 'peminjam/wishlist.php'],
            ['key' => 'profil', 'label' => 'Profil', 'icon' => 'user', 'href' => 'peminjam/profil.php'],
        ];

    $searchAction = $isAdmin ? url('admin/buku.php') : url('peminjam/cari.php');
    $notifData = get_user_notifications($pdo, (int) $user['id_teman'], 8);
    $flash = get_flash();
    $roleLabel = $isAdmin ? 'Administrator' : 'Peminjam';
    $initials = user_initials($user['nama']);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — Buku.in</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="app-body">
<div class="app-shell">
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-top">
            <a href="<?= e(url($isAdmin ? 'admin/dashboard.php' : 'peminjam/beranda.php')) ?>" class="brand-logo">
                <span class="brand-badge">
                    <?= nav_icon_svg('book') ?>
                </span>
                <span class="brand-name">Buku.in</span>
            </a>

            <div class="sidebar-section-label">MENU UTAMA</div>
            <nav class="sidebar-nav">
                <?php foreach ($menuItems as $item): ?>
                    <a href="<?= e(url($item['href'])) ?>" class="nav-link <?= $activeMenu === $item['key'] ? 'active' : '' ?>">
                        <span class="nav-icon"><?= nav_icon_svg($item['icon']) ?></span>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <div class="sidebar-bottom">
            <a href="<?= e(url('logout.php')) ?>" class="nav-link nav-logout" data-confirm="Apakah Anda yakin ingin keluar dari Buku.in?">
                <span class="nav-icon"><?= nav_icon_svg('logout') ?></span>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <form action="<?= e($searchAction) ?>" method="GET" class="global-search">
                    <span class="search-icon"><?= nav_icon_svg('search') ?></span>
                    <input type="text" name="q" value="<?= e($globalSearch) ?>" placeholder="Cari buku, penulis, atau penerbit...">
                </form>
            </div>

            <div class="topbar-right">
                <div class="notif-wrap">
                    <button type="button" class="icon-btn notif-trigger" id="notifToggleBtn" aria-label="Notifikasi">
                        <?= nav_icon_svg('bell') ?>
                        <?php if ($notifData['unread_count'] > 0): ?>
                            <span class="notif-dot"><?= $notifData['unread_count'] > 9 ? '9+' : $notifData['unread_count'] ?></span>
                        <?php endif; ?>
                    </button>

                    <div class="notif-dropdown" id="notifDropdown">
                        <div class="notif-header">
                            <strong>Notifikasi</strong>
                            <?php if ($notifData['unread_count'] > 0): ?>
                                <form action="<?= e(url('actions/notif_read.php')) ?>" method="POST">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="link-btn">Tandai dibaca</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <div class="notif-list">
                            <?php if (empty($notifData['items'])): ?>
                                <div class="notif-empty">Belum ada notifikasi.</div>
                            <?php else: ?>
                                <?php foreach ($notifData['items'] as $n): ?>
                                    <?php
                                    $targetUrl = $isAdmin
                                        ? url('admin/peminjaman.php')
                                        : (!empty($n['id_koleksi']) ? url('peminjam/detail_buku.php?id=' . (int) $n['id_koleksi']) : url('peminjam/peminjaman.php'));
                                    ?>
                                    <a href="<?= e($targetUrl) ?>" class="notif-item <?= (int) $n['sudah_dibaca'] === 0 ? 'unread' : '' ?>">
                                        <div class="notif-title"><?= e($n['judul']) ?></div>
                                        <div class="notif-msg"><?= e($n['pesan']) ?></div>
                                        <div class="notif-time"><?= e(tgl_indo($n['created_at'])) ?></div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <a href="<?= e(url($isAdmin ? 'admin/pengguna.php' : 'peminjam/profil.php')) ?>" class="user-pill">
                    <span class="avatar-circle"><?= e($initials) ?></span>
                    <span class="user-meta">
                        <span class="user-name"><?= e($user['nama']) ?></span>
                        <span class="user-role"><?= e($roleLabel) ?></span>
                    </span>
                </a>
            </div>
        </header>

        <main class="page-content">
            <?php if ($flash): ?>
                <div class="flash-alert flash-<?= e($flash['type']) ?>" role="alert">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="flash-close" onclick="this.parentElement.remove()">&times;</button>
                </div>
            <?php endif; ?>
    <?php
}

function render_layout_end(): void
{
    ?>
        </main>
    </div>
</div>

<!-- Modal Konfirmasi Global (PRD: Sebelum menghapus/aksi penting tampilkan dialog konfirmasi) -->
<div class="modal-overlay" id="confirmModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3>Konfirmasi Tindakan</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmModalMessage">Apakah Anda yakin ingin melanjutkan?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
            <button type="button" class="btn btn-danger" id="confirmModalProceed">Ya, Lanjutkan</button>
        </div>
    </div>
</div>

<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
