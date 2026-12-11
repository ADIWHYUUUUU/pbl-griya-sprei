<?php
require_once __DIR__ . '/../../controllers/ProductController.php';
require_once __DIR__ . '/../../helpers/product_pricing.php';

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
$cartProductsByItem = [];

foreach ($cart as $itemId => $item) {
    if (!is_string($itemId) || !preg_match('/^[a-f0-9]{32}$/D', $itemId) || !is_array($item)) {
        continue;
    }

    $productId = filter_var($item['id_produk'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $totalConfigurations++;
    $product = $productId === false ? false : $products->getProductById($productId, $item['kategori_produk'] ?? null);
    $name = (string) ($product['nama_produk'] ?? $item['nama_produk'] ?? 'Produk tidak tersedia');
    $quantity = max(0, (int) ($item['qtySprei'] ?? 0));
    if ($product && $quantity > 0 && $productId !== false) {
        $cartQuantities[$productId] = ($cartQuantities[$productId] ?? 0) + $quantity;
    }
    $cartProductsByItem[$itemId] = [
        'product' => $product,
        'product_id' => $productId,
        'quantity' => $quantity,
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
                            $isPillowBolster = $product
                                && product_is_pillow_bolster_category((string) $product['kategori_produk']);
                            $category = $product
                                ? product_normalize_category((string) $product['kategori_produk'])
                                : '';
                            $coverSizes = $product ? product_standard_cover_sizes($product) : [];
                            $isCustom = !$isPillowBolster && ($item['mode'] ?? '') === 'custom';
                            $maxQuantity = 50;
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
                            $itemStoredSpreiLength = (int) ($item['sprei_length'] ?? 0);
                            $itemStoredSpreiWidth = (int) ($item['sprei_width'] ?? 0);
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
                            $itemSpreiLength = $itemLength;
                            $itemSpreiWidth = $itemWidth;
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
                            $categoryLabel = $category !== '' ? product_category_label($category) : '';
                            $displayName = $categoryLabel !== '' ? $categoryLabel . ' – ' . $entry['name'] : $entry['name'];
                            $extraSetPrice = is_numeric($product['tambahan_set_sarung_harga'] ?? null)
                                ? max(0, (float) $product['tambahan_set_sarung_harga'])
                                : 0.0;
                            $standardHeight = (int) ($product['tinggi_standar'] ?? product_default_height_for_fabric($itemFabric));
                            $variantOptions = $product && !$isPillowBolster
                                ? product_standard_variant_options(
                                    $product,
                                    $products->getProductVariants((int) $product['id_produk'])
                                )
                                : [];
                            $selectedKey = !$isCustom ? $itemLength . 'x' . $itemWidth : '';
                            $selectedKeyExists = false;
                            foreach ($variantOptions as $option) {
                                if ($option['key'] === $selectedKey) {
                                    $selectedKeyExists = true;
                                    break;
                                }
                            }
                            if (!$selectedKeyExists) {
                                $selectedKey = $variantOptions[0]['key'] ?? '';
                            }
                            // Nilai awal form custom: pakai ukuran item sekarang supaya customer tinggal menyesuaikan.
                            if ($category === 'BED_COVER') {
                                $customLength = $isCustom ? $itemLength : ($displayBedcoverLength ?: 240);
                                $customWidth = $isCustom ? $itemWidth : ($displayBedcoverWidth ?: 210);
                            } elseif ($category === 'SPREI_BED_COVER') {
                                $customLength = $isCustom ? $itemLength : ($itemLength ?: '');
                                $customWidth = $isCustom ? $itemWidth : ($itemWidth ?: '');
                            } else {
                                $customLength = $itemLength ?: '';
                                $customWidth = $itemWidth ?: '';
                            }
                            $customHeight = (int) ($itemHeight ?? 0) > 0 ? (int) $itemHeight : $standardHeight;
                            $customBedcoverLength = $displayBedcoverLength > 0 ? $displayBedcoverLength : '';
                            $customBedcoverWidth = $displayBedcoverWidth > 0 ? $displayBedcoverWidth : '';
                            ?>
                            <article class="kartu produk">
                                <label class="cart-item-select">
                                    <input
                                        type="checkbox"
                                        class="cart-item-checkbox"
                                        value="<?= aman($entry['id']) ?>"
                                        <?= !$entry['checkout_available'] ? 'disabled' : '' ?>
                                    >
                                    <span class="sr-only">Pilih <?= aman($displayName) ?> untuk diajukan</span>
                                </label>

                                <?php if ($imageUrl !== ''): ?>
                                    <img class="foto-produk" src="<?= aman($imageUrl) ?>" alt="<?= aman($displayName) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="foto-produk foto-placeholder">[Foto produk]</div>
                                <?php endif; ?>

                                <div class="detail">
                                    <h2><?= aman($displayName) ?></h2>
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
                                            <dialog class="edit-cart__dialog" aria-labelledby="editCartTitle-<?= aman($entry['id']) ?>">
                                                <form
                                                    action="/?action=customer-cart-update"
                                                    method="POST"
                                                    class="edit-cart__form"
                                                    data-category="<?= aman($category) ?>"
                                                    data-standard-only="<?= $isPillowBolster ? 'true' : 'false' ?>"
                                                    data-base-price="<?= $isPillowBolster && (float) ($product['harga_dasar'] ?? 0) > 0 ? aman(number_format((float) $product['harga_dasar'], 2, '.', '')) : '' ?>"
                                                    data-extra-set-price="<?= aman(number_format($extraSetPrice, 2, '.', '')) ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="item_id" value="<?= aman($entry['id']) ?>">
                                                    <input type="hidden" name="edit_cart" value="1">
                                                    <input type="hidden" name="mode" value="<?= $isCustom ? 'custom' : 'standard' ?>">
                                                    <input type="hidden" name="qtySprei" value="<?= $entry['quantity'] ?>">
                                                    <header class="edit-cart__header">
                                                        <div>
                                                            <h3 id="editCartTitle-<?= aman($entry['id']) ?>">Ubah Pesanan</h3>
                                                            <p><?= aman($displayName) ?></p>
                                                        </div>
                                                        <button type="button" class="edit-cart__close" aria-label="Tutup" data-edit-cart-close>×</button>
                                                    </header>

                                                    <div class="edit-cart__body">
                                                        <dl class="edit-cart__info">
                                                            <div><dt>Kategori</dt><dd><?= aman($categoryLabel !== '' ? $categoryLabel : '-') ?></dd></div>
                                                            <div><dt>Jenis kain</dt><dd><?= aman($itemFabricLabel) ?></dd></div>
                                                        </dl>

                                                        <?php if (!$isPillowBolster): ?>
                                                            <fieldset class="edit-cart__section edit-cart__type">
                                                                <legend>Tipe ukuran</legend>
                                                                <div class="edit-cart__segments" aria-label="Tipe ukuran pesanan">
                                                                    <button type="button" class="<?= !$isCustom ? 'is-active' : '' ?>" data-edit-mode="standard" aria-pressed="<?= !$isCustom ? 'true' : 'false' ?>" <?= $variantOptions === [] ? 'disabled' : '' ?>>Standar</button>
                                                                    <button type="button" class="<?= $isCustom ? 'is-active' : '' ?>" data-edit-mode="custom" aria-pressed="<?= $isCustom ? 'true' : 'false' ?>">Custom</button>
                                                                </div>
                                                            </fieldset>

                                                            <fieldset class="edit-cart__section" data-edit-standard <?= $isCustom ? 'hidden' : '' ?>>
                                                                <legend><?= $category === 'SPREI' ? 'Ukuran sprei (L × P × T)' : 'Ukuran kasur (L × P)' ?></legend>
                                                                <?php if ($variantOptions !== []): ?>
                                                                    <div class="edit-cart__sizes">
                                                                        <?php foreach ($variantOptions as $option): ?>
                                                                            <label class="edit-cart__size">
                                                                                <input
                                                                                    type="radio"
                                                                                    name="standard_size"
                                                                                    value="<?= aman($option['key']) ?>"
                                                                                    data-price="<?= aman(number_format((float) $option['price'], 2, '.', '')) ?>"
                                                                                    <?= $option['key'] === $selectedKey ? 'checked' : '' ?>
                                                                                    <?= $isCustom ? 'disabled' : '' ?>
                                                                                    required>
                                                                                <span>
                                                                                    <strong><?= (int) $option['length'] ?> × <?= (int) $option['width'] ?><?= $category === 'SPREI' ? ' × ' . $standardHeight : '' ?></strong>
                                                                                    <?php if ($category !== 'SPREI'): ?>
                                                                                        <small><?= !empty($option['bedcover_length']) && !empty($option['bedcover_width'])
                                                                                            ? 'Bedcover ' . (int) $option['bedcover_length'] . ' × ' . (int) $option['bedcover_width']
                                                                                            : 'Bedcover dikonfirmasi Admin' ?></small>
                                                                                    <?php endif; ?>
                                                                                    <b>Rp <?= number_format((float) $option['price'], 0, ',', '.') ?></b>
                                                                                </span>
                                                                            </label>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                    <p class="edit-cart__hint">Ukuran <?= $category === 'SPREI' ? 'sprei' : 'bedcover' ?> mengikuti ukuran kasur yang dipilih.</p>
                                                                <?php else: ?>
                                                                    <p class="edit-cart__hint">Harga ukuran standar belum tersedia. Gunakan ukuran custom untuk konfirmasi Admin.</p>
                                                                <?php endif; ?>
                                                            </fieldset>

                                                            <fieldset class="edit-cart__section" data-edit-custom <?= !$isCustom ? 'hidden' : '' ?>>
                                                                <legend><?= $category === 'BED_COVER' ? 'Ukuran bedcover (cm)' : 'Ukuran sprei (cm)' ?></legend>
                                                                <div class="edit-cart__dimensions">
                                                                    <label class="edit-cart__field">Panjang
                                                                        <span class="edit-cart__input-wrap"><input type="number" name="panjang" min="1" max="1000" step="1" value="<?= aman($customLength) ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                    </label>
                                                                    <label class="edit-cart__field">Lebar
                                                                        <span class="edit-cart__input-wrap"><input type="number" name="lebar" min="1" max="1000" step="1" value="<?= aman($customWidth) ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                    </label>
                                                                    <?php if ($category !== 'BED_COVER'): ?>
                                                                        <label class="edit-cart__field">Tinggi kasur
                                                                            <span class="edit-cart__input-wrap"><input type="number" name="tinggi" min="1" max="1000" step="1" value="<?= aman($customHeight) ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                        </label>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <?php if ($category === 'SPREI_BED_COVER'): ?>
                                                                    <p class="edit-cart__sublegend">Ukuran bedcover (cm)</p>
                                                                    <div class="edit-cart__dimensions edit-cart__dimensions--two">
                                                                        <label class="edit-cart__field">Panjang
                                                                            <span class="edit-cart__input-wrap"><input type="number" name="bedcover_length" min="1" max="1000" step="1" value="<?= aman($customBedcoverLength) ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                        </label>
                                                                        <label class="edit-cart__field">Lebar
                                                                            <span class="edit-cart__input-wrap"><input type="number" name="bedcover_width" min="1" max="1000" step="1" value="<?= aman($customBedcoverWidth) ?>" <?= !$isCustom ? 'disabled' : '' ?> required><span>cm</span></span>
                                                                        </label>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <p class="edit-cart__hint">Harga ukuran custom ditentukan Admin setelah ukuran diverifikasi.</p>
                                                            </fieldset>
                                                        <?php else: ?>
                                                            <fieldset class="edit-cart__section">
                                                                <legend>Ukuran standar</legend>
                                                                <?php if ($coverSizes !== []): ?>
                                                                    <dl class="edit-cart__info">
                                                                        <?php foreach ($coverSizes as $label => $size): ?>
                                                                            <div><dt><?= aman($label) ?></dt><dd><?= aman($size) ?></dd></div>
                                                                        <?php endforeach; ?>
                                                                    </dl>
                                                                <?php endif; ?>
                                                                <p class="edit-cart__hint">Produk ini hanya tersedia dalam ukuran standar.</p>
                                                            </fieldset>
                                                        <?php endif; ?>

                                                        <?php if ($bolehTambahSarung): ?>
                                                            <fieldset class="edit-cart__section">
                                                                <legend>Tambahan set sarung bantal &amp; guling</legend>
                                                                <div class="edit-cart__extras">
                                                                <label class="edit-cart__extra">
                                                                    <span>Jumlah set tambahan<?= $extraSetPrice > 0 ? '<small>Rp ' . number_format($extraSetPrice, 0, ',', '.') . ' / set</small>' : '' ?></span>
                                                                    <span class="edit-cart__stepper">
                                                                        <button type="button" aria-label="Kurangi set tambahan" data-quantity-step="-1">−</button>
                                                                        <input type="number" name="qtySet" min="0" max="20" value="<?= $itemSetCount ?>" required>
                                                                        <button type="button" aria-label="Tambah set tambahan" data-quantity-step="1">+</button>
                                                                    </span>
                                                                </label>
                                                                </div>
                                                            </fieldset>
                                                        <?php endif; ?>

                                                        <label class="edit-cart__field edit-cart__note">Catatan
                                                            <textarea name="catatan" maxlength="1000" rows="3" placeholder="<?= $category === 'BED_COVER' ? 'Contoh: instruksi khusus untuk penjahit' : 'Contoh: karet keliling penuh, resleting bawah, atau instruksi khusus penjahit' ?>"><?= aman($itemNote) ?></textarea>
                                                        </label>

                                                        <div class="edit-cart__price" aria-live="polite">
                                                            <div>
                                                                <span>Estimasi harga satuan</span>
                                                                <small>Belum termasuk ongkir. Tagihan final dikonfirmasi Admin.</small>
                                                            </div>
                                                            <strong data-edit-price>-</strong>
                                                        </div>
                                                    </div>

                                                    <footer class="edit-cart__actions">
                                                        <button type="button" class="edit-cart__cancel" data-edit-cart-close>Batal</button>
                                                        <button type="submit" class="tombol">Simpan Perubahan</button>
                                                    </footer>
                                                </form>
                                            </dialog>
                                        <?php endif; ?>
                                        <form action="/?action=customer-cart-remove" method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="item_id" value="<?= aman($entry['id']) ?>">
                                            <button type="submit" class="tombol-aksi tombol-aksi--hapus">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
                                                </svg>
                                                Hapus
                                            </button>
                                        </form>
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
                                                <dt>Ukuran Kasur (L × P)</dt>
                                                <dd><strong><?= $itemSpreiLength > 0 && $itemSpreiWidth > 0
                                                    ? aman(formatUkuran($itemSpreiLength)) . ' × ' . aman(formatUkuran($itemSpreiWidth)) . ' cm'
                                                    : 'Dikonfirmasi Admin' ?></strong></dd>
                                            </div>
                                            <?php endif; ?>
                                            <div>
                                                <dt>Ukuran Sprei<?= $isCustom ? ' (P × L × T)' : '' ?></dt>
                                                <dd><strong><?php
                                                    if ($isCustom) {
                                                        echo $itemStoredSpreiLength > 0 && $itemStoredSpreiWidth > 0
                                                            ? aman(formatUkuran($itemStoredSpreiLength)) . ' × ' . aman(formatUkuran($itemStoredSpreiWidth)) . ($itemHeight ? ' × ' . aman(formatUkuran($itemHeight)) : '') . ' cm'
                                                            : 'Dikonfirmasi Admin';
                                                    } else {
                                                        echo $itemSpreiLength > 0 && $itemSpreiWidth > 0
                                                            ? aman(formatUkuran($itemSpreiLength)) . ' × ' . aman(formatUkuran($itemSpreiWidth)) . ' cm'
                                                            : 'Dikonfirmasi Admin';
                                                    }
                                                ?></strong></dd>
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
                                                ? 'Harga set tambahan belum tersedia, tagihan final dikonfirmasi Admin.'
                                                : 'Estimasi harga, tagihan final dikonfirmasi Admin.' ?></small>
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

    <?php require __DIR__ . '/../layouts/footer.php'; ?>
    <script src="/assets/js/customer/keranjang.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/customer/keranjang.js') ?>"></script>
</body>
</html>
