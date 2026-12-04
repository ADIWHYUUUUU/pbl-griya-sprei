<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../controllers/ProductController.php';
require_once __DIR__ . '/../../helpers/product_pricing.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function aman($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatUkuran($value): string
{
    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') ?: '0';
}

$cartMessage = (string) ($_SESSION['cart_message'] ?? '');
$cartMessageType = ($_SESSION['cart_message_type'] ?? '') === 'success' ? 'success' : 'error';
unset($_SESSION['cart_message'], $_SESSION['cart_message_type']);

$cart = $_SESSION['cart'] ?? [];
$cart = is_array($cart) ? $cart : [];
$products = new ProductController();
$items = [];
$totalConfigurations = 0;
$selectableCartIds = [];
$cartQuantities = [];
$standardCartQuantities = [];
$cartProductsByItem = [];

foreach ($cart as $itemId => $item) {
    if (!is_string($itemId) || !preg_match('/^[a-f0-9]{32}$/D', $itemId) || !is_array($item)) {
        continue;
    }

    $productId = filter_var($item['id_produk'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $totalConfigurations++;
    $product = $productId === false ? false : $products->getProductById($productId);
    $name = (string) ($product['nama_produk'] ?? $item['nama_produk'] ?? 'Produk tidak tersedia');
    $quantity = max(0, (int) ($item['qtySprei'] ?? 0));
    $isPillowBolster = $product
        && product_is_pillow_bolster_category((string) $product['kategori_produk']);
    $mode = !$isPillowBolster && ($item['mode'] ?? 'standard') === 'custom'
        ? 'custom'
        : 'standard';
    if ($product && $quantity > 0 && $productId !== false) {
        $cartQuantities[$productId] = ($cartQuantities[$productId] ?? 0) + $quantity;
        if ($mode === 'standard') {
            $standardCartQuantities[$productId] = ($standardCartQuantities[$productId] ?? 0) + $quantity;
        }
    }
    $cartProductsByItem[$itemId] = [
        'product' => $product,
        'product_id' => $productId,
        'quantity' => $quantity,
        'mode' => $mode,
    ];

    $items[] = [
        'id' => $itemId,
        'data' => $item,
        'product' => $product,
        'name' => $name,
        'quantity' => $quantity,
        'product_id' => $productId,
    ];
}

foreach ($cartProductsByItem as $itemId => $cartItem) {
    $productId = $cartItem['product_id'];
    if (
        $cartItem['product']
        && $cartItem['quantity'] > 0
        && $productId !== false
        && $cartQuantities[$productId] <= 50
        && (
            $cartItem['mode'] === 'custom'
            || ($standardCartQuantities[$productId] ?? 0) <= (int) $cartItem['product']['stok']
        )
    ) {
        $selectableCartIds[] = $itemId;
    }
}

foreach ($items as &$entry) {
    $entry['checkout_available'] = in_array($entry['id'], $selectableCartIds, true);
}
unset($entry);
$items = array_reverse($items);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../layouts/head-common.php'; ?>
    <title>Keranjang - Griya Sprei</title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/customer/keranjang.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/customer/keranjang.css') ?>">
</head>
<body>
    <?php require __DIR__ . '/../layouts/header.php'; ?>

    <?php if ($cartMessage !== ''): ?>
        <p class="cart-toast cart-toast--<?= $cartMessageType ?>" role="status">
            <?php if ($cartMessageType === 'success'): ?>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10" /></svg>
            <?php else: ?>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v6M12 16.5v.5" /></svg>
            <?php endif; ?>
            <span><?= aman($cartMessage) ?></span>
        </p>
    <?php endif; ?>

    <main class="container">
        <div class="isi">
            <div class="kepala-halaman">
                <div>
                    <h1>Keranjang Saya</h1>
                    <p><?= $totalConfigurations ?> produk di keranjang</p>
                </div>
                <a href="/?page=customer-catalog" class="tombol-garis">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Produk Lain
                </a>
            </div>

            <div class="dua-kolom" data-cart-selectable-ids="<?= aman(json_encode($selectableCartIds)) ?>">
                <section class="daftar-produk" aria-label="Daftar produk keranjang">
                    <div class="kartu pilih-semua">
                        <span id="cartSelectionCount" aria-live="polite">0 produk dipilih</span>
                        <button type="button" class="tombol-garis tombol-kecil" id="cartSelectAll" aria-pressed="false" <?= $selectableCartIds === [] ? 'disabled' : '' ?>>
                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3.5" y="3.5" width="17" height="17" rx="3" />
                                <path d="m8 12 3 3 5-6" />
                            </svg>
                            <span data-select-all-label>Pilih Semua</span>
                        </button>
                    </div>
                    <?php if ($items === []): ?>
                        <div class="kartu kosong">
                            <h2>Keranjang masih kosong.</h2>
                            <p>Pilih produk dari katalog untuk mulai memesan.</p>
                            <a href="/?page=customer-catalog" class="tombol">Lihat Katalog</a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($items as $entry): ?>
                            <?php
                            $item = $entry['data'];
                            $product = $entry['product'];
                            $stock = (int) ($product['stok'] ?? 0);
                            $isPillowBolster = $product
                                && product_is_pillow_bolster_category((string) $product['kategori_produk']);
                            $category = $product
                                ? product_normalize_category((string) $product['kategori_produk'])
                                : '';
                            $coverSizes = $product ? product_standard_cover_sizes($product) : [];
                            $isCustom = !$isPillowBolster && ($item['mode'] ?? '') === 'custom';
                            $otherStandardQuantity = 0;
                            foreach ($cart as $otherId => $otherItem) {
                                if (
                                    $otherId !== $entry['id']
                                    && is_array($otherItem)
                                    && (int) ($otherItem['id_produk'] ?? 0) === (int) ($item['id_produk'] ?? 0)
                                    && ($otherItem['mode'] ?? 'standard') !== 'custom'
                                ) {
                                    $otherStandardQuantity += max(0, (int) ($otherItem['qtySprei'] ?? 0));
                                }
                            }
                            $maxQuantity = $isCustom
                                ? 50
                                : min(50, max(0, $stock - $otherStandardQuantity));
                            $image = trim((string) ($product['gambar_produk'] ?? $item['gambar_produk'] ?? ''));
                            $imageUrl = $image !== '' ? product_image_url($image) : '';
                            $itemLength = (int) ($isPillowBolster
                                ? ($product['panjang_default'] ?? 0)
                                : ($item['panjang'] ?? 0));
                            $itemWidth = (int) ($isPillowBolster
                                ? ($product['lebar_default'] ?? 0)
                                : ($item['lebar'] ?? 0));
                            $itemHeight = $isPillowBolster ? null : ($item['tinggi'] ?? null);
                            $itemBedcoverLength = (int) ($item['bedcover_length'] ?? 0);
                            $itemBedcoverWidth = (int) ($item['bedcover_width'] ?? 0);
                            $selectedVariant = null;
                            if (
                                $product
                                && !$isCustom
                                && in_array($category, ['BED_COVER', 'SPREI_BED_COVER'], true)
                            ) {
                                foreach (product_standard_variant_options(
                                    $product,
                                    $products->getProductVariants((int) $product['id_produk'])
                                ) as $variant) {
                                    if (
                                        (int) $variant['length'] === $itemLength
                                        && (int) $variant['width'] === $itemWidth
                                    ) {
                                        $selectedVariant = $variant;
                                        break;
                                    }
                                }
                            }
                            $displayLength = $itemLength;
                            $displayWidth = $itemWidth;
                            $editLength = $itemLength;
                            $editWidth = $itemWidth;
                            if ($category === 'BED_COVER' && !$isCustom) {
                                if (
                                    $selectedVariant !== null
                                    && !empty($selectedVariant['bedcover_length'])
                                    && !empty($selectedVariant['bedcover_width'])
                                ) {
                                    $displayLength = (int) $selectedVariant['bedcover_length'];
                                    $displayWidth = (int) $selectedVariant['bedcover_width'];
                                    $editLength = $displayLength;
                                    $editWidth = $displayWidth;
                                } else {
                                    $editLength = '';
                                    $editWidth = '';
                                }
                            }
                            $displayBedcoverLength = $isCustom
                                ? $itemBedcoverLength
                                : (int) ($selectedVariant['bedcover_length'] ?? 0);
                            $displayBedcoverWidth = $isCustom
                                ? $itemBedcoverWidth
                                : (int) ($selectedVariant['bedcover_width'] ?? 0);
                            $itemSpreiLength = $isCustom
                                ? $itemLength
                                : (int) ($item['sprei_length'] ?? $selectedVariant['bedcover_length'] ?? 0);
                            $itemSpreiWidth = $isCustom
                                ? $itemWidth
                                : (int) ($item['sprei_width'] ?? $selectedVariant['bedcover_width'] ?? 0);
                            $itemFabric = (string) ($item['jenis_kain'] ?? $product['jenis_kain'] ?? '');
                            $itemFabricLabel = product_fabric_label($itemFabric);
                            $itemPrice = (float) ($item['harga_satuan'] ?? $product['harga_dasar'] ?? 0);
                            $bolehTambahSarung = in_array($category, ['SPREI', 'SPREI_BED_COVER'], true);
                            $itemPillows = $bolehTambahSarung ? (int) ($item['qtyBantal'] ?? 0) : 0;
                            $itemBolsters = $bolehTambahSarung ? (int) ($item['qtyGuling'] ?? 0) : 0;
                            $itemSetCount = min($itemPillows, $itemBolsters);
                            $itemNote = (string) ($item['catatan'] ?? '');
                            $extras = [];
                            if ($itemSetCount > 0) {
                                $extras[] = $itemSetCount . ' set sarung (bantal + guling)';
                            }
                            ?>
                            <article class="kartu produk">
                                <label class="cart-item-select">
                                    <input
                                        type="checkbox"
                                        class="cart-item-checkbox"
                                        value="<?= aman($entry['id']) ?>"
                                        <?= !$entry['checkout_available'] ? 'disabled' : '' ?>
                                    >
                                    <span class="sr-only">Pilih <?= aman($entry['name']) ?> untuk diajukan</span>
                                </label>

                                <?php if ($imageUrl !== ''): ?>
                                    <img class="foto-produk" src="<?= aman($imageUrl) ?>" alt="<?= aman($entry['name']) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="foto-produk foto-placeholder">[Foto produk]</div>
                                <?php endif; ?>

                                <div class="detail">
                                    <h2><?= aman($entry['name']) ?></h2>
                                    <span class="label <?= $isCustom ? 'label-custom' : 'label-standar' ?>">Tipe: <?= $isCustom ? 'Custom' : 'Standar' ?></span>
                                    <p class="cart-fabric">Jenis kain: <strong><?= aman($itemFabricLabel) ?></strong></p>

                                    <div class="aksi-produk">
                                        <?php if ($product && $maxQuantity > 0): ?>
                                            <button type="button" class="tombol-aksi" data-edit-cart-open>
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z" />
                                                </svg>
                                                Ubah
                                            </button>
                                            <dialog class="edit-cart__dialog">
                                                <form action="/?action=customer-cart-update" method="POST" class="edit-cart__form">
                                                    <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="item_id" value="<?= aman($entry['id']) ?>">
                                                    <input type="hidden" name="edit_cart" value="1">
                                                    <input type="hidden" name="mode" value="<?= $isCustom ? 'custom' : 'standard' ?>">
                                                    <input type="hidden" name="qtySprei" value="<?= $entry['quantity'] ?>">
                                                    <header class="edit-cart__header">
                                                        <div>
                                                            <h3>Ubah Spesifikasi Pesanan</h3>
                                                            <p><?= aman($entry['name']) ?></p>
                                                        </div>
                                                        <button type="button" class="edit-cart__close" aria-label="Tutup" data-edit-cart-close>×</button>
                                                    </header>

                                                    <div class="edit-cart__body">
                                                        <fieldset class="edit-cart__section edit-cart__type">
                                                            <legend>Tipe ukuran</legend>
                                                            <div class="edit-cart__segments" aria-label="Tipe ukuran pesanan">
                                                                <button type="button" class="<?= !$isCustom ? 'is-active' : '' ?>" data-edit-mode="standard" aria-pressed="<?= !$isCustom ? 'true' : 'false' ?>">Standar</button>
                                                                <?php if (!$isPillowBolster): ?>
                                                                    <button type="button" class="<?= $isCustom ? 'is-active' : '' ?>" data-edit-mode="custom" aria-pressed="<?= $isCustom ? 'true' : 'false' ?>">Custom</button>
                                                                <?php endif; ?>
                                                            </div>
                                                        </fieldset>

                                                        <fieldset class="edit-cart__section">
                                                            <legend><?= $isPillowBolster ? 'Ukuran produk' : ($category === 'BED_COVER' ? 'Dimensi bedcover' : ($category === 'SPREI_BED_COVER' ? 'Dimensi sprei' : 'Dimensi kasur')) ?></legend>
                                                            <?php if ($coverSizes !== []): ?>
                                                                <?php foreach ($coverSizes as $label => $size): ?>
                                                                    <p><?= aman($label) ?> <strong><?= aman($size) ?></strong></p>
                                                                <?php endforeach; ?>
                                                            <?php else: ?>
                                                            <div class="edit-cart__dimensions">
                                                                <label class="edit-cart__field"><?= $category === 'BED_COVER' ? 'Panjang bedcover' : 'Panjang' ?>
                                                                    <span class="edit-cart__input-wrap"><input type="number" name="panjang" min="1" max="1000" step="1" value="<?= $editLength ?>" data-standard="<?= $editLength ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                </label>
                                                                <label class="edit-cart__field"><?= $category === 'BED_COVER' ? 'Lebar bedcover' : 'Lebar' ?>
                                                                    <span class="edit-cart__input-wrap"><input type="number" name="lebar" min="1" max="1000" step="1" value="<?= $editWidth ?>" data-standard="<?= $editWidth ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                </label>
                                                                <?php if (!$isPillowBolster && $category !== 'BED_COVER'): ?>
                                                                    <label class="edit-cart__field">Tinggi kasur
                                                                        <span class="edit-cart__input-wrap"><input type="number" name="tinggi" min="1" max="1000" step="1" value="<?= aman($itemHeight) ?>" data-standard="<?= aman($product['tinggi_standar']) ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                    </label>
                                                                <?php endif; ?>
                                                                <?php if ($category === 'SPREI_BED_COVER'): ?>
                                                                    <label class="edit-cart__field">Panjang bedcover
                                                                        <span class="edit-cart__input-wrap"><input type="number" name="bedcover_length" min="1" max="1000" step="1" value="<?= $itemBedcoverLength > 0 ? $itemBedcoverLength : '' ?>" data-standard="" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                    </label>
                                                                    <label class="edit-cart__field">Lebar bedcover
                                                                        <span class="edit-cart__input-wrap"><input type="number" name="bedcover_width" min="1" max="1000" step="1" value="<?= $itemBedcoverWidth > 0 ? $itemBedcoverWidth : '' ?>" data-standard="" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                    </label>
                                                                <?php endif; ?>
                                                            </div>
                                                            <?php endif; ?>
                                                            <p class="edit-cart__hint" data-edit-dimension-hint>Dimensi standar produk. Ukuran standar tidak dapat diubah.</p>
                                                        </fieldset>

                                                        <?php if ($bolehTambahSarung): ?>
                                                            <fieldset class="edit-cart__section">
                                                                <legend>Tambahkan set sarung bantal &amp; guling</legend>
                                                                <div class="edit-cart__extras">
                                                                <label class="edit-cart__extra">
                                                                    <span>Jumlah set tambahan</span>
                                                                    <span class="edit-cart__stepper">
                                                                        <button type="button" aria-label="Kurangi set tambahan" data-quantity-step="-1">−</button>
                                                                        <input type="number" name="qtySet" min="0" max="20" value="<?= $itemSetCount ?>" required>
                                                                        <button type="button" aria-label="Tambah set tambahan" data-quantity-step="1">+</button>
                                                                    </span>
                                                                </label>
                                                                </div>
                                                            </fieldset>
                                                        <?php endif; ?>

                                                        <label class="edit-cart__field edit-cart__note">Catatan jahitan khusus workshop
                                                            <textarea name="catatan" maxlength="1000" rows="3"><?= aman($itemNote) ?></textarea>
                                                        </label>
                                                    </div>

                                                    <footer class="edit-cart__actions">
                                                        <button type="button" class="edit-cart__cancel" data-edit-cart-close>Batal</button>
                                                        <button type="submit" class="tombol">✓ &nbsp; Simpan Spesifikasi</button>
                                                    </footer>
                                                </form>
                                            </dialog>
                                        <?php endif; ?>
                                        <button type="button" class="tombol-aksi tombol-aksi--hapus" aria-haspopup="dialog" data-remove-cart-item="<?= aman($entry['id']) ?>" data-product-name="<?= aman($entry['name']) ?>">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
                                            </svg>
                                            Hapus
                                        </button>
                                    </div>

                                    <dl class="spesifikasi">
                                        <?php if ($coverSizes !== []): ?>
                                            <?php foreach ($coverSizes as $label => $size): ?>
                                                <div><dt><?= aman($label) ?></dt><dd><strong><?= aman($size) ?></strong></dd></div>
                                            <?php endforeach; ?>
                                        <?php elseif ($category === 'BED_COVER'): ?>
                                            <?php if (!$isCustom): ?>
                                                <div>
                                                    <dt>Ukuran kasur (L × P)</dt>
                                                    <dd><strong><?= aman(formatUkuran($itemLength)) ?> × <?= aman(formatUkuran($itemWidth)) ?> cm</strong></dd>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <dt>Ukuran bedcover (P × L)</dt>
                                                <dd><strong><?= !$isCustom && ($selectedVariant === null || empty($selectedVariant['bedcover_length']) || empty($selectedVariant['bedcover_width'])) ? 'Dikonfirmasi Admin' : aman(formatUkuran($displayLength)) . ' × ' . aman(formatUkuran($displayWidth)) . ' cm' ?></strong></dd>
                                            </div>
                                        <?php elseif ($category === 'SPREI_BED_COVER'): ?>
                                            <?php if (!$isCustom): ?>
                                                <div>
                                                    <dt>Ukuran kasur</dt>
                                                    <dd><strong><?= aman(formatUkuran($itemLength)) ?> × <?= aman(formatUkuran($itemWidth)) ?> cm</strong></dd>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <dt>Ukuran Sprei (P × L<?= $isCustom ? ' × T' : '' ?>)</dt>
                                                <dd><strong><?= $isCustom
                                                    ? aman(formatUkuran($itemLength)) . ' × ' . aman(formatUkuran($itemWidth)) . ' × ' . aman(formatUkuran($itemHeight)) . ' cm'
                                                    : ($itemSpreiLength > 0 && $itemSpreiWidth > 0
                                                        ? aman(formatUkuran($itemSpreiLength)) . ' × ' . aman(formatUkuran($itemSpreiWidth)) . ' cm'
                                                        : 'Dikonfirmasi Admin') ?></strong></dd>
                                            </div>
                                        <?php else: ?>
                                            <div><dt><?= $category === 'SPREI_BED_COVER' ? 'Ukuran sprei (P × L × T)' : 'Ukuran (P × L' . ($isPillowBolster ? ')' : ' × T)') ?></dt><dd><strong><?= aman(formatUkuran($itemLength)) ?> × <?= aman(formatUkuran($itemWidth)) ?><?= $isPillowBolster ? '' : ' × ' . aman(formatUkuran($itemHeight)) ?> cm</strong></dd></div>
                                        <?php endif; ?>
                                        <?php if ($category === 'SPREI_BED_COVER'): ?>
                                            <div>
                                                <dt>Isi paket</dt>
                                                <dd><strong>1 Sprei, 1 Bedcover, 2 set sarung bantal &amp; guling</strong></dd>
                                            </div>
                                            <div>
                                                <dt>Ukuran<?= $isCustom ? ' custom' : '' ?> bedcover</dt>
                                                <dd><strong><?= $displayBedcoverLength > 0 && $displayBedcoverWidth > 0 ? $displayBedcoverLength . ' × ' . $displayBedcoverWidth . ' cm' : 'Dikonfirmasi Admin' ?></strong></dd>
                                            </div>
                                        <?php endif; ?>
                                        <div><dt>Harga satuan</dt><dd><strong><?= $isCustom ? ($category === 'BED_COVER' ? 'Ditentukan Admin' : 'Dikonfirmasi Admin') : 'Rp ' . number_format($itemPrice, 0, ',', '.') ?></strong></dd></div>
                                        <div><dt>Tambahan</dt><dd><strong><?= aman($extras === [] ? 'Tanpa tambahan' : implode(' + ', $extras)) ?></strong></dd></div>
                                        <div class="penuh"><dt>Catatan</dt><dd><?= aman(trim($itemNote) ?: 'Tidak ada catatan') ?></dd></div>
                                    </dl>

                                    <div class="bawah">
                                        <?php if ($product && $maxQuantity > 0): ?>
                                            <div class="jumlah">
                                                <span>Jumlah</span>
                                                <form action="/?action=customer-cart-update" method="POST" class="qty-stepper">
                                                    <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="item_id" value="<?= aman($entry['id']) ?>">
                                                    <button type="submit" name="qtySprei" value="<?= max(1, min($entry['quantity'] - 1, $maxQuantity)) ?>" aria-label="Kurangi jumlah" <?= $entry['quantity'] <= 1 ? 'disabled' : '' ?>>−</button>
                                                    <output aria-label="Jumlah pesanan"><?= $entry['quantity'] ?></output>
                                                    <button type="submit" name="qtySprei" value="<?= $entry['quantity'] + 1 ?>" aria-label="Tambah jumlah" <?= $entry['quantity'] >= $maxQuantity ? 'disabled' : '' ?>>+</button>
                                                </form>
                                            </div>
                                            <small class="catatan-harga"><?= $category === 'SPREI_BED_COVER' && $itemSetCount > 0 && (float) ($product['tambahan_set_sarung_harga'] ?? 0) <= 0
                                                ? 'Harga set tambahan belum tersedia; tagihan final dikonfirmasi Admin.'
                                                : 'Estimasi harga; tagihan final dikonfirmasi Admin.' ?></small>
                                        <?php else: ?>
                                            <span class="cart-error">Item tidak tersedia; hapus dari keranjang untuk melanjutkan.</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>

                    <?php endif; ?>
                </section>

                <aside class="kartu ringkasan">
                    <h2>Ringkasan keranjang</h2>
                    <div class="kotak-abu">
                        <div class="baris"><span>Produk dipilih</span><b><span id="summarySelectedCount">0</span> item</b></div>
                        <div class="baris"><span>Total tagihan</span><b>Menunggu pengecekan admin</b></div>
                        <small>Anda belum perlu membayar sekarang.</small>
                    </div>

                    <h3>Apa yang terjadi setelah ini?</h3>
                    <ol class="langkah">
                        <li>Anda mengajukan pesanan</li>
                        <li>Admin memeriksa spesifikasi (status: Menunggu Verifikasi)</li>
                        <li>Total tagihan muncul di halaman <a href="/?page=customer-orders">Pesanan Saya</a></li>
                    </ol>

                    <form id="checkoutSelectionForm" action="/?action=customer-checkout-start" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                        <div id="selectedCartItems"></div>
                        <button type="submit" class="checkout-button" id="checkoutSelectedButton" disabled>
                            Checkout (<span id="checkoutSelectedCount">0</span> produk) <span aria-hidden="true">→</span>
                        </button>
                    </form>
                    <p class="catatan-pilihan">Pilihan produk tersimpan saat Anda berpindah halaman.</p>
                </aside>
            </div>
        </div>
    </main>

    <dialog id="removeCartDialog" class="edit-cart__dialog remove-cart-dialog" role="alertdialog" aria-labelledby="removeCartTitle" aria-describedby="removeCartDescription">
        <form action="/?action=customer-cart-remove" method="POST">
            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="item_id" id="removeCartItem">
            <h2 id="removeCartTitle">Hapus produk dari keranjang?</h2>
            <p id="removeCartDescription"><strong id="removeCartName"></strong> akan dihapus dari keranjang.</p>
            <div class="remove-cart-dialog__actions">
                <button type="button" class="tombol-aksi" id="cancelRemoveCart" autofocus>Batal</button>
                <button type="submit" class="tombol-aksi remove-cart-dialog__confirm">Hapus Produk</button>
            </div>
        </form>
    </dialog>

    <?php require __DIR__ . '/../layouts/footer.php'; ?>
    <script src="/assets/js/customer/keranjang.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/customer/keranjang.js') ?>"></script>
</body>
</html>
