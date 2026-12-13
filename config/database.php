<?php
/**
 * Konfigurasi koneksi database PDO untuk Buku.in (MySQL 8.4.3 / Laragon).
 */

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'buku_in');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        die('Koneksi database gagal. Pastikan MySQL berjalan dan database <strong>buku_in</strong> sudah diimpor melalui phpMyAdmin.');
    }

    return $pdo;
}

$pdo = get_pdo();
