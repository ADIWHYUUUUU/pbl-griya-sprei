<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$formOnly = ($_GET['fragment'] ?? null) === 'order-form';
if ($formOnly) {
    session_write_close();
    header('Cache-Control: no-store');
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
$dataProduk = $productController->getProductById($id, $_GET['jenis'] ?? null);
if (!$dataProduk) {
    http_response_code(404);
    exit('Produk tidak ditemukan.');
}

$category = product_normalize_category((string) $dataProduk['kategori_produk']);
$catalogProductTypes = $productController->getCatalogProductTypes($id);
$productVariants = $productController->getProductVariants($id);
$sizeOptions = product_standard_variant_options($dataProduk, $productVariants);
$displaySizeOptions = $sizeOptions;
if (in_array($category, ['BED_COVER', 'SPREI_BED_COVER'], true)) {
    $availableOptions = [];
    foreach ($sizeOptions as $option) {
        $availableOptions[$option['key']] = $option;
    }

    $displaySizeOptions = [];
    foreach (product_variant_sizes('BED_COVER', $productVariants) as $key => $variant) {
        $displaySizeOptions[] = $availableOptions[$key] ?? array_merge($variant, [
            'key' => $key,
            'price' => null,
        ]);
    }
}
$isPillowBolster = product_is_pillow_bolster_category($category);
$coverSizes = product_standard_cover_sizes($dataProduk);
if ($isPillowBolster && $coverSizes === []) {
    $coverLength = (int) ($dataProduk['panjang_default'] ?? 0);
    $coverWidth = (int) ($dataProduk['lebar_default'] ?? 0);
    if ($coverLength > 0 && $coverWidth > 0) {
        $coverSizes['Ukuran produk'] = "{$coverLength} × {$coverWidth} cm";
    }
}
$allowsExtras = in_array($category, ['SPREI', 'SPREI_BED_COVER'], true);
$fabric = (string) ($dataProduk['jenis_kain'] ?? '');
$fabricLabel = product_fabric_label($fabric);
$productImage = !$formOnly && !empty($dataProduk['gambar_produk'])
    ? product_image_url($dataProduk['gambar_produk'])
    : '';
$height = (int) ($dataProduk['tinggi_standar'] ?? product_default_height_for_fabric($fabric));
$selectedVariant = null;

foreach ($sizeOptions as $option) {
    if (
        (int) $option['length'] === (int) ($dataProduk['panjang_default'] ?? 0)
        && (int) $option['width'] === (int) ($dataProduk['lebar_default'] ?? 0)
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
$selectedLength = (int) ($selectedVariant['length'] ?? $dataProduk['panjang_default'] ?? 0);
$selectedWidth = (int) ($selectedVariant['width'] ?? $dataProduk['lebar_default'] ?? 0);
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
$categories = array_intersect_key($categories, array_flip(array_column($catalogProductTypes, 'kategori_produk')));

$cartMessage = (string) ($_SESSION['cart_message'] ?? '');
$cartMessageType = ($_SESSION['cart_message_type'] ?? '') === 'success' ? 'success' : 'error';
if (!$formOnly) {
    unset($_SESSION['cart_message'], $_SESSION['cart_message_type']);
}

function aman($teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<?php if (!$formOnly): ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../layouts/head-common.php'; ?>
    <title><?= aman($dataProduk['nama_produk']) ?> - Griya Sprei</title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/customer/detail.css?v=<?= (int) filemtime(__DIR__ . '/../../../public/assets/css/customer/detail.css') ?>">
</head>
<body class="customer-product-detail">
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
                    <h1 id="productName"><?= aman($dataProduk['nama_produk']) ?></h1>
                    <p class="detail-fabric">Jenis kain: <strong><?= aman($fabricLabel) ?></strong></p>
                    <?php if (trim((string) ($dataProduk['deskripsi'] ?? '')) !== ''): ?>
                        <p class="detail-description"><?= aman($dataProduk['deskripsi']) ?></p>
                    <?php else: ?>
                        <p class="detail-description">Informasi produk akan dikonfirmasi oleh Admin.</p>
                    <?php endif; ?>

                    <aside class="detail-notice">
                        <span class="detail-notice-icon" aria-hidden="true">i</span>
                        <div>
                            <h2>Pemberitahuan Tagihan &amp; Verifikasi</h2>
                            <p>Harga dan ongkir final akan dikonfirmasi oleh Admin setelah spesifikasi pesanan Anda diverifikasi.</p>
                        </div>
                    </aside>
                </section>
            </section>

<?php endif; ?>
            <form
                class="detail-card detail-order-form is-standard"
                id="orderForm"
                action="/?action=customer-cart-add"
                method="POST"
                data-standard-only="<?= $isPillowBolster ? 'true' : 'false' ?>"
                data-category="<?= aman($category) ?>"
                data-standard-price="<?= $hasStandardPrice ? aman(number_format($standardPrice, 2, '.', '')) : '' ?>"
                data-extra-set-price="<?= aman(number_format($extraSetPrice, 2, '.', '')) ?>"
                novalidate>
                <input type="hidden" name="id_produk" value="<?= (int) $dataProduk['id_produk'] ?>">
                <input type="hidden" name="kategori_produk" value="<?= aman($category) ?>">
                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="jenis_kain" value="<?= aman($fabric) ?>">
                <input type="hidden" name="mode" id="modeInput" value="standard">
                <input type="hidden" name="qtySprei" id="qtySpreiInput" value="1">
                <input type="hidden" name="qtyBantal" id="qtyBantalInput" value="0">
                <input type="hidden" name="qtyGuling" id="qtyGulingInput" value="0">

                <header class="detail-form-heading">
                    <h2>Konfigurasi Ukuran &amp; Spesifikasi</h2>
                </header>

                <?php if ($categories !== []): ?>
                    <fieldset class="detail-section detail-category-section">
                        <legend><?= count($categories) > 1 ? 'Pilih Kategori' : 'Kategori' ?></legend>
                        <nav class="detail-category-grid" aria-label="Kategori produk">
                            <?php foreach ($categories as $categoryCode => [$categoryName, $categoryDescription]): ?>
                                <?php $isActiveCategory = $categoryCode === $category; ?>
                                <a
                                    href="/?page=customer-detail&amp;id=<?= $id ?>&amp;jenis=<?= rawurlencode($categoryCode) ?>"
                                    class="detail-category-card<?= $isActiveCategory ? ' is-selected' : '' ?>"
                                    <?= $isActiveCategory ? 'aria-current="page"' : '' ?>>
                                    <strong><?= aman($categoryName) ?></strong>
                                    <span><?= aman($categoryDescription) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    </fieldset>
                <?php endif; ?>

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
                            <?= $category === 'SPREI' ? 'Pilih Varian Ukuran (Lebar × Panjang × Tinggi, cm)' : 'Pilih Varian Ukuran Kasur (Lebar × Panjang, cm)' ?>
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
                                            <?php if ($category !== 'SPREI'): ?>
                                                <strong><?= (int) $option['length'] ?> × <?= (int) $option['width'] ?></strong>
                                                <?php if (!empty($option['bedcover_length']) && !empty($option['bedcover_width'])): ?>
                                                    <small>Bedcover <?= (int) $option['bedcover_length'] ?> × <?= (int) $option['bedcover_width'] ?></small>
                                                <?php else: ?>
                                                    <small>Ukuran bedcover dikonfirmasi Admin</small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <strong><?= (int) $option['length'] ?> × <?= (int) $option['width'] ?> × <?= $height ?></strong>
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
                            <?php if (in_array($category, ['BED_COVER', 'SPREI_BED_COVER'], true) && count($sizeOptions) < count($displaySizeOptions)): ?>
                                <p class="detail-empty-sizes">Variasi tanpa harga di database tidak dapat dipilih. Silakan hubungi Admin untuk melengkapi harga.</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="detail-empty-sizes">Harga ukuran standar belum tersedia. Silakan pilih ukuran custom untuk konfirmasi Admin.</p>
                        <?php endif; ?>
                    </section>

                    <fieldset class="detail-section detail-custom-section" hidden>
                        <legend><?= $category === 'BED_COVER' ? 'Ukuran Bedcover (cm)' : 'Ukuran Sprei (cm)' ?></legend>
                        <div class="detail-dimension-grid<?= $category === 'BED_COVER' ? ' detail-dimension-grid--two' : '' ?>">
                            <label class="detail-dimension-field" for="length">
                                <span>Panjang</span>
                                <span class="detail-input-wrap">
                                    <input type="number" id="length" name="length" min="1" max="1000" step="1" value="<?= $customLength > 0 ? $customLength : '' ?>" data-standard="<?= $customLength ?>" readonly required>
                                </span>
                                <small>Tentukan panjang · cm</small>
                            </label>
                            <label class="detail-dimension-field" for="width">
                                <span>Lebar</span>
                                <span class="detail-input-wrap">
                                    <input type="number" id="width" name="width" min="1" max="1000" step="1" value="<?= $customWidth > 0 ? $customWidth : '' ?>" data-standard="<?= $customWidth ?>" readonly required>
                                </span>
                                <small>Tentukan lebar · cm</small>
                            </label>
                            <?php if ($category === 'BED_COVER'): ?>
                                <input type="hidden" id="height" name="height" value="<?= $height ?>" data-standard="<?= $height ?>">
                            <?php else: ?>
                                <label class="detail-dimension-field" for="height">
                                    <span>Tinggi</span>
                                    <span class="detail-input-wrap">
                                        <input type="number" id="height" name="height" min="1" max="1000" step="1" value="<?= $height ?>" data-standard="<?= $height ?>" readonly required>
                                    </span>
                                    <small>Tentukan tebal kasur · cm</small>
                                </label>
                            <?php endif; ?>
                        </div>
                        <?php if ($category === 'SPREI_BED_COVER'): ?>
                            <h3 class="detail-section-title detail-bedcover-title">Ukuran Bedcover (cm)</h3>
                            <div class="detail-dimension-grid detail-dimension-grid--two">
                                <label class="detail-dimension-field" for="bedcoverLength">
                                    <span>Panjang</span>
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
                                    </span>
                                    <small>Tentukan panjang · cm</small>
                                </label>
                                <label class="detail-dimension-field" for="bedcoverWidth">
                                    <span>Lebar</span>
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
                                    </span>
                                    <small>Tentukan lebar · cm</small>
                                </label>
                            </div>
                        <?php endif; ?>
                    </fieldset>
                <?php else: ?>
                    <section class="detail-section detail-pillow-sizes" aria-labelledby="pillowSizesTitle">
                        <h3 id="pillowSizesTitle" class="detail-section-title">Ukuran Standar</h3>
                        <p class="detail-custom-hint">Produk ini hanya tersedia dalam ukuran standar.</p>
                        <?php if ($coverSizes !== []): ?>
                            <dl class="detail-cover-size-list">
                                <?php foreach ($coverSizes as $label => $size): ?>
                                    <div><dt><?= aman($label) ?></dt><dd><?= aman($size) ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        <?php else: ?>
                            <p class="detail-empty-sizes">Ukuran standar produk belum diatur.</p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <div class="detail-quantity-row">
                    <div>
                        <h3><?= match ($category) {
                            'SPREI' => 'Jumlah Sprei',
                            'BED_COVER' => 'Jumlah Bedcover',
                            'SPREI_BED_COVER' => 'Jumlah Paket',
                            default => 'Jumlah Set',
                        } ?></h3>
                        <p><?= match ($category) {
                            'SPREI' => 'Sudah termasuk sarung bantal & guling.',
                            'BED_COVER' => 'Tentukan jumlah produk yang ingin dipesan.',
                            'SPREI_BED_COVER' => '1 paket = 1 sprei + 1 bedcover, termasuk sarung bantal & guling.',
                            default => '1 set = 1 sarung bantal + 1 sarung guling.',
                        } ?></p>
                    </div>
                    <div class="detail-stepper" data-stepper data-min="1" data-max="50">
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
                        <div class="detail-stepper" data-stepper data-min="0" data-max="20">
                            <button type="button" data-step="-1" aria-label="Kurangi tambahan set sarung">−</button>
                            <output id="qtySetSarung">0</output>
                            <button type="button" data-step="1" aria-label="Tambah set sarung">+</button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($category === 'SPREI_BED_COVER'): ?>
                    <p class="detail-package-note">Isi paket: 1 Sprei, 1 Bedcover, dan 2 set sarung bantal &amp; guling. Dua set sarung ini sudah termasuk dalam harga paket.</p>
                    <section class="detail-package-summary" id="packageSummary" aria-label="Ringkasan konfigurasi" aria-live="polite">
                        <h3>Ringkasan Konfigurasi</h3>
                        <dl>
                            <div><dt>Kategori</dt><dd>Sprei + Bedcover</dd></div>
                            <div><dt>Mode</dt><dd id="summaryMode">Standar</dd></div>
                            <div id="summaryMattressRow"><dt>Ukuran kasur</dt><dd id="summaryMattressSize">Pilih ukuran kasur</dd></div>
                            <div><dt>Ukuran Sprei</dt><dd id="summarySpreiSize">Pilih ukuran kasur</dd></div>
                            <div><dt>Ukuran Bedcover</dt><dd id="summaryBedcoverSize">Pilih ukuran kasur</dd></div>
                            <div><dt>Isi paket</dt><dd>1 Sprei, 1 Bedcover, 2 set sarung bantal &amp; guling</dd></div>
                            <div><dt>Tambahan set sarung</dt><dd id="summaryExtraSets">0 set</dd></div>
                            <div><dt>Jumlah pesanan</dt><dd id="summaryQuantity">1 paket</dd></div>
                            <div><dt>Harga paket per unit</dt><dd id="summaryBasePrice">Harga belum tersedia</dd></div>
                            <div><dt>Harga set tambahan</dt><dd id="summaryExtraPrice">-</dd></div>
                            <div><dt>Harga satuan</dt><dd id="summaryUnitPrice">Harga belum tersedia</dd></div>
                        </dl>
                    </section>
                <?php endif; ?>
                <section class="detail-price-summary" aria-live="polite">
                    <div>
                        <small id="priceExplanation"><?= $hasStandardPrice ? 'Estimasi harga, belum termasuk ongkir.' : 'Harga ukuran custom ditentukan Admin setelah ukuran Anda diverifikasi. Belum termasuk ongkir.' ?></small>
                    </div>
                    <strong id="estimatedPrice"><?= $hasStandardPrice ? 'Rp ' . number_format($standardPrice, 0, ',', '.') : 'Ditentukan Admin' ?></strong>
                </section>

                <label class="detail-note-field" for="note">
                    <span>Catatan:</span>
                    <textarea id="note" name="catatan" rows="3" maxlength="1000" placeholder="<?= $category === 'BED_COVER' ? 'Contoh: Instruksi khusus untuk penjahit...' : 'Contoh: Karet keliling penuh, resleting bawah, atau instruksi khusus penjahit...' ?>"></textarea>
                </label>

                <p class="detail-form-message" id="formMessage" role="alert" hidden></p>
                <button type="submit" class="detail-submit" id="submitOrder" <?= (!$isPillowBolster && $sizeOptions === []) ? 'disabled' : '' ?>>
                    <span>Tambahkan ke Keranjang</span>
                </button>
            </form>
<?php if (!$formOnly): ?>
        </div>
    </main>

    <?php require __DIR__ . '/../layouts/footer.php'; ?>
    <script src="/assets/js/customer/detail.js?v=<?= (int) filemtime(__DIR__ . '/../../../public/assets/js/customer/detail.js') ?>"></script>
</body>
</html>
<?php endif; ?>
