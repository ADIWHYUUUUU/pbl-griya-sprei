<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../controllers/ProductController.php';
require_once __DIR__ . '/../../helpers/product_pricing.php';

$rawId = $_GET['id'] ?? null;
$id = is_string($rawId) || is_int($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($id === false || $id === null) {
    http_response_code(400);
    exit('ID produk tidak valid.');
}

$productController = new ProductController();
$dataProduk = $productController->getProductById($id);
if (!$dataProduk) {
    http_response_code(404);
    exit('Produk tidak ditemukan.');
}

$category = product_normalize_category((string) $dataProduk['kategori_produk']);
$productVariants = $productController->getProductVariants($id);
$sizeOptions = product_standard_variant_options($dataProduk, $productVariants);
$displaySizeOptions = $sizeOptions;
if ($category === 'BED_COVER') {
    $availableOptions = [];
    foreach ($sizeOptions as $option) {
        $availableOptions[$option['key']] = $option;
    }

    $displaySizeOptions = [];
    foreach (product_variant_catalog()['BED_COVER'] as $variant) {
        $key = $variant['length'] . 'x' . $variant['width'];
        $displaySizeOptions[] = $availableOptions[$key] ?? array_merge($variant, [
            'key' => $key,
            'price' => null,
        ]);
    }
}
$isPillowBolster = product_is_pillow_bolster_category($category);
$coverSizes = product_standard_cover_sizes($dataProduk);
if ($isPillowBolster && $coverSizes === []) {
    $coverLength = (int) ($dataProduk['panjang_standar'] ?? 0);
    $coverWidth = (int) ($dataProduk['lebar_standar'] ?? 0);
    if ($coverLength > 0 && $coverWidth > 0) {
        $coverSizes['Ukuran produk'] = "{$coverLength} × {$coverWidth} cm";
    }
}
$allowsExtras = in_array($category, ['SPREI', 'SPREI_BED_COVER'], true);
$fabric = (string) ($dataProduk['jenis_kain'] ?? '');
$fabricLabel = product_fabric_label($fabric);
$stock = (int) $dataProduk['stok'];
$productImage = !empty($dataProduk['gambar_produk'])
    ? product_image_url($dataProduk['gambar_produk'])
    : '';
$height = (int) ($dataProduk['tinggi_standar'] ?? product_default_height_for_fabric($fabric));
$selectedVariant = null;

foreach ($sizeOptions as $option) {
    if (
        (int) $option['length'] === (int) ($dataProduk['panjang_standar'] ?? 0)
        && (int) $option['width'] === (int) ($dataProduk['lebar_standar'] ?? 0)
    ) {
        $selectedVariant = $option;
        break;
    }
}
if ($selectedVariant === null && $sizeOptions !== []) {
    $selectedVariant = $sizeOptions[0];
}

$standardPrice = $isPillowBolster
    ? (is_numeric($dataProduk['harga_dasar'] ?? null) ? (float) $dataProduk['harga_dasar'] : null)
    : ($selectedVariant['price'] ?? null);
$hasStandardPrice = $standardPrice !== null && is_finite($standardPrice) && $standardPrice > 0;
$selectedLength = (int) ($selectedVariant['length'] ?? $dataProduk['panjang_standar'] ?? 0);
$selectedWidth = (int) ($selectedVariant['width'] ?? $dataProduk['lebar_standar'] ?? 0);
$customLength = $category === 'BED_COVER'
    ? 240
    : $selectedLength;
$customWidth = $category === 'BED_COVER'
    ? 210
    : $selectedWidth;
$extraSetPrice = is_numeric($dataProduk['tambahan_set_sarung_harga'] ?? null)
    ? max(0, (float) $dataProduk['tambahan_set_sarung_harga'])
    : 0.0;

$categories = [
    'SPREI' => ['Sprei', 'Sudah termasuk sarung bantal & guling.'],
    'BED_COVER' => ['Bedcover', 'Bedcover saja.'],
    'SPREI_BED_COVER' => ['Sprei + Bedcover', 'Satu paket sprei dan bedcover.'],
    'SARUNG_BANTAL_GULING' => ['Sarung Bantal & Guling', 'Dihitung per set, ukuran standar.'],
];

$cartMessage = (string) ($_SESSION['cart_message'] ?? '');
$cartMessageType = ($_SESSION['cart_message_type'] ?? '') === 'success' ? 'success' : 'error';
unset($_SESSION['cart_message'], $_SESSION['cart_message_type']);

function aman($teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../layouts/head-common.php'; ?>
    <title><?= aman($dataProduk['nama_produk']) ?> - Griya Sprei</title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/customer/detail.css?v=<?= (int) filemtime(__DIR__ . '/../../../public/assets/css/customer/detail.css') ?>">
</head>
<body>
    <?php require __DIR__ . '/../layouts/header.php'; ?>

    <main class="container product-detail-page">
        <nav class="detail-breadcrumb" aria-label="Breadcrumb">
            <a href="/?page=customer-home">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="/?page=customer-catalog">Katalog</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page"><?= aman($dataProduk['nama_produk']) ?></span>
        </nav>

        <?php if ($cartMessage !== ''): ?>
            <p class="detail-message detail-message--<?= $cartMessageType ?>" role="alert">
                <?= aman($cartMessage) ?>
            </p>
        <?php endif; ?>

        <div class="detail-layout">
            <section class="detail-information" aria-label="Informasi produk">
                <div class="detail-card detail-photo-card">
                    <span class="detail-photo-label">Foto utama</span>
                    <div class="detail-photo">
                        <?php if ($productImage !== ''): ?>
                            <img src="<?= aman($productImage) ?>" alt="<?= aman($dataProduk['nama_produk']) ?>">
                        <?php else: ?>
                            <p>Gambar produk belum tersedia.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <section class="detail-card detail-product-card" aria-labelledby="productName">
                    <p class="detail-product-category"><?= aman(product_category_label($category)) ?></p>
                    <h1 id="productName"><?= aman($dataProduk['nama_produk']) ?></h1>
                    <p class="detail-fabric">Jenis kain <strong><?= aman($fabricLabel) ?></strong></p>
                    <?php if (trim((string) ($dataProduk['deskripsi'] ?? '')) !== ''): ?>
                        <p class="detail-description"><?= aman($dataProduk['deskripsi']) ?></p>
                    <?php else: ?>
                        <p class="detail-description">Informasi produk akan dikonfirmasi oleh Admin.</p>
                    <?php endif; ?>

                    <aside class="detail-notice">
                        <span class="detail-notice-icon" aria-hidden="true">i</span>
                        <div>
                            <h2>Pemberitahuan Tagihan &amp; Verifikasi</h2>
                            <p>Harga dan tagihan final akan dikonfirmasi Admin setelah spesifikasi pesanan Anda diverifikasi.</p>
                        </div>
                    </aside>
                </section>
            </section>

            <form
                class="detail-card detail-order-form is-standard"
                id="orderForm"
                action="/?action=customer-cart-add"
                method="POST"
                data-stock="<?= $stock ?>"
                data-standard-only="<?= $isPillowBolster ? 'true' : 'false' ?>"
                data-category="<?= aman($category) ?>"
                data-standard-price="<?= $hasStandardPrice ? aman(number_format($standardPrice, 2, '.', '')) : '' ?>"
                data-extra-set-price="<?= aman(number_format($extraSetPrice, 2, '.', '')) ?>"
                novalidate>
                <input type="hidden" name="id_produk" value="<?= (int) $dataProduk['id_produk'] ?>">
                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="jenis_kain" value="<?= aman($fabric) ?>">
                <input type="hidden" name="mode" id="modeInput" value="standard">
                <input type="hidden" name="qtySprei" id="qtySpreiInput" value="1">
                <input type="hidden" name="qtyBantal" id="qtyBantalInput" value="0">
                <input type="hidden" name="qtyGuling" id="qtyGulingInput" value="0">

                <header class="detail-form-heading">
                    <h2>Konfigurasi Ukuran &amp; Spesifikasi</h2>
                    <p>Pilih spesifikasi pesanan sebelum menambahkan produk ke keranjang.</p>
                </header>

                <fieldset class="detail-section detail-category-section">
                    <legend>Pilih Kategori</legend>
                    <div class="detail-category-grid">
                        <?php foreach ($categories as $categoryCode => [$categoryName, $categoryDescription]): ?>
                            <?php $isActiveCategory = $categoryCode === $category; ?>
                            <button
                                type="button"
                                class="detail-category-card<?= $isActiveCategory ? ' is-selected' : '' ?>"
                                aria-pressed="<?= $isActiveCategory ? 'true' : 'false' ?>"
                                disabled>
                                <strong><?= aman($categoryName) ?></strong>
                                <span><?= aman($categoryDescription) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="detail-category-hint">Kategori mengikuti produk yang dipilih dari katalog. Untuk kategori lain, pilih produk yang sesuai.</p>
                </fieldset>

                <?php if (!$isPillowBolster): ?>
                    <fieldset class="detail-section detail-size-type">
                        <legend>Pilih Tipe Ukuran</legend>
                        <div class="detail-segmented" role="tablist" aria-label="Tipe ukuran">
                            <button type="button" class="is-active" data-mode="standard" role="tab" aria-selected="true">Standar</button>
                            <button type="button" data-mode="custom" role="tab" aria-selected="false">Custom Ukuran</button>
                        </div>
                    </fieldset>

                    <section class="detail-section detail-standard-section" aria-labelledby="standardSizesTitle">
                        <h3 id="standardSizesTitle" class="detail-section-title">
                            <?= $category === 'BED_COVER' ? 'Pilih Varian Ukuran Kasur (Lebar × Panjang, cm)' : 'Pilih Varian Ukuran Kasur (Lebar × Panjang × Tinggi, cm)' ?>
                        </h3>
                        <?php if ($displaySizeOptions !== []): ?>
                            <div class="detail-size-grid">
                                <?php foreach ($displaySizeOptions as $option): ?>
                                    <?php
                                    $key = (string) $option['key'];
                                    $isSelected = $selectedVariant !== null && $key === $selectedVariant['key'];
                                    $hasOptionPrice = is_numeric($option['price'] ?? null)
                                        && (float) $option['price'] > 0;
                                    ?>
                                    <label class="detail-size-option<?= !$hasOptionPrice ? ' is-unavailable' : '' ?>">
                                        <input
                                            type="radio"
                                            name="standard_size"
                                            value="<?= aman($key) ?>"
                                            data-length="<?= (int) $option['length'] ?>"
                                            data-width="<?= (int) $option['width'] ?>"
                                            data-price="<?= $hasOptionPrice ? aman(number_format((float) $option['price'], 2, '.', '')) : '' ?>"
                                            data-bedcover-length="<?= (int) ($option['bedcover_length'] ?? 0) ?>"
                                            data-bedcover-width="<?= (int) ($option['bedcover_width'] ?? 0) ?>"
                                            data-included-sets="<?= (int) ($option['included_sets'] ?? 0) ?>"
                                            <?= !$hasOptionPrice ? 'disabled' : '' ?>
                                            <?= $isSelected ? 'checked' : '' ?>>
                                        <span class="detail-size-option-content">
                                            <?php if ($category === 'BED_COVER'): ?>
                                                <strong>Kasur <?= (int) $option['length'] ?> × <?= (int) $option['width'] ?> cm</strong>
                                                <?php if (!empty($option['bedcover_length']) && !empty($option['bedcover_width'])): ?>
                                                    <small>Bedcover <?= (int) $option['bedcover_length'] ?> × <?= (int) $option['bedcover_width'] ?> cm</small>
                                                <?php else: ?>
                                                    <small>Bedcover <?= (int) $option['bedcover_length'] ?> × <?= (int) $option['bedcover_width'] ?> cm</small>
                                                <?php endif; ?>
                                            <?php elseif ($category === 'SPREI_BED_COVER'): ?>
                                                <strong>Sprei <?= (int) $option['length'] ?> × <?= (int) $option['width'] ?> × <?= $height ?> cm</strong>
                                                <?php if (!empty($option['bedcover_length']) && !empty($option['bedcover_width'])): ?>
                                                    <small>Bedcover <?= (int) $option['bedcover_length'] ?> × <?= (int) $option['bedcover_width'] ?> cm</small>
                                                <?php else: ?>
                                                    <small>Ukuran bedcover dikonfirmasi Admin</small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <strong><?= (int) $option['length'] ?> × <?= (int) $option['width'] ?> × <?= $height ?> cm</strong>
                                                <?php if (!empty($option['included_sets'])): ?>
                                                    <small>Termasuk <?= (int) $option['included_sets'] ?> set sarung</small>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if ($hasOptionPrice): ?>
                                                <b>Rp <?= number_format((float) $option['price'], 0, ',', '.') ?></b>
                                            <?php else: ?>
                                                <b class="detail-price-unavailable">Harga belum tersedia</b>
                                            <?php endif; ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($category === 'BED_COVER' && count($sizeOptions) < count($displaySizeOptions)): ?>
                                <p class="detail-empty-sizes">Variasi tanpa harga di database tidak dapat dipilih. Silakan hubungi Admin untuk melengkapi harga.</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="detail-empty-sizes">Harga ukuran standar belum tersedia. Silakan pilih ukuran custom untuk konfirmasi Admin.</p>
                        <?php endif; ?>
                    </section>

                    <fieldset class="detail-section detail-custom-section" hidden>
                        <legend><?= $category === 'BED_COVER' ? 'Ukuran Bedcover (cm)' : 'Ukuran Custom' ?></legend>
                        <?php if ($category === 'BED_COVER'): ?>
                            <p class="detail-custom-hint">Masukkan panjang dan lebar bedcover sesuai kebutuhan.</p>
                        <?php elseif ($category === 'SPREI_BED_COVER'): ?>
                            <p class="detail-custom-hint">Masukkan ukuran sprei dan bedcover secara terpisah.</p>
                        <?php else: ?>
                            <p class="detail-custom-hint">Masukkan dimensi kasur sesuai kebutuhan.</p>
                        <?php endif; ?>
                        <div class="detail-dimension-grid<?= $category === 'BED_COVER' ? ' detail-dimension-grid--two' : '' ?>">
                            <label class="detail-dimension-field" for="length">
                                <span><?= $category === 'BED_COVER' ? 'Panjang bedcover' : 'Panjang kasur' ?></span>
                                <span class="detail-input-wrap">
                                    <input type="number" id="length" name="length" min="1" max="1000" step="1" value="<?= $customLength > 0 ? $customLength : '' ?>" data-standard="<?= $customLength ?>" readonly required>
                                    <small>cm</small>
                                </span>
                            </label>
                            <label class="detail-dimension-field" for="width">
                                <span><?= $category === 'BED_COVER' ? 'Lebar bedcover' : 'Lebar kasur' ?></span>
                                <span class="detail-input-wrap">
                                    <input type="number" id="width" name="width" min="1" max="1000" step="1" value="<?= $customWidth > 0 ? $customWidth : '' ?>" data-standard="<?= $customWidth ?>" readonly required>
                                    <small>cm</small>
                                </span>
                            </label>
                            <?php if ($category === 'BED_COVER'): ?>
                                <input type="hidden" id="height" name="height" value="<?= $height ?>" data-standard="<?= $height ?>">
                            <?php else: ?>
                                <label class="detail-dimension-field" for="height">
                                    <span>Tinggi kasur</span>
                                    <span class="detail-input-wrap">
                                        <input type="number" id="height" name="height" min="1" max="1000" step="1" value="<?= $height ?>" data-standard="<?= $height ?>" readonly required>
                                        <small>cm</small>
                                    </span>
                                </label>
                            <?php endif; ?>
                            <?php if ($category === 'SPREI_BED_COVER'): ?>
                                <label class="detail-dimension-field" for="bedcoverLength">
                                    <span>Panjang bedcover</span>
                                    <span class="detail-input-wrap">
                                        <input
                                            type="number"
                                            id="bedcoverLength"
                                            name="bedcover_length"
                                            min="1"
                                            max="1000"
                                            step="1"
                                            value="<?= !empty($selectedVariant['bedcover_length']) ? (int) $selectedVariant['bedcover_length'] : '' ?>"
                                            readonly
                                            required>
                                        <small>cm</small>
                                    </span>
                                </label>
                                <label class="detail-dimension-field" for="bedcoverWidth">
                                    <span>Lebar bedcover</span>
                                    <span class="detail-input-wrap">
                                        <input
                                            type="number"
                                            id="bedcoverWidth"
                                            name="bedcover_width"
                                            min="1"
                                            max="1000"
                                            step="1"
                                            value="<?= !empty($selectedVariant['bedcover_width']) ? (int) $selectedVariant['bedcover_width'] : '' ?>"
                                            readonly
                                            required>
                                        <small>cm</small>
                                    </span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </fieldset>
                <?php else: ?>
                    <section class="detail-section detail-pillow-sizes" aria-labelledby="pillowSizesTitle">
                        <h3 id="pillowSizesTitle" class="detail-section-title">Ukuran Standar per Set</h3>
                        <?php if ($coverSizes !== []): ?>
                            <dl class="detail-cover-size-list">
                                <?php foreach ($coverSizes as $label => $size): ?>
                                    <div><dt><?= aman($label) ?></dt><dd><?= aman($size) ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        <?php else: ?>
                            <p class="detail-empty-sizes">Ukuran standar produk belum diatur.</p>
                        <?php endif; ?>
                        <p class="detail-custom-hint">Produk ini hanya tersedia dalam ukuran standar.</p>
                    </section>
                <?php endif; ?>

                <div class="detail-quantity-row">
                    <div>
                        <h3><?= $isPillowBolster ? 'Jumlah Set' : ($category === 'BED_COVER' ? 'Jumlah Bedcover' : 'Jumlah Produk') ?></h3>
                        <p><?= $isPillowBolster ? '1 set = 1 sarung bantal + 1 sarung guling.' : ($category === 'BED_COVER' ? 'Tentukan jumlah bedcover yang ingin dipesan.' : 'Jumlah produk yang ingin dipesan.') ?></p>
                    </div>
                    <div class="detail-stepper" data-stepper data-min="1" data-max="<?= max(1, min(50, $stock)) ?>">
                        <button type="button" data-step="-1" aria-label="Kurangi jumlah produk">−</button>
                        <output id="qtySprei">1</output>
                        <button type="button" data-step="1" aria-label="Tambah jumlah produk">+</button>
                    </div>
                </div>

                <?php if ($allowsExtras): ?>
                    <div class="detail-extra-row">
                        <div>
                            <h3>Tambahan Set Sarung Bantal &amp; Guling <span>(Opsional)</span></h3>
                            <p>1 set = 1 sarung bantal + 1 sarung guling.</p>
                        </div>
                        <div class="detail-stepper detail-stepper--small" data-stepper data-min="0" data-max="20">
                            <button type="button" data-step="-1" aria-label="Kurangi tambahan set sarung">−</button>
                            <output id="qtySetSarung">0</output>
                            <button type="button" data-step="1" aria-label="Tambah set sarung">+</button>
                        </div>
                    </div>
                <?php endif; ?>

                <section class="detail-price-summary" aria-live="polite">
                    <div>
                        <span>Estimasi harga</span>
                        <small id="priceExplanation"><?= $category === 'BED_COVER' ? ($hasStandardPrice ? 'Estimasi harga belum termasuk ongkir.' : 'Harga ukuran custom ditentukan Admin setelah ukuran Anda diverifikasi. Belum termasuk ongkir.') : ($hasStandardPrice ? 'Belum termasuk ongkir.' : 'Harga custom ditentukan Admin setelah spesifikasi diverifikasi.') ?></small>
                    </div>
                    <strong id="estimatedPrice"><?= $hasStandardPrice ? 'Rp ' . number_format($standardPrice, 0, ',', '.') : 'Ditentukan Admin' ?></strong>
                </section>
                <?php if ($category === 'SPREI_BED_COVER'): ?>
                    <p class="detail-package-note">Harga varian tersedia sebagai harga paket; rincian harga tiap komponen belum tersedia.</p>
                <?php endif; ?>

                <label class="detail-note-field" for="note">
                    <span>Catatan <small>(Opsional)</small></span>
                    <textarea id="note" name="catatan" rows="3" maxlength="1000" placeholder="<?= $category === 'BED_COVER' ? 'Contoh: Instruksi khusus untuk penjahit...' : 'Contoh: Karet keliling penuh, resleting bawah, atau instruksi khusus penjahit...' ?>"></textarea>
                </label>

                <p class="detail-form-message" id="formMessage" role="alert" hidden></p>
                <button type="submit" class="detail-submit" id="submitOrder" <?= $stock < 1 || (!$isPillowBolster && $sizeOptions === []) ? 'disabled' : '' ?>>
                    <span>Tambahkan ke Keranjang</span>
                    <span aria-hidden="true">→</span>
                </button>
                <p class="detail-submit-note">Estimasi belum termasuk ongkir. Tagihan final dikonfirmasi Admin.</p>
            </form>
        </div>
    </main>

    <?php require __DIR__ . '/../layouts/footer.php'; ?>
    <script src="/assets/js/customer/detail.js?v=<?= (int) filemtime(__DIR__ . '/../../../public/assets/js/customer/detail.js') ?>"></script>
</body>
</html>
