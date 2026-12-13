<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/layout.php';

$user = require_role($pdo, 'admin');
sync_terlambat_status($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('admin/peminjaman.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_loan') {
        $idTeman = (int) ($_POST['id_teman'] ?? 0);
        $idKoleksi = (int) ($_POST['id_koleksi'] ?? 0);
        $tglPinjam = trim((string) ($_POST['tgl_pinjam'] ?? date('Y-m-d')));
        $batasKembali = trim((string) ($_POST['batas_kembali'] ?? ''));
        $catatan = trim((string) ($_POST['catatan'] ?? ''));

        if ($idTeman <= 0 || $idKoleksi <= 0 || $tglPinjam === '' || $batasKembali === '') {
            set_flash('error', 'Peminjam, buku, tanggal pinjam, dan batas kembali wajib diisi.');
            redirect('admin/peminjaman.php');
        }
        if ($batasKembali < $tglPinjam) {
            set_flash('error', 'Batas kembali tidak boleh lebih awal dari tanggal pinjam.');
            redirect('admin/peminjaman.php');
        }

        try {
            $pdo->beginTransaction();
            $bkStmt = $pdo->prepare('SELECT judul, stok FROM koleksi WHERE id_koleksi = ? FOR UPDATE');
            $bkStmt->execute([$idKoleksi]);
            $book = $bkStmt->fetch();

            if (!$book || (int) $book['stok'] <= 0) {
                $pdo->rollBack();
                set_flash('error', 'Stok buku sedang kosong / tidak tersedia.');
                redirect('admin/peminjaman.php');
            }

            $statusAwal = $batasKembali < date('Y-m-d') ? 'Terlambat' : 'Dipinjam';
            $ins = $pdo->prepare("
                INSERT INTO pinjam_koleksi (id_koleksi, id_teman, tgl_pinjam, batas_kembali, status, catatan)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$idKoleksi, $idTeman, $tglPinjam, $batasKembali, $statusAwal, $catatan !== '' ? $catatan : null]);

            $pdo->prepare('UPDATE koleksi SET stok = stok - 1 WHERE id_koleksi = ?')->execute([$idKoleksi]);
            sync_koleksi_status($pdo, $idKoleksi);
            $pdo->commit();

            notify_user(
                $pdo,
                $idTeman,
                $idKoleksi,
                'Peminjaman Dicatat',
                'Peminjaman buku "' . $book['judul'] . '" dicatat Admin dengan batas kembali ' . tgl_indo($batasKembali) . '.',
                'transaksi'
            );
            set_flash('success', 'Transaksi peminjaman berhasil dicatat.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Gagal mencatat transaksi peminjaman.');
        }
        redirect('admin/peminjaman.php');
    }

    if ($action === 'approve' || $action === 'reject' || $action === 'return' || $action === 'delete') {
        $idPinjam = (int) ($_POST['id_pinjam'] ?? 0);
        if ($idPinjam <= 0) {
            redirect('admin/peminjaman.php');
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                SELECT p.*, k.judul, k.stok
                FROM pinjam_koleksi p
                JOIN koleksi k ON k.id_koleksi = p.id_koleksi
                WHERE p.id_pinjam = ? FOR UPDATE
            ");
            $stmt->execute([$idPinjam]);
            $loan = $stmt->fetch();

            if (!$loan) {
                $pdo->rollBack();
                set_flash('error', 'Data transaksi tidak ditemukan.');
                redirect('admin/peminjaman.php');
            }

            $idKoleksi = (int) $loan['id_koleksi'];
            $idTeman = (int) $loan['id_teman'];

            if ($action === 'approve') {
                if ($loan['status'] !== 'Menunggu') {
                    $pdo->rollBack();
                    set_flash('error', 'Hanya pengajuan berstatus Menunggu yang dapat disetujui.');
                    redirect('admin/peminjaman.php');
                }
                if ((int) $loan['stok'] <= 0) {
                    $pdo->rollBack();
                    set_flash('error', 'Stok buku sudah habis.');
                    redirect('admin/peminjaman.php');
                }
                $newStatus = $loan['batas_kembali'] < date('Y-m-d') ? 'Terlambat' : 'Dipinjam';
                $pdo->prepare('UPDATE pinjam_koleksi SET status = ? WHERE id_pinjam = ?')->execute([$newStatus, $idPinjam]);
                $pdo->prepare('UPDATE koleksi SET stok = stok - 1 WHERE id_koleksi = ?')->execute([$idKoleksi]);
                sync_koleksi_status($pdo, $idKoleksi);
                $pdo->commit();

                notify_user(
                    $pdo,
                    $idTeman,
                    $idKoleksi,
                    'Peminjaman Disetujui',
                    'Pengajuan pinjam "' . $loan['judul'] . '" telah disetujui. Batas kembali: ' . tgl_indo($loan['batas_kembali']) . '.',
                    'transaksi'
                );
                set_flash('success', 'Pengajuan peminjaman disetujui.');
            } elseif ($action === 'reject') {
                if ($loan['status'] !== 'Menunggu') {
                    $pdo->rollBack();
                    set_flash('error', 'Hanya pengajuan Menunggu yang dapat ditolak.');
                    redirect('admin/peminjaman.php');
                }
                $pdo->prepare("UPDATE pinjam_koleksi SET status = 'Ditolak' WHERE id_pinjam = ?")->execute([$idPinjam]);
                $pdo->commit();

                notify_user(
                    $pdo,
                    $idTeman,
                    $idKoleksi,
                    'Pengajuan Ditolak',
                    'Maaf, pengajuan peminjaman buku "' . $loan['judul'] . '" belum dapat disetujui.',
                    'transaksi'
                );
                set_flash('info', 'Pengajuan peminjaman ditolak.');
            } elseif ($action === 'return') {
                if (!in_array($loan['status'], ['Dipinjam', 'Terlambat'], true)) {
                    $pdo->rollBack();
                    set_flash('error', 'Buku ini tidak dalam status sedang dipinjam.');
                    redirect('admin/peminjaman.php');
                }
                $tglKembali = trim((string) ($_POST['tgl_kembali'] ?? date('Y-m-d')));
                if ($tglKembali === '') {
                    $tglKembali = date('Y-m-d');
                }
                $pdo->prepare("UPDATE pinjam_koleksi SET status = 'Dikembalikan', tgl_kembali = ? WHERE id_pinjam = ?")
                    ->execute([$tglKembali, $idPinjam]);
                $pdo->prepare('UPDATE koleksi SET stok = stok + 1 WHERE id_koleksi = ?')->execute([$idKoleksi]);
                sync_koleksi_status($pdo, $idKoleksi);
                $pdo->commit();

                notify_user(
                    $pdo,
                    $idTeman,
                    $idKoleksi,
                    'Buku Dikembalikan',
                    'Terima kasih! Pengembalian "' . $loan['judul'] . '" telah dicatat oleh Admin.',
                    'transaksi'
                );
                set_flash('success', 'Pengembalian buku berhasil dicatat dan stok diperbarui.');
            } elseif ($action === 'delete') {
                if (in_array($loan['status'], ['Dipinjam', 'Terlambat'], true)) {
                    $pdo->prepare('UPDATE koleksi SET stok = stok + 1 WHERE id_koleksi = ?')->execute([$idKoleksi]);
                    sync_koleksi_status($pdo, $idKoleksi);
                }
                $pdo->prepare('DELETE FROM pinjam_koleksi WHERE id_pinjam = ?')->execute([$idPinjam]);
                $pdo->commit();
                set_flash('success', 'Data transaksi berhasil dihapus.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Terjadi kesalahan saat memproses transaksi.');
        }

        redirect('admin/peminjaman.php');
    }
}

