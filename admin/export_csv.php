<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/report_helper.php';

require_role($pdo, 'admin');
sync_terlambat_status($pdo);

$filters = parse_report_filters($_GET);
$report = fetch_riwayat_report($pdo, $filters);
$rows = $report['rows'];
$summary = $report['summary'];

$filename = 'laporan-peminjaman-buku-in-' . date('Ymd-His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
// UTF-8 BOM agar Excel membaca karakter dengan rapi
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['No', 'Peminjam', 'No HP', 'Judul Buku', 'Penulis', 'Jenis', 'Genre', 'Tanggal Pinjam', 'Batas Kembali', 'Tanggal Kembali', 'Status']);

foreach ($rows as $idx => $r) {
    $statusLabel = $r['status'] === 'Dikembalikan' ? 'Selesai' : $r['status'];
    fputcsv($out, [
        $idx + 1,
        $r['nama_peminjam'],
        $r['no_hp'],
        $r['judul'],
        $r['penulis'],
        $r['jenis'],
        $r['nama_genre'],
        $r['tgl_pinjam'],
        $r['batas_kembali'],
        $r['tgl_kembali'] ?? '-',
        $statusLabel,
    ]);
}

fputcsv($out, []);
fputcsv($out, ['Ringkasan', 'Total: ' . $summary['total'], 'Dipinjam: ' . $summary['dipinjam'], 'Terlambat: ' . $summary['terlambat'], 'Menunggu: ' . $summary['menunggu'], 'Selesai: ' . $summary['selesai']]);

fclose($out);
exit;
