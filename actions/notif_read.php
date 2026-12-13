<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$user = require_login($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $stmt = $pdo->prepare('UPDATE notifikasi SET sudah_dibaca = 1 WHERE id_teman = ?');
    $stmt->execute([(int) $user['id_teman']]);
    set_flash('success', 'Semua notifikasi telah ditandai dibaca.');
}

$fallback = $user['peran'] === 'admin' ? 'admin/dashboard.php' : 'peminjam/beranda.php';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
if ($referer && str_starts_with(parse_url($referer, PHP_URL_PATH) ?? '', base_path())) {
    header('Location: ' . $referer);
    exit;
}
redirect($fallback);
