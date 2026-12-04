<?php
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$product = is_array($product ?? null) ? $product : [];
$category = product_normalize_category($product['kategori_produk'] ?? 'SPREI');
$selectedCategories = [$category];
$hasSprei = in_array('SPREI', $selectedCategories, true);
$hasExtraSet = $hasSprei || in_array('SPREI_BED_COVER', $selectedCategories, true);
$isPillowBolster = in_array('SARUNG_BANTAL_GULING', $selectedCategories, true);
$photoUrl = $isEdit && !empty($product['gambar_produk']) ? product_image_url($product['gambar_produk']) : null;
$title = $isEdit ? 'Edit Produk' : 'Tambah Produk';
$assetUrl = static function (string $path): string {
    return $path . '?v=' . filemtime(__DIR__ . '/../../../public' . $path);
};
$categories = [
    'SPREI' => ['Sprei', 'Sudah termasuk sarung bantal & guling.'],
    'BED_COVER' => ['Bedcover', 'Bedcover saja.'],
    'SPREI_BED_COVER' => ['Sprei + Bedcover', 'Paket sprei dan bedcover.'],
    'SARUNG_BANTAL_GULING' => ['Sarung Bantal & Guling', 'Dihitung per set, ukuran standar.'],
];
$savedVariantPrices = [];
foreach ($product['variasi'] ?? [] as $savedVariant) {
    $savedVariantPrices[$savedVariant['jenis_variasi']][
        (int) $savedVariant['panjang_kasur'] . 'x' . (int) $savedVariant['lebar_kasur']
    ] = $savedVariant['harga'];
}
$height = $product['tinggi_standar'] ?? ($isEdit ? '' : '25');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../layouts/head-common.php'; ?>
    <title><?= $escape($title) ?> - Griya Sprei</title>
    <link rel="stylesheet" href="<?= $escape($assetUrl('/assets/css/admin/sidebar.css')) ?>">
    <link rel="stylesheet" href="/assets/css/admin/dashboard-new.css">
    <link rel="stylesheet" href="<?= $escape($assetUrl('/assets/css/admin/product-form.css')) ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= $escape($assetUrl('/assets/css/admin/product-create.css')) ?>">