$tab = trim((string) ($_GET['tab'] ?? 'Semua'));
$validTabs = ['Semua', 'Dipinjam', 'Menunggu', 'Terlambat', 'Selesai'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'Semua';
}

$where = [];
$params = [];
if ($tab === 'Selesai') {
    $where[] = "p.status = 'Dikembalikan'";
} elseif ($tab !== 'Semua') {
    $where[] = 'p.status = ?';
    $params[] = $tab;
}

$sql = "
    SELECT p.*, k.judul, k.penulis, k.cover_gambar, k.warna_cover, t.nama AS nama_peminjam, t.no_hp
    FROM pinjam_koleksi p
    JOIN koleksi k ON k.id_koleksi = p.id_koleksi
    JOIN teman t ON t.id_teman = p.id_teman
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY p.created_at DESC, p.id_pinjam DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$borrowers = $pdo->query("SELECT id_teman, nama, email FROM teman WHERE peran = 'peminjam' AND status = 'Aktif' ORDER BY nama ASC")->fetchAll();
$availBooks = $pdo->query("SELECT id_koleksi, judul, stok FROM koleksi WHERE stok > 0 ORDER BY judul ASC")->fetchAll();

render_layout_start($pdo, $user, 'Status Peminjaman', 'peminjaman');
?>

