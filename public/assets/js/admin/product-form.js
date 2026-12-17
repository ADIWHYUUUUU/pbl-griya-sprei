document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("productForm");
  const photoInput = document.getElementById("gambar_produk");
  const photoButton = document.getElementById("productPhotoButton");
  const photoRemove = document.getElementById("productPhotoRemove");
  const photoView = document.getElementById("productPhotoView");
  const photoName = document.getElementById("productPhotoName");
  const photoPreview = document.getElementById("productPhotoPreview");
  const photoError = document.getElementById("productPhotoError");
  const variantError = document.getElementById("variantError");

  if (!form || !photoInput || !photoButton || !photoRemove || !photoView || !photoName || !photoPreview || !photoError) return;

  const maxPhotoSize = 2 * 1024 * 1024;
  const defaultPhotoName = photoName.textContent;
  const defaultPhotoPreview = photoPreview.innerHTML;
  const defaultPhotoUrl = photoView.getAttribute("href");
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
  let nextSizeRow = 0;

  function field(name) {
    return form.elements.namedItem(name);
  }

  function selectedCategories() {
    return [...form.querySelectorAll('[data-category-choice]:checked')];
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

  function categoryPrices(categories, prices) {
    return categories.map(({ value }) => {
      if (value === "SARUNG_BANTAL_GULING") {
        const pillowPrice = field("harga_dasar");
        return isValidPrice(pillowPrice) ? [Number(pillowPrice.value)] : [];
      }
      const matching = prices
        .filter((input) => input.closest("[data-variant-section]").dataset.variantSection === value)
        .map((input) => Number(input.value));
      return matching;
    });
  }

  function productDetails() {
    const categories = selectedCategories();
    const fabric = field("jenis_kain");
    const details = [
      ["Kategori", categories.map((input) => input.closest("label").querySelector("strong").textContent).join(", ")],
      ["Nama produk", field("nama_produk").value.trim()],
      ["Jenis kain", fabric.value ? fabric.selectedOptions[0].textContent : ""],
      ["Motif", field("motif").value.trim()],
      ["Tinggi sprei", field("tinggi_standar").disabled ? "" : field("tinggi_standar").value + " cm"],
      ["Harga per set", field("harga_dasar")?.disabled ? "" : (field("harga_dasar")?.value ?? "")],
      ["Tambahan set bantal & guling", field("tambahan_set_sarung_harga").disabled ? "" : field("tambahan_set_sarung_harga").value],
      ["Foto", photoInput.files[0]?.name ?? (hasExistingPhoto ? "Foto saat ini" : "")],
      ["Deskripsi", field("deskripsi").value.trim()],
    ];

    form.querySelectorAll(".variant-price").forEach((input) => {
      const section = input.closest("[data-variant-section]");
      const row = input.closest("tr");
      if (row.hasAttribute("data-new-size")) {
        const values = [...row.querySelectorAll("[data-size-field]")].map((field) => field.value);
        details.push([`Ukuran baru ${section.dataset.variantSection} ${row.dataset.rowNumber}`, values.join(" / ")]);
      } else {
        const size = row.querySelector("th").textContent.trim();
        details.push([`Harga ${section.dataset.variantSection} ${size}`, input.value.trim()]);
      }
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
    const categories = selectedCategories();
    const name = field("nama_produk");
    const fabric = field("jenis_kain");
    const hasPrices = categories.length > 0 && categoryPrices(categories, validVariantPrices()).every((prices) => prices.length > 0);
    const completeVariants = hasPrices && [...form.querySelectorAll("[data-variant-section] input, #tinggi_standar, #tambahan_set_sarung_harga")]
      .every((input) => input.disabled || input.validity.valid);
    const photoReady = photoInput.files.length > 0
      ? !photoInput.validationMessage
      : hasExistingPhoto;
    const checks = {
      identity: Boolean(categories.length && name.value.trim() && name.validity.valid),
      fabric: Boolean(fabric.value && fabric.validity.valid),
      variants: completeVariants,
      photo: photoReady,
    };

    form.querySelectorAll("[data-check]").forEach((item) => {
      item.classList.toggle("is-complete", checks[item.dataset.check]);
    });
    if (saveButton && form.dataset.edit !== "true") {
      saveButton.disabled = ![...form.querySelectorAll("[data-check]")].every((item) => item.classList.contains("is-complete"));
    }
    document.getElementById("productPhotoCheckLabel").textContent = photoReady
      ? "Foto produk"
      : "Foto produk belum dipilih";

    if (variantError) {
      variantError.hidden = !variantSubmitAttempted || hasPrices;
    }
  }

  function updateCatalog() {
    const categories = selectedCategories();
    const fabric = field("jenis_kain");
    const prices = categoryPrices(categories, validVariantPrices()).flat();
    const productPrice = prices.length ? Math.min(...prices) : null;
    document.getElementById("catalogFabric").textContent = fabric.value
      ? fabric.selectedOptions[0].textContent
      : "Jenis kain";
    document.getElementById("catalogName").textContent = field("nama_produk").value.trim() || "Nama produk";
    document.getElementById("catalogVariants").textContent =
      `${prices.length} varian ukuran · ${categories.length} kategori`;
    document.getElementById("catalogPrice").textContent = productPrice
      ? `Mulai Rp${formatNumber.format(productPrice)}`
      : "Harga belum diisi";

    updateChecklist();
    updateChanges();
  }

  function validateNewSizes(section) {
    const sizes = new Set([...section.querySelectorAll("[data-size-key]")].map((row) => row.dataset.sizeKey));
    const rows = section.querySelectorAll("[data-new-size]");
    rows.forEach((row) => {
      const first = row.querySelector('[data-size-field="panjang_kasur"]');
      const second = row.querySelector('[data-size-field="lebar_kasur"]');
      second.setCustomValidity("");
      if (!first.value || !second.value) return;
      const key = `${Number(first.value)}x${Number(second.value)}`;
      if (sizes.has(key)) {
        second.setCustomValidity("Ukuran kasur ini sudah ada. Gunakan baris yang tersedia.");
      }
      sizes.add(key);
    });
    section.querySelector("[data-add-size]").disabled = rows.length >= 30;
  }

  form.addEventListener("click", (event) => {
    const button = event.target.closest("[data-add-size], [data-remove-size]");
    if (!button) return;
    const section = button.closest("[data-variant-section]");
    if (button.hasAttribute("data-add-size")) {
      const row = section.querySelector("[data-size-template]").content.firstElementChild.cloneNode(true);
      row.dataset.rowNumber = ++nextSizeRow;
      row.querySelectorAll("[data-size-field]").forEach((input) => {
        input.name = `ukuran_baru[${section.dataset.variantSection}][${nextSizeRow}][${input.dataset.sizeField}]`;
      });
      section.querySelector("tbody").append(row);
      row.querySelector("input").focus();
    } else {
      button.closest("tr").remove();
    }
    validateNewSizes(section);
    if (button.hasAttribute("data-remove-size")) section.querySelector("[data-add-size]").focus();
    updateCatalog();
  });

  function clearPreviewUrl() {
    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
      previewUrl = null;
    }
  }

  function updatePhotoActions(file, isValid) {
    photoRemove.hidden = !file;
    photoButton.textContent = file || hasExistingPhoto ? "Pilih file lain" : "Pilih Foto";

    if (file && isValid && previewUrl) {
      photoView.href = previewUrl;
      photoView.hidden = false;
    } else if (hasExistingPhoto && defaultPhotoUrl) {
      photoView.href = defaultPhotoUrl;
      photoView.hidden = false;
    } else {
      photoView.removeAttribute("href");
      photoView.hidden = true;
    }
  }

  function resetPhotoPreview() {
    clearPreviewUrl();
    photoName.textContent = defaultPhotoName;
    photoName.classList.remove("product-photo-message");
    photoPreview.innerHTML = defaultPhotoPreview;
    catalogPhoto.innerHTML = defaultCatalogPhoto;
    updatePhotoActions(null, false);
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
    updatePhotoActions(photoInput.files?.[0], false);
    updateChecklist();
    updateChanges();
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
    updatePhotoActions(file, true);
    updateCatalog();
  }

  photoButton.addEventListener("click", () => photoInput.click());
  photoRemove.addEventListener("click", () => {
    photoInput.value = "";
    updatePhoto();
    photoButton.focus();
  });
  photoInput.addEventListener("change", updatePhoto);
  form.addEventListener("input", (event) => {
    if (event.target.hasAttribute("data-size-field")) {
      validateNewSizes(event.target.closest("[data-variant-section]"));
    }
    updateCatalog();
  });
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

    if (form.dataset.edit !== "true" && [...form.querySelectorAll("[data-check]")].some((item) => !item.classList.contains("is-complete"))) {
      event.preventDefault();
      updateCatalog();
      return;
    }

    const categories = selectedCategories();
    if (!categories.length || categoryPrices(categories, validVariantPrices()).some((prices) => !prices.length)) {
      event.preventDefault();
      variantSubmitAttempted = true;
      updateChecklist();
      variantError.focus();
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
