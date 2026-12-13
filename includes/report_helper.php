<?php
/**
 * Query bersama untuk Riwayat & Laporan Peminjaman Admin (layar, CSV, dan PDF).
 */

function parse_report_filters(array $source): array
{
    return [
        'q'       => trim((string) ($source['q'] ?? '')),
        'genre'   => (int) ($source['genre'] ?? 0),
        'status'  => trim((string) ($source['status'] ?? '')),
        'periode' => trim((string) ($source['periode'] ?? '')),
    ];
}

function fetch_riwayat_report(PDO $pdo, array $filters): array
{
    $where = [];
    $params = [];

    if ($filters['q'] !== '') {
        $where[] = '(t.nama LIKE ? OR k.judul LIKE ? OR k.penulis LIKE ?)';
        $like = '%' . $filters['q'] . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if ($filters['genre'] > 0) {
        $where[] = 'k.id_genre = ?';
        $params[] = $filters['genre'];
    }

    if ($filters['status'] !== '') {
        if ($filters['status'] === 'Selesai') {
            $where[] = "p.status = 'Dikembalikan'";
        } else {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }
    }

    if ($filters['periode'] !== '' && preg_match('/^\d{4}-\d{2}$/', $filters['periode'])) {
        $where[] = "DATE_FORMAT(p.tgl_pinjam, '%Y-%m') = ?";
        $params[] = $filters['periode'];
    }

    $sql = "
        SELECT p.*, k.judul, k.penulis, k.jenis, k.cover_gambar, k.warna_cover,
               g.nama_genre, t.nama AS nama_peminjam, t.no_hp
        FROM pinjam_koleksi p
        JOIN koleksi k ON k.id_koleksi = p.id_koleksi
        JOIN genre g ON g.id_genre = k.id_genre
        JOIN teman t ON t.id_teman = p.id_teman
    ";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY p.tgl_pinjam DESC, p.id_pinjam DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $summary = [
        'total'     => count($rows),
        'dipinjam'  => 0,
        'terlambat' => 0,
        'menunggu'  => 0,
        'selesai'   => 0,
    ];
    foreach ($rows as $r) {
        match ($r['status']) {
            'Dipinjam'     => $summary['dipinjam']++,
            'Terlambat'    => $summary['terlambat']++,
            'Menunggu'     => $summary['menunggu']++,
            'Dikembalikan' => $summary['selesai']++,
            default        => null,
        };
    }

    return ['rows' => $rows, 'summary' => $summary];
}