<div class="page-header">
    <div>
        <div class="page-kicker">OPERASIONAL</div>
        <h1 class="page-title">Status Peminjaman</h1>
        <p class="page-subtitle">Tinjau pengajuan, pantau tenggat, dan kelola pengembalian koleksi.</p>
    </div>
    <button type="button" class="btn btn-primary" data-open-modal="newLoanModal">+ Catat Peminjaman</button>
</div>

<div class="chip-row" style="margin-bottom:18px;">
    <?php foreach ($validTabs as $t): ?>
        <a href="<?= e(url('admin/peminjaman.php?tab=' . urlencode($t))) ?>"
           class="chip <?= $tab === $t ? 'active' : '' ?>"><?= e($t) ?></a>
    <?php endforeach; ?>
</div>

<div class="table-card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Peminjam</th>
                    <th>Judul Buku</th>
                    <th>Tanggal Pinjam</th>
                    <th>Batas Kembali</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <h3>Data tidak ditemukan</h3>
                                <p>Belum ada transaksi pada status ini.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td>
                                <div class="item-title"><?= e($r['nama_peminjam']) ?></div>
                                <div class="item-sub"><?= e($r['no_hp']) ?></div>
                            </td>
                            <td>
                                <div class="item-cell">
                                    <?= render_book_cover($r, 'cover-sm') ?>
                                    <div>
                                        <div class="item-title"><?= e($r['judul']) ?></div>
                                        <div class="item-sub"><?= e($r['penulis']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= e(tgl_indo($r['tgl_pinjam'])) ?></td>
                            <td><?= e(tgl_indo($r['batas_kembali'])) ?></td>
                            <td><span class="badge <?= e(badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                            <td>
                                <button type="button" class="btn btn-outline btn-sm"
                                        onclick='openLoanDetail(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Detail</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Catat Peminjaman Langsung -->
<div class="modal-overlay" id="newLoanModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3>Catat Peminjaman Baru</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <form method="POST" action="<?= e(url('admin/peminjaman.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_loan">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Peminjam / Teman <span class="req">*</span></label>
                    <select name="id_teman" class="form-control" required>
                        <option value="">-- Pilih Peminjam --</option>
                        <?php foreach ($borrowers as $br): ?>
                            <option value="<?= (int) $br['id_teman'] ?>"><?= e($br['nama']) ?> (<?= e($br['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Koleksi Buku <span class="req">*</span></label>
                    <select name="id_koleksi" class="form-control" required>
                        <option value="">-- Pilih Buku Tersedia --</option>
                        <?php foreach ($availBooks as $ab): ?>
                            <option value="<?= (int) $ab['id_koleksi'] ?>"><?= e($ab['judul']) ?> (Stok: <?= (int) $ab['stok'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Tanggal Pinjam <span class="req">*</span></label>
                        <input type="date" name="tgl_pinjam" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Batas Kembali <span class="req">*</span></label>
                        <input type="date" name="batas_kembali" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Catatan</label>
                    <input type="text" name="catatan" class="form-control" placeholder="Catatan opsional">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Peminjaman</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Detail & Tindakan Transaksi -->
<div class="modal-overlay" id="loanDetailModal" aria-hidden="true">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3>Detail Transaksi Peminjaman</h3>
            <button type="button" class="modal-close" data-close-modal>&times;</button>
        </div>
        <div class="modal-body">
            <div class="kv-row"><span class="kv-label">Peminjam</span><span class="kv-val" id="ldPeminjam"></span></div>
            <div class="kv-row"><span class="kv-label">No. HP</span><span class="kv-val" id="ldHp"></span></div>
            <div class="kv-row"><span class="kv-label">Judul Buku</span><span class="kv-val" id="ldBuku"></span></div>
            <div class="kv-row"><span class="kv-label">Tanggal Pinjam</span><span class="kv-val" id="ldTglPinjam"></span></div>
            <div class="kv-row"><span class="kv-label">Batas Kembali</span><span class="kv-val" id="ldBatas"></span></div>
            <div class="kv-row"><span class="kv-label">Tanggal Kembali</span><span class="kv-val" id="ldTglKembali"></span></div>
            <div class="kv-row"><span class="kv-label">Status</span><span class="kv-val" id="ldStatus"></span></div>
            <div class="kv-row"><span class="kv-label">Catatan</span><span class="kv-val" id="ldCatatan"></span></div>

            <div id="ldActionsWrap" style="margin-top:18px;display:flex;flex-direction:column;gap:10px;"></div>
        </div>
    </div>
</div>

<script>
const csrfFieldHtml = <?= json_encode(csrf_field()) ?>;
const loanActionUrl = <?= json_encode(url('admin/peminjaman.php')) ?>;

function openLoanDetail(loan) {
    document.getElementById('ldPeminjam').textContent = loan.nama_peminjam || '-';
    document.getElementById('ldHp').textContent = loan.no_hp || '-';
    document.getElementById('ldBuku').textContent = loan.judul || '-';
    document.getElementById('ldTglPinjam').textContent = loan.tgl_pinjam || '-';
    document.getElementById('ldBatas').textContent = loan.batas_kembali || '-';
    document.getElementById('ldTglKembali').textContent = loan.tgl_kembali || 'Belum dikembalikan';
    document.getElementById('ldStatus').textContent = loan.status || '-';
    document.getElementById('ldCatatan').textContent = loan.catatan || '-';

    const wrap = document.getElementById('ldActionsWrap');
    let html = '';

    if (loan.status === 'Menunggu') {
        html += `
            <form method="POST" action="${loanActionUrl}">
                ${csrfFieldHtml}
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id_pinjam" value="${loan.id_pinjam}">
                <button type="submit" class="btn btn-success btn-block">Setujui Peminjaman</button>
            </form>
            <form method="POST" action="${loanActionUrl}">
                ${csrfFieldHtml}
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="id_pinjam" value="${loan.id_pinjam}">
                <button type="submit" class="btn btn-outline btn-block" data-confirm="Tolak pengajuan peminjaman ini?">Tolak Pengajuan</button>
            </form>
        `;
    } else if (loan.status === 'Dipinjam' || loan.status === 'Terlambat') {
        const today = new Date().toISOString().slice(0, 10);
        html += `
            <form method="POST" action="${loanActionUrl}">
                ${csrfFieldHtml}
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="id_pinjam" value="${loan.id_pinjam}">
                <div class="form-group">
                    <label class="form-label">Tanggal Dikembalikan</label>
                    <input type="date" name="tgl_kembali" class="form-control" value="${today}" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Tandai Sudah Dikembalikan</button>
            </form>
        `;
    }

    html += `
        <form method="POST" action="${loanActionUrl}">
            ${csrfFieldHtml}
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id_pinjam" value="${loan.id_pinjam}">
            <button type="submit" class="btn btn-danger btn-block" data-confirm="Hapus data transaksi yang salah ini?">Hapus Transaksi</button>
        </form>
    `;

    wrap.innerHTML = html;
    document.getElementById('loanDetailModal').classList.add('open');
}
</script>

<?php render_layout_end(); ?>
