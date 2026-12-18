<?php
/**
 * Manajemen sesi, autentikasi, CSRF, dan flash message untuk Buku.in.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('APP_SECRET', 'buku_in_pro11_secret_2026');

/**
 * Menghitung base URL proyek secara dinamis (mendukung localhost/buku.in atau virtual host).
 */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appRoot = realpath(dirname(__DIR__));

    if ($docRoot && $appRoot) {
        $docNorm = str_replace('\\', '/', $docRoot);
        $appNorm = str_replace('\\', '/', $appRoot);
        if (stripos($appNorm, $docNorm) === 0) {
            $rel = trim(substr($appNorm, strlen($docNorm)), '/');
            $base = $rel === '' ? '' : '/' . $rel;
            return $base;
        }
    }

    $base = '';
    return $base;
}

function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    $base = base_path();
    return $clean === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $clean;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type, // 'success' | 'error' | 'warning' | 'info'
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function set_remember_cookie(array $user): void
{
    $sig = hash_hmac('sha256', $user['id_teman'] . '|' . $user['password'], APP_SECRET);
    $val = $user['id_teman'] . ':' . $sig;
    setcookie('bukuin_remember', $val, [
        'expires'  => time() + (86400 * 14),
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_remember_cookie(): void
{
    setcookie('bukuin_remember', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function current_user(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id']) && !empty($_COOKIE['bukuin_remember'])) {
        $parts = explode(':', $_COOKIE['bukuin_remember'], 2);
        if (count($parts) === 2 && ctype_digit($parts[0])) {
            $stmt = $pdo->prepare('SELECT * FROM teman WHERE id_teman = ? LIMIT 1');
            $stmt->execute([(int) $parts[0]]);
            $candidate = $stmt->fetch();
            if ($candidate && $candidate['status'] === 'Aktif' && $candidate['peran'] === 'admin' && !empty($candidate['password'])) {
                $expected = hash_hmac('sha256', $candidate['id_teman'] . '|' . $candidate['password'], APP_SECRET);
                if (hash_equals($expected, $parts[1])) {
                    $_SESSION['user_id'] = (int) $candidate['id_teman'];
                }
            }
        }
    }

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM teman WHERE id_teman = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'Aktif' || $user['peran'] !== 'admin') {
        unset($_SESSION['user_id']);
        clear_remember_cookie();
        return null;
    }

    return $user;
}

function require_login(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user) {
        set_flash('warning', 'Silakan masuk ke akun Anda terlebih dahulu.');
        redirect('index.php');
    }
    return $user;
}

function require_role(PDO $pdo, string $role): array
{
    $user = require_login($pdo);
    if ($user['peran'] !== $role) {
        redirect($user['peran'] === 'admin' ? 'admin/dashboard.php' : 'index.php');
    }
    return $user;
}
