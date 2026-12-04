<div class="product-form-grid product-extra-fields" data-extra-set <?= $hasExtraSet ? '' : 'hidden' ?>>
    <div class="product-variant-heading product-spec-heading">
        <strong>Spesifikasi &amp; Biaya Tambahan</strong>
        <small>Berlaku untuk Sprei dan Sprei + Bedcover.</small>
    </div>
    <?php require __DIR__ . '/product-form-height.php'; ?>
    <label class="product-form-field product-extra-price-field" for="tambahan_set_sarung_harga">
        <span>Tambahan Set Bantal &amp; Guling</span>
        <span class="product-currency-control">
            <span class="product-currency-prefix" aria-hidden="true">Rp</span>
            <input type="number" id="tambahan_set_sarung_harga" name="tambahan_set_sarung_harga" value="<?= $escape($product['tambahan_set_sarung_harga'] ?? 0) ?>" min="0" max="9999999999" step="1" inputmode="numeric" <?= $hasExtraSet ? '' : 'disabled' ?>>
        </span>
        <small>Per set, untuk Sprei &amp; Paket.</small>
    </label>
</div>
