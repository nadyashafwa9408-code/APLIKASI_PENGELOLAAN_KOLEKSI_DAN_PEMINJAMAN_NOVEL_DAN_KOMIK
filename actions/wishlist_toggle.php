<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$user = require_role($pdo, 'peminjam');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $idKoleksi = (int) ($_POST['id_koleksi'] ?? 0);
    if ($idKoleksi > 0) {
        $check = $pdo->prepare('SELECT id_wishlist FROM wishlist WHERE id_teman = ? AND id_koleksi = ?');
        $check->execute([(int) $user['id_teman'], $idKoleksi]);
        $existing = $check->fetch();

        if ($existing) {
            $del = $pdo->prepare('DELETE FROM wishlist WHERE id_wishlist = ?');
            $del->execute([(int) $existing['id_wishlist']]);
            set_flash('info', 'Buku dihapus dari Wishlist Anda.');
        } else {
            $ins = $pdo->prepare('INSERT IGNORE INTO wishlist (id_teman, id_koleksi) VALUES (?, ?)');
            $ins->execute([(int) $user['id_teman'], $idKoleksi]);
            set_flash('success', 'Buku berhasil disimpan ke Wishlist.');
        }
    }
}

$referer = $_SERVER['HTTP_REFERER'] ?? '';
if ($referer && str_starts_with(parse_url($referer, PHP_URL_PATH) ?? '', base_path())) {
    header('Location: ' . $referer);
    exit;
}
redirect('peminjam/wishlist.php');
