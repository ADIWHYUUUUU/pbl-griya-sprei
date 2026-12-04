<label class="product-form-field product-field-height" id="tinggi_standar_field" for="tinggi_standar" <?= $hasSprei ? '' : 'hidden' ?>>
    <span>Tinggi Sprei Standar <b>*</b></span>
    <span class="product-input-suffix">
        <input type="number" id="tinggi_standar" name="tinggi_standar" value="<?= $escape($height) ?>" min="1" max="1000" step="1" <?= $hasSprei ? 'required' : 'disabled' ?>>
        <span aria-hidden="true">cm</span>
    </span>
    <small>Berlaku untuk semua ukuran.</small>
</label>
