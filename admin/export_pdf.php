<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/report_helper.php';

$user = require_role($pdo, 'admin');
sync_terlambat_status($pdo);

$filters = parse_report_filters($_GET);
$report = fetch_riwayat_report($pdo, $filters);
$rows = $report['rows'];
$summary = $report['summary'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Peminjaman Buku.in (PDF)</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <style>
        body { background: #fff; color: #111827; }
        .pdf-wrap { max-width: 980px; margin: 24px auto; padding: 24px; }
        .pdf-toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 14px; border-bottom: 1px solid #e5e7eb; }
        .pdf-head { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 18px; }
        .pdf-summary { display: flex; gap: 16px; flex-wrap: wrap; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 16px; margin-bottom: 16px; font-size: 13px; }
        @media print {
            .pdf-wrap { margin: 0; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
<div class="pdf-wrap">
    <div class="pdf-toolbar no-print">
        <a href="<?= e(url('admin/riwayat.php?' . http_build_query($filters))) ?>" class="btn btn-outline">&lsaquo; Kembali ke Riwayat</a>
        <div style="display:flex;gap:10px;">
            <a href="<?= e(url('admin/export_csv.php?' . http_build_query($filters))) ?>" class="btn btn-outline">Unduh CSV</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="pdf-head">
        <div>
            <h1 style="font-size:22px;font-weight:800;">Laporan Rekap Peminjaman — Buku.in</h1>
            <p style="color:#6b7280;font-size:13px;">Aplikasi Data Koleksi dan Peminjaman Komik/Novel Pribadi (PRO-11)</p>
        </div>
        <div style="text-align:right;font-size:12.5px;color:#4b5563;">
            <div>Dicetak oleh: <strong><?= e($user['nama']) ?></strong></div>
            <div>Tanggal cetak: <?= e(tgl_indo(date('Y-m-d'))) ?></div>
        </div>
    </div>

    <div class="pdf-summary">
        <span>Total Data: <strong><?= $summary['total'] ?></strong></span>
        <span>Dipinjam: <strong><?= $summary['dipinjam'] ?></strong></span>
        <span>Terlambat: <strong><?= $summary['terlambat'] ?></strong></span>
        <span>Menunggu: <strong><?= $summary['menunggu'] ?></strong></span>
        <span>Selesai: <strong><?= $summary['selesai'] ?></strong></span>
    </div>

    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Peminjam</th>
                    <th>Judul Buku</th>
                    <th>Genre</th>
                    <th>Tgl Pinjam</th>
                    <th>Batas Kembali</th>
                    <th>Tgl Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="8" style="text-align:center;padding:24px;">Data tidak ditemukan.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <?php $st = $r['status'] === 'Dikembalikan' ? 'Selesai' : $r['status']; ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e($r['nama_peminjam']) ?></td>
                            <td><?= e($r['judul']) ?> <span style="color:#6b7280;font-size:11.5px;">(<?= e($r['jenis']) ?>)</span></td>
                            <td><?= e($r['nama_genre']) ?></td>
                            <td><?= e(tgl_indo($r['tgl_pinjam'])) ?></td>
                            <td><?= e(tgl_indo($r['batas_kembali'])) ?></td>
                            <td><?= e(tgl_indo($r['tgl_kembali'])) ?></td>
                            <td><?= e($st) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
window.addEventListener('load', () => {
    setTimeout(() => window.print(), 350);
});
</script>
</body>
</html>
