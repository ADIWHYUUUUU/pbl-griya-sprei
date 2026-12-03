document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("productForm");
  const photoInput = document.getElementById("gambar_produk");
  const photoButton = document.getElementById("productPhotoButton");
  const photoName = document.getElementById("productPhotoName");
  const photoPreview = document.getElementById("productPhotoPreview");
  const photoError = document.getElementById("productPhotoError");
  const variantError = document.getElementById("variantError");

  if (!form || !photoInput || !photoButton || !photoName || !photoPreview || !photoError) return;

  const maxPhotoSize = 2 * 1024 * 1024;
  const defaultPhotoName = photoName.textContent;
  const defaultPhotoPreview = photoPreview.innerHTML;
  const catalogPhoto = document.getElementById("catalogPhoto");
  const defaultCatalogPhoto = catalogPhoto.innerHTML;
  const picker = photoInput.closest(".product-photo-picker");
  const saveButton = document.getElementById("productSaveButton");
  const changes = document.getElementById("productChanges");
  const changeCount = document.getElementById("productChangeCount");
  const cancelLink = document.getElementById("productCancel");
  const formatNumber = new Intl.NumberFormat("id-ID");
  const hasExistingPhoto = Boolean(photoPreview.querySelector("img"));
  let previewUrl = null;
  let submitting = false;
  let variantSubmitAttempted = false;

  function field(name) {
    return form.elements.namedItem(name);
  }

  function selectedCategory() {
    return form.querySelector('input[name="kategori_produk"]:checked');
  }

  function activeVariantPrices() {
    return [...form.querySelectorAll(".variant-price")].filter((input) => !input.disabled);
  }

  function isValidPrice(input) {
    const value = Number(input.value);
    return /^\d+(?:\.\d{1,2})?$/.test(input.value.trim()) &&
      input.validity.valid &&
      Number.isFinite(value) &&
      value > 0;
  }

  function validVariantPrices() {
    return activeVariantPrices().filter((input) => input.value.trim() !== "" && isValidPrice(input));
  }

  function legacyPrice() {
    if (selectedCategory()?.value !== form.dataset.legacyCategory) return null;
    const value = Number(form.dataset.legacyPrice);
    return Number.isFinite(value) && value > 0 ? value : null;
  }

  function minimumProductPrice() {
    const category = selectedCategory()?.value;
    if (category === "SARUNG_BANTAL_GULING") {
      const price = Number(field("harga_dasar")?.value);
      return Number.isFinite(price) && price > 0 ? price : null;
    }

    const prices = validVariantPrices().map((input) => Number(input.value));
    return prices.length ? Math.min(...prices) : legacyPrice();
  }

  function productDetails() {
    const category = selectedCategory();
    const fabric = field("jenis_kain");
    const details = [
      ["Kategori", category?.closest("label").querySelector("strong").textContent ?? ""],
      ["Nama produk", field("nama_produk").value.trim()],
      ["Jenis kain", fabric.value ? fabric.selectedOptions[0].textContent : ""],
      ["Motif", field("motif").value.trim()],
      ["Tinggi sprei", field("tinggi_standar").disabled ? "" : field("tinggi_standar").value + " cm"],
      ["Harga per set", field("harga_dasar")?.disabled ? "" : (field("harga_dasar")?.value ?? "")],
      ["Tambahan set bantal & guling", field("tambahan_set_sarung_harga").disabled ? "" : field("tambahan_set_sarung_harga").value],
      ["Stok", field("stok").value],
      ["Foto", photoInput.files[0]?.name ?? (hasExistingPhoto ? "Foto saat ini" : "")],
      ["Deskripsi", field("deskripsi").value.trim()],
    ];

    form.querySelectorAll(".variant-price").forEach((input) => {
      const section = input.closest("[data-variant-section]");
      const size = input.closest("tr").querySelector("th").textContent.trim();
      details.push([`Harga ${section.dataset.variantSection} ${size}`, input.value.trim()]);
    });
    form.querySelectorAll('[data-variant-section="SARUNG_BANTAL_GULING"] input').forEach((input) => {
      details.push([input.name, input.value.trim()]);
    });

    return details;
  }

  const originalDetails = productDetails();

  function updateChanges() {
    if (!changes || !changeCount) return;

    const original = new Map(originalDetails);
    const updated = productDetails().filter(([label, value]) => value !== original.get(label));
    changeCount.hidden = updated.length === 0;
    changeCount.textContent = `${updated.length} perubahan belum disimpan`;
    changes.replaceChildren();

    if (!updated.length) {
      changes.textContent = "Belum ada perubahan.";
      return;
    }

    updated.forEach(([label, value]) => {
      const row = document.createElement("div");
      const title = document.createElement("strong");
      const previous = document.createElement("span");
      const current = document.createElement("span");
      title.textContent = label;
      previous.textContent = original.get(label) || "Kosong";
      current.textContent = value || "Kosong";
      row.append(title, previous, " → ", current);
      changes.append(row);
    });
  }

  function updateChecklist() {
    const category = selectedCategory()?.value;
    const name = field("nama_produk");
    const fabric = field("jenis_kain");
    const prices = validVariantPrices();
    const pillowPrice = field("harga_dasar");
    const isPillow = category === "SARUNG_BANTAL_GULING";
    const pillowDimensions = [...form.querySelectorAll('[data-variant-section="SARUNG_BANTAL_GULING"] input[type="number"]')]
      .filter((input) => input !== pillowPrice);
    const height = field("tinggi_standar");
    const completeVariants = isPillow
      ? Boolean(
        pillowPrice?.value &&
        isValidPrice(pillowPrice) &&
        pillowDimensions.every((input) => input.value && input.validity.valid),
      )
      : (prices.length > 0 || legacyPrice() !== null) &&
        (category !== "SPREI" || (height.value && height.validity.valid));
    const photoReady = photoInput.files.length > 0
      ? !photoInput.validationMessage
      : hasExistingPhoto;
    const checks = {
      identity: Boolean(category && name.value.trim() && name.validity.valid),
      fabric: Boolean(fabric.value && fabric.validity.valid),
      variants: completeVariants,
      photo: photoReady,
    };

    form.querySelectorAll("[data-check]").forEach((item) => {
      item.classList.toggle("is-complete", checks[item.dataset.check]);
    });
    document.getElementById("productPhotoCheckLabel").textContent = photoReady
      ? "Foto produk"
      : "Foto produk belum dipilih";

    if (variantError) {
      variantError.hidden = !variantSubmitAttempted || isPillow || prices.length > 0;
    }
  }

  function updateCatalog() {
    const category = selectedCategory();
    const fabric = field("jenis_kain");
    const productPrice = minimumProductPrice();
    const prices = validVariantPrices();
    document.getElementById("catalogFabric").textContent = fabric.value
      ? fabric.selectedOptions[0].textContent
      : "Jenis kain";
    document.getElementById("catalogName").textContent = field("nama_produk").value.trim() || "Nama produk";
    document.getElementById("catalogVariants").textContent =
      `${category?.value === "SARUNG_BANTAL_GULING" ? (productPrice ? "1" : "0") : (prices.length || (legacyPrice() ? 1 : 0))} varian ukuran · ${category ? "1 kategori" : "0 kategori"}`;
    document.getElementById("catalogPrice").textContent = productPrice
      ? `Mulai Rp${formatNumber.format(productPrice)}`
      : "Harga belum diisi";

    updateChecklist();
    updateChanges();
  }

  function clearPreviewUrl() {
    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
      previewUrl = null;
    }
  }

  function resetPhotoPreview() {
    clearPreviewUrl();
    photoName.textContent = defaultPhotoName;
    photoName.classList.remove("product-photo-message");
    photoPreview.innerHTML = defaultPhotoPreview;
    catalogPhoto.innerHTML = defaultCatalogPhoto;
  }

  function showPhotoError(message) {
    clearPreviewUrl();
    photoName.textContent = "Foto belum valid";
    photoName.classList.add("product-photo-message");
    photoPreview.innerHTML = defaultPhotoPreview;
    catalogPhoto.innerHTML = defaultCatalogPhoto;
    photoError.textContent = message;
    photoError.hidden = false;
    photoInput.setCustomValidity(message);
    updateChecklist();
  }

  function validatePhoto(file) {
    if (!file) return photoInput.required ? "Pilih foto produk terlebih dahulu." : "";

    const extension = file.name.split(".").pop().toLowerCase();
    if (
      !["jpg", "jpeg", "png"].includes(extension) ||
      (file.type && !["image/jpeg", "image/png"].includes(file.type))
    ) {
      return "Format foto tidak didukung. Pilih file JPG atau PNG.";
    }
    if (!file.size) return "File foto kosong atau tidak valid.";
    if (file.size > maxPhotoSize) return "Ukuran foto maksimal 2 MB.";
    return "";
  }

  function updatePhoto() {
    const file = photoInput.files?.[0];
    if (!file) {
      resetPhotoPreview();
      photoError.textContent = "";
      photoError.hidden = true;
      photoInput.setCustomValidity("");
      updateCatalog();
      return;
    }

    const error = validatePhoto(file);
    if (error) {
      showPhotoError(error);
      return;
    }

    clearPreviewUrl();
    photoError.textContent = "";
    photoError.hidden = true;
    photoInput.setCustomValidity("");
    photoName.textContent = file.name;
    photoName.classList.remove("product-photo-message");
    photoPreview.replaceChildren();
    previewUrl = URL.createObjectURL(file);
    const image = document.createElement("img");
    image.src = previewUrl;
    image.alt = "Pratinjau foto produk";
    photoPreview.appendChild(image);
    catalogPhoto.replaceChildren(image.cloneNode());
    updateCatalog();
  }

  photoButton.addEventListener("click", () => photoInput.click());
  photoInput.addEventListener("change", updatePhoto);
  form.addEventListener("input", updateCatalog);
  form.addEventListener("change", updateCatalog);

  picker.addEventListener("dragover", (event) => {
    event.preventDefault();
    picker.classList.add("is-dragging");
  });
  picker.addEventListener("dragleave", (event) => {
    if (!picker.contains(event.relatedTarget)) picker.classList.remove("is-dragging");
  });
  picker.addEventListener("drop", (event) => {
    event.preventDefault();
    picker.classList.remove("is-dragging");
    const file = event.dataTransfer.files[0];
    if (!file) return;

    const selection = new DataTransfer();
    selection.items.add(file);
    photoInput.files = selection.files;
    updatePhoto();
  });

  photoInput.addEventListener("invalid", () => {
    if (!photoInput.files?.length) showPhotoError("Pilih foto produk terlebih dahulu.");
  });

  form.addEventListener("submit", (event) => {
    if (submitting) {
      event.preventDefault();
      return;
    }

    const category = selectedCategory()?.value;
    const prices = validVariantPrices();
    const pillowPrice = field("harga_dasar");
    if (
      category !== "SARUNG_BANTAL_GULING" &&
      !prices.length
    ) {
      event.preventDefault();
      variantSubmitAttempted = true;
      updateChecklist();
      variantError.hidden = false;
      variantError.focus?.();
      return;
    }
    if (
      category === "SARUNG_BANTAL_GULING" &&
      (!pillowPrice.value || !isValidPrice(pillowPrice))
    ) {
      event.preventDefault();
      pillowPrice.reportValidity();
      return;
    }

    const photoValidation = validatePhoto(photoInput.files?.[0]);
    if (photoValidation) {
      event.preventDefault();
      showPhotoError(photoValidation);
      photoInput.reportValidity();
      photoButton.focus();
      return;
    }

    submitting = true;
    saveButton.disabled = true;
    saveButton.querySelector("span").textContent = "Menyimpan...";
  });

  function hasUnsavedChanges() {
    const original = new Map(originalDetails);
    return productDetails().some(([label, value]) => value !== original.get(label));
  }

  cancelLink.addEventListener("click", (event) => {
    if (hasUnsavedChanges() && !window.confirm("Perubahan belum disimpan. Yakin ingin meninggalkan halaman?")) {
      event.preventDefault();
    }
  });
  window.addEventListener("beforeunload", (event) => {
    if (!submitting && hasUnsavedChanges()) {
      event.preventDefault();
      event.returnValue = "";
    }
  });
  window.addEventListener("pagehide", clearPreviewUrl, { once: true });

  updatePhoto();
  updateCatalog();
});