</head>
<body class="admin-dashboard admin-product-form-page<?= $isEdit ? ' admin-edit-product' : '' ?>">
<div class="admin-layout">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

    <main class="dashboard-main product-form-main">
        <button type="button" class="burger-btn" id="burgerBtn" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false">&#9776;</button>
        <nav class="product-form-breadcrumb" aria-label="Breadcrumb">
            <a href="/?page=admin-dashboard">Admin</a>
            <span aria-hidden="true">›</span>
            <a href="/?page=admin-products">Katalog Produk</a>
            <span aria-hidden="true">›</span>
            <span aria-current="page"><?= $isEdit ? 'Edit Produk' : 'Tambah Produk Baru' ?></span>
        </nav>

        <header class="product-form-heading">
            <h1><?= $isEdit ? $escape($title) : 'Tambah Katalog Produk' ?></h1>
            <p><?= $isEdit ? 'Perbarui informasi produk di katalog Griya Sprei.' : 'Isi data di bawah, lalu cek pratinjau di kanan sebelum menyimpan.' ?> Tanda <b>*</b> wajib diisi.</p>
        </header>

        <form id="productForm" class="product-form-card" data-edit="<?= $isEdit ? 'true' : 'false' ?>" action="/?action=<?= $isEdit ? 'admin-product-update' : 'admin-product-store' ?>" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id_produk" value="<?= (int) $product['id_produk'] ?>">
            <?php endif; ?>

            <div class="product-form-sections">
                <?php if ($isEdit): ?>
                    <div class="product-edit-heading">
                        <div>
                            <h2><?= $escape($product['nama_produk'] ?? '') ?></h2>
                            <p>Periksa kembali perubahan sebelum menyimpannya.</p>
                        </div>
                        <span id="productChangeCount" role="status" hidden></span>
                    </div>
                <?php endif; ?>

                <section class="product-form-section">
                    <h2><span>1</span>Kategori &amp; Informasi Produk</h2>
                    <p><?= $isEdit ? 'Pilih kategori produk ini.' : 'Pilih satu atau lebih kategori. Setiap kategori yang dipilih akan disimpan sebagai produk tersendiri.' ?></p>
                    <fieldset class="product-categories" aria-label="Kategori produk">
                        <?php foreach ($categories as $value => [$label, $description]): ?>
                            <label>
                                <input type="<?= $isEdit ? 'radio' : 'checkbox' ?>" name="<?= $isEdit ? 'kategori_produk' : 'kategori_produk[]' ?>" data-category-choice value="<?= $escape($value) ?>" <?= $category === $value ? 'checked' : '' ?> <?= $isEdit ? 'required' : '' ?>>
                                <strong><?= $escape($label) ?></strong>
                                <small><?= $escape($description) ?></small>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="product-form-grid">
                        <label class="product-form-field product-form-field--full" for="nama_produk">
                            <span>Nama Produk <b>*</b></span>
                            <input type="text" id="nama_produk" name="nama_produk" maxlength="150" value="<?= $escape($product['nama_produk'] ?? '') ?>" placeholder="Contoh: Ivory" required>
                            <small>Contoh penamaan: nama motif atau warna. Maks. 150 karakter.</small>
                        </label>
                        <label class="product-form-field" for="jenis_kain">
                            <span>Jenis Kain <b>*</b></span>
                            <select id="jenis_kain" name="jenis_kain" required>
                                <option value="">Pilih jenis kain</option>
                                <?php foreach ([
                                    'TENCEL' => 'Tencel',
                                    'KATUN_JEPANG' => 'Katun Jepang',
                                    'KATUN_LOKAL' => 'Katun Lokal',
                                    'MICROTENCEL' => 'Premium Microtencel',
                                    'MICROTEX' => 'Microtex',
                                ] as $value => $label): ?>
                                    <option value="<?= $escape($value) ?>" <?= ($product['jenis_kain'] ?? '') === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="product-form-field" for="motif">
                            <span>Motif <small>(Opsional)</small></span>
                            <input type="text" id="motif" name="motif" maxlength="150" value="<?= $escape($product['motif'] ?? '') ?>" placeholder="Contoh: Polos">
                        </label>
                        <label class="product-form-field" for="stok">
                            <span>Stok <b>*</b></span>
                            <span class="product-input-suffix">
                                <input type="number" id="stok" name="stok" value="<?= $escape($product['stok'] ?? '') ?>" min="0" step="1" required>
                                <span aria-hidden="true">set</span>
                            </span>
                            <?php if (!$isEdit): ?><small>Jumlah stok awal ini berlaku untuk masing-masing produk yang dibuat.</small><?php endif; ?>
                        </label>
                    </div>
                </section>

                <section class="product-form-section product-variations">
                    <h2><span>2</span>Varian Ukuran &amp; Harga</h2>
                    <p>Isi harga untuk ukuran yang tersedia. Baris yang kosong tidak ditawarkan di katalog.</p>

                    <?php foreach (['SPREI' => 'Harga sprei', 'BED_COVER' => 'Harga bedcover', 'SPREI_BED_COVER' => 'Harga paket'] as $formCategory => $priceLabel): ?>
                        <?php $formType = product_category_variant_type($formCategory); ?>
                        <?php $isSelected = in_array($formCategory, $selectedCategories, true); ?>
                        <div class="product-variant-section" data-variant-section="<?= $escape($formCategory) ?>"<?= $isSelected ? '' : ' hidden' ?>>
                            <div class="product-variant-heading">
                                <strong><?= $escape(product_category_label($formCategory)) ?></strong>
                                <small><?= match ($formCategory) {
                                    'SPREI' => 'Harga sudah termasuk sarung bantal & guling.',
                                    'BED_COVER' => 'Harga sesuai ukuran bedcover pada tiap baris.',
                                    'SPREI_BED_COVER' => 'Harga paket mencakup sprei + bedcover dan dapat diubah.',
                                } ?></small>
                            </div>
                            <div class="product-variant-table-scroll" tabindex="0" role="region" aria-label="Tabel variasi <?= $escape(product_category_label($formCategory)) ?>">
                                <table class="product-variant-table">
                                    <thead>
                                        <tr>
                                            <th>Ukuran Kasur (cm)</th>
                                            <?php if ($formCategory !== 'SPREI'): ?><th>Ukuran Bedcover (cm)</th><?php else: ?><th>Isi Sarbungul</th><?php endif; ?>
                                            <th><?= $escape($priceLabel) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (product_variant_sizes($formCategory, $product['variasi'] ?? []) as $sizeKey => $variantSize): ?>
                                            <?php
                                            $priceValue = $savedVariantPrices[$formType][$sizeKey] ?? '';
                                            ?>
                                            <tr data-size-key="<?= $escape($sizeKey) ?>">
                                                <th scope="row"><?= $variantSize['length'] ?> × <?= $variantSize['width'] ?></th>
                                                <?php if ($formCategory === 'SPREI'): ?>
                                                    <td><?= (int) $variantSize['included_sets'] ?> set</td>
                                                <?php else: ?>
                                                    <td><?= (int) $variantSize['bedcover_length'] ?> × <?= (int) $variantSize['bedcover_width'] ?></td>
                                                <?php endif; ?>
                                                <td>
                                                    <label class="product-variant-price">
                                                        <span>Rp</span>
                                                        <input class="variant-price" type="number" name="variasi[<?= $escape($formCategory) ?>][<?= $escape($sizeKey) ?>]" value="<?= $escape($priceValue) ?>" min="1" max="9999999999" step="1" inputmode="numeric" placeholder="Harga"<?= $isSelected ? '' : ' disabled' ?>>
                                                    </label>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <button type="button" class="product-add-size" data-add-size>+ Tambah Ukuran</button>
                            <template data-size-template>
                                <tr data-new-size>
                                    <th scope="row">
                                        <span class="product-size-dimensions">
                                            <input type="number" data-size-field="panjang_kasur" aria-label="Dimensi pertama kasur (cm)" placeholder="90" min="1" max="2147483647" required>
                                            <span aria-hidden="true">×</span>
                                            <input type="number" data-size-field="lebar_kasur" aria-label="Dimensi kedua kasur (cm)" placeholder="200" min="1" max="2147483647" required>
                                        </span>
                                    </th>
                                    <td>
                                        <span class="product-size-dimensions">
                                            <?php if ($formCategory === 'SPREI'): ?>
                                                <input type="number" data-size-field="isi_sarung" aria-label="Jumlah set sarung bantal dan guling" placeholder="1" min="1" max="2" required>
                                                <span>set</span>
                                            <?php else: ?>
                                                <input type="number" data-size-field="panjang_bedcover" aria-label="Dimensi pertama bedcover (cm)" placeholder="150" min="1" max="2147483647" required>
                                                <span aria-hidden="true">×</span>
                                                <input type="number" data-size-field="lebar_bedcover" aria-label="Dimensi kedua bedcover (cm)" placeholder="240" min="1" max="2147483647" required>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="product-size-dimensions">
                                            <label class="product-variant-price">
                                                <span>Rp</span>
                                                <input class="variant-price" type="number" data-size-field="harga" aria-label="<?= $escape($priceLabel) ?> untuk ukuran baru" min="1" max="9999999999" inputmode="numeric" placeholder="Harga" required>
                                            </label>
                                            <button type="button" class="product-remove-size" data-remove-size aria-label="Batalkan baris ukuran baru">×</button>
                                        </span>
                                    </td>
                                </tr>
                            </template>
                        </div>
                        <?php if ($formCategory === 'SPREI'): require __DIR__ . '/product-form-specifications.php'; endif; ?>
                    <?php endforeach; ?>

                    <div class="product-variant-section product-pillow-section" data-variant-section="SARUNG_BANTAL_GULING"<?= $isPillowBolster ? '' : ' hidden' ?>>
                        <div class="product-variant-heading">
                            <strong>Sarung Bantal &amp; Guling</strong>
                            <small>Harga dihitung per set: 1 sarung bantal + 1 sarung guling.</small>
                        </div>
                        <div class="product-variant-table-scroll" tabindex="0" role="region" aria-label="Ukuran standar sarung">
                            <table class="product-variant-table product-pillow-table">
                                <thead><tr><th>Isi Set</th><th>Ukuran (cm)</th></tr></thead>
                                <tbody>
                                    <?php foreach ([
                                        'bantal' => ['Sarung Bantal', 'panjang_sarung_bantal_standar', 'lebar_sarung_bantal_standar', 50, 70],
                                        'guling' => ['Sarung Guling', 'panjang_sarung_guling_standar', 'lebar_sarung_guling_standar', 75, 100],
                                    ] as [$label, $lengthField, $widthField, $defaultLength, $defaultWidth]): ?>
                                        <tr>
                                            <th scope="row"><?= $escape($label) ?></th>
                                            <td>
                                                <span class="product-pillow-dimensions">
                                                    <input type="number" name="<?= $escape($lengthField) ?>" value="<?= $escape($product[$lengthField] ?? $defaultLength) ?>" min="1" max="2147483647" step="1" <?= $isPillowBolster ? 'required' : 'disabled' ?>>
                                                    <span>×</span>
                                                    <input type="number" name="<?= $escape($widthField) ?>" value="<?= $escape($product[$widthField] ?? $defaultWidth) ?>" min="1" max="2147483647" step="1" <?= $isPillowBolster ? 'required' : 'disabled' ?>>
                                                    <span>cm</span>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="product-form-grid product-extra-fields">
                            <label class="product-form-field" for="harga_dasar_pillow">
                                <span>Harga per Set <b>*</b></span>
                                <span class="product-currency-control">
                                    <span class="product-currency-prefix" aria-hidden="true">Rp</span>
                                    <input type="number" id="harga_dasar_pillow" name="harga_dasar" value="<?= $escape($isPillowBolster ? ($product['harga_dasar'] ?? '') : '') ?>" min="1" max="9999999999" step="1" inputmode="numeric" <?= $isPillowBolster ? 'required' : 'disabled' ?>>
                                </span>
                                <small>1 set = 1 sarung bantal + 1 sarung guling.</small>
                            </label>
                        </div>
                    </div>
                    <p class="product-package-note" data-package-note <?= in_array('SPREI_BED_COVER', $selectedCategories, true) ? '' : 'hidden' ?>>Harga paket adalah gabungan harga sprei dan bedcover. Masukkan harga paket yang dapat diedit.</p>
                    <p class="product-variant-error" id="variantError" role="status" aria-live="polite" tabindex="-1" hidden>Pilih minimal satu kategori dan isi harga yang valid untuk setiap kategori yang dipilih.</p>
                </section>

                <section class="product-form-section">
                    <h2><span>3</span>Foto &amp; Deskripsi</h2>
                    <p>Foto yang jelas membantu pelanggan memilih.</p>
                    <div class="product-form-field product-form-photo">
                        <div class="product-photo-picker">
                            <span class="product-photo-preview" id="productPhotoPreview" aria-hidden="true">
                                <?php if ($photoUrl): ?><img src="<?= $escape($photoUrl) ?>" alt=""><?php else: ?><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/></svg><?php endif; ?>
                            </span>
                            <div class="product-photo-copy">
                                <strong id="productPhotoName"><?= $isEdit && $photoUrl ? 'Foto saat ini. Pilih foto baru untuk menggantinya.' : 'Seret foto ke sini, atau pilih dari perangkat' ?></strong>
                                <small><?= $isEdit ? 'Kosongkan jika foto tidak diganti. JPG atau PNG, maks. 2 MB.' : 'JPG atau PNG, maksimal 2 MB. Disarankan rasio persegi.' ?></small>
                            </div>
                            <input type="file" aria-label="Foto Produk" id="gambar_produk" name="gambar_produk" accept=".jpg,.jpeg,.png,image/jpeg,image/png" <?= $isEdit ? '' : 'required' ?>>
                            <button type="button" class="product-photo-button" id="productPhotoButton"><?= $isEdit && $photoUrl ? 'Ganti Foto' : 'Pilih Foto' ?></button>
                        </div>
                        <small class="product-photo-error" id="productPhotoError" role="status" aria-live="polite" hidden></small>
                    </div>
                    <label class="product-form-field product-form-field--full" for="deskripsi">
                        <span>Deskripsi Singkat <small>(Opsional)</small></span>
                        <textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Tambahkan informasi singkat tentang produk"><?= $escape($product['deskripsi'] ?? '') ?></textarea>
                    </label>
                </section>
            </div>

            <aside class="product-form-summary">
                <section class="product-form-section">
                    <h2>Pratinjau di Katalog</h2>
                    <div class="product-catalog-card">
                        <div id="catalogPhoto" class="product-catalog-photo" aria-hidden="true">
                            <?php if ($photoUrl): ?><img src="<?= $escape($photoUrl) ?>" alt=""><?php else: ?><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/></svg><?php endif; ?>
                        </div>
                        <div class="product-catalog-details">
                            <small id="catalogFabric"><?= $escape(product_fabric_label($product['jenis_kain'] ?? null)) ?></small>
                            <strong id="catalogName"><?= $escape($product['nama_produk'] ?? 'Nama produk') ?></strong>
                            <small id="catalogVariants">0 varian ukuran · 1 kategori</small>
                            <strong id="catalogPrice">Harga belum diisi</strong>
                        </div>
                    </div>
                </section>

                <?php if ($isEdit): ?>
                    <section class="product-form-section">
                        <h2>Ringkasan Perubahan</h2>
                        <div id="productChanges" class="product-edit-changes" aria-live="polite">Belum ada perubahan.</div>
                    </section>
                <?php endif; ?>

                <section class="product-form-section"<?= $isEdit ? ' hidden' : '' ?>>
                    <h2>Kelengkapan Data</h2>
                    <ul class="product-checklist">
                        <li data-check="identity">Kategori &amp; nama produk</li>
                        <li data-check="fabric">Jenis kain</li>
                        <li data-check="variants">Varian, harga &amp; biaya tambahan</li>
                        <li class="product-photo-check" data-check="photo">
                            <span id="productPhotoCheckLabel"><?= $photoUrl ? 'Foto produk tersedia' : 'Foto produk belum dipilih' ?></span>
                        </li>
                    </ul>
                </section>

                <footer class="product-form-actions">
                    <a href="/?page=admin-products" class="product-form-cancel" id="productCancel">Batal</a>
                    <button type="submit" class="product-form-save" id="productSaveButton">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                        <span><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Produk' ?></span>
                    </button>
                </footer>
            </aside>
        </form>
    </main>
</div>
<script src="/assets/js/admin/sidebar.js"></script>
<script src="<?= $escape($assetUrl('/assets/js/admin/product-category-height.js')) ?>"></script>
<script src="<?= $escape($assetUrl('/assets/js/admin/product-form.js')) ?>"></script>
</body>
</html>
