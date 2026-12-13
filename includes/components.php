<?php
/**
 * Komponen UI reusable untuk kartu buku dan ikon genre.
 */

function genre_icon_svg(string $icon): string
{
    return match ($icon) {
        'heart' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20.5s-7-4.5-9-9a5.2 5.2 0 0 1 9-4.5 5.2 5.2 0 0 1 9 4.5c-2 4.5-9 9-9 9Z"/></svg>',
        'star' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.1 8.3 22 9.3 17 14.1 18.2 21 12 17.7 5.8 21 7 14.1 2 9.3 8.9 8.3 12 2"/></svg>',
        'bolt' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>',
        'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
        'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
        'spark' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 3 1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/></svg>',
        'feather' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.2 4.8a6 6 0 0 0-8.5 0L5 11.5V19h7.5l6.7-6.7a6 6 0 0 0 0-8.5Z"/><path d="M16 8 2 22"/></svg>',
        default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16"/></svg>',
    };
}

function genre_color_css(string $color): string
{
    return match ($color) {
        'coral'   => '#e11d48',
        'ocean'   => '#2563eb',
        'amber'   => '#d97706',
        'emerald' => '#059669',
        'plum'    => '#9333ea',
        'navy'    => '#1e293b',
        'crimson' => '#be123c',
        default   => '#5b52f0',
    };
}

function render_book_card(array $b, bool $inWishlist = false, bool $showWishlistBtn = true): void
{
    $isAvailable = ((int) $b['stok']) > 0 && $b['status'] === 'Tersedia';
    $statusText = $isAvailable ? 'Tersedia' : 'Dipinjam';
    $statusClass = $isAvailable ? 'tersedia' : 'dipinjam';
    ?>
    <article class="book-card">
        <div class="book-cover-wrap">
            <?= render_book_cover($b, 'cover-lg') ?>
            <span class="cover-status-pill <?= $statusClass ?>"><?= e($statusText) ?></span>

            <?php if ($showWishlistBtn): ?>
                <form action="<?= e(url('actions/wishlist_toggle.php')) ?>" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id_koleksi" value="<?= (int) $b['id_koleksi'] ?>">
                    <button type="submit" class="wishlist-float-btn <?= $inWishlist ? 'active' : '' ?>" title="<?= $inWishlist ? 'Hapus dari Wishlist' : 'Simpan ke Wishlist' ?>">
                        <svg viewBox="0 0 24 24" fill="<?= $inWishlist ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2">
                            <path d="M12 20.5s-7-4.5-9-9a5.2 5.2 0 0 1 9-4.5 5.2 5.2 0 0 1 9 4.5c-2 4.5-9 9-9 9Z"/>
                        </svg>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="book-meta-line"><?= e($b['nama_genre']) ?> &middot; <?= e(strtolower($b['jenis'])) ?></div>
        <h3 class="book-title"><?= e($b['judul']) ?></h3>
        <div class="book-author"><?= e($b['penulis']) ?></div>
        <div class="book-rating">
            &#9733; <?= e(number_format((float) $b['rating'], 1)) ?>
            <span>(<?= (int) $b['jumlah_ulasan'] ?>)</span>
        </div>

        <a href="<?= e(url('peminjam/detail_buku.php?id=' . (int) $b['id_koleksi'])) ?>" class="btn btn-outline btn-sm" style="margin-top:auto;">Lihat Detail</a>
    </article>
    <?php
}
