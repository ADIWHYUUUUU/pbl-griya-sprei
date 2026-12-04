function initializeOrderForm(orderForm) {
  const modeInput = document.getElementById("modeInput");
  const standardOnly = orderForm.dataset.standardOnly === "true";
  const category = orderForm.dataset.category;
  const modeButtons = [...orderForm.querySelectorAll("[data-mode]")];
  const standardSection = orderForm.querySelector(".detail-standard-section");
  const customSection = orderForm.querySelector(".detail-custom-section");
  const sizeInputs = [...orderForm.querySelectorAll('input[name="standard_size"]')];
  const dimensionInputs = [...orderForm.querySelectorAll(".detail-dimension-field input")];
  const message = document.getElementById("formMessage");
  const estimate = document.getElementById("estimatedPrice");
  const priceExplanation = document.getElementById("priceExplanation");
  const submitButton = document.getElementById("submitOrder");
  const standardPrice = Number(orderForm.dataset.standardPrice);
  const extraSetPrice = Number(orderForm.dataset.extraSetPrice);
  const quantityInput = document.getElementById("qtySpreiInput");
  const pillowInput = document.getElementById("qtyBantalInput");
  const bolsterInput = document.getElementById("qtyGulingInput");
  const quantityOutput = document.getElementById("qtySprei");
  const extraSetOutput = document.getElementById("qtySetSarung");
  const packageSummary = document.getElementById("packageSummary");
  let customDimensionValues = category === "BED_COVER"
    ? dimensionInputs.map((input) => input.value)
    : null;
  let selectedPrice = Number.isFinite(standardPrice) && standardPrice > 0
    ? standardPrice
    : null;

  function updatePackageSummary() {
    if (!packageSummary) return;

    const isCustom = modeInput.value === "custom";
    const selected = orderForm.querySelector('input[name="standard_size"]:checked');
    const extraSets = extraSetOutput ? Number(extraSetOutput.textContent.trim()) : 0;
    const quantity = Number(quantityOutput.textContent.trim());
    const setText = (id, value) => {
      const element = document.getElementById(id);
      if (element) element.textContent = value;
    };
    const formatDimensions = (values) => values.every((value) => Number(value) > 0)
      ? `${values.join(" × ")} cm`
      : "Belum diisi";

    setText("summaryMode", isCustom ? "Custom" : "Standar");
    document.getElementById("summaryMattressRow").hidden = isCustom;
    setText(
      "summaryMattressSize",
      selected
        ? `${selected.dataset.length} × ${selected.dataset.width} cm`
        : "Pilih ukuran kasur",
    );
    setText(
      "summarySpreiSize",
      isCustom
        ? formatDimensions([
            orderForm.querySelector("#length")?.value ?? "",
            orderForm.querySelector("#width")?.value ?? "",
            orderForm.querySelector("#height")?.value ?? "",
          ])
        : selected
          ? formatDimensions([
              selected.dataset.bedcoverLength,
              selected.dataset.bedcoverWidth,
            ])
          : "Pilih ukuran kasur",
    );
    setText(
      "summaryBedcoverSize",
      isCustom
        ? formatDimensions([
            orderForm.querySelector("#bedcoverLength")?.value ?? "",
            orderForm.querySelector("#bedcoverWidth")?.value ?? "",
          ])
        : selected
          ? formatDimensions([
              selected.dataset.bedcoverLength,
              selected.dataset.bedcoverWidth,
            ])
          : "Pilih ukuran kasur",
    );
    setText("summaryExtraSets", `${extraSets} set`);
    setText("summaryQuantity", `${quantity} paket`);

    const extraPriceUnavailable = category === "SPREI_BED_COVER"
      && extraSets > 0
      && extraSetPrice <= 0;
    setText(
      "summaryBasePrice",
      selectedPrice === null ? "Harga belum tersedia" : formatPrice(selectedPrice),
    );
    setText(
      "summaryExtraPrice",
      extraSets === 0
        ? "-"
        : extraSetPrice > 0
          ? `${formatPrice(extraSetPrice)} / set`
          : "Belum tersedia",
    );
    setText(
      "summaryUnitPrice",
      isCustom
        ? "Ditentukan Admin"
        : selectedPrice === null
          ? "Harga belum tersedia"
          : extraPriceUnavailable
            ? "Menunggu harga tambahan"
            : formatPrice(selectedPrice + (extraSets * extraSetPrice)),
    );
  }

  function showMessage(text) {
    message.textContent = text;
    message.hidden = false;
  }

  function formatPrice(value) {
    return `Rp ${new Intl.NumberFormat("id-ID", {
      maximumFractionDigits: 0,
    }).format(value)}`;
  }

  function updateEstimate() {
    const quantity = Number(quantityOutput.textContent.trim());
    const extraSets = extraSetOutput ? Number(extraSetOutput.textContent.trim()) : 0;
    const isCustom = modeInput.value === "custom";
    const additionalPrice = extraSetOutput ? extraSets * extraSetPrice : 0;
    const extraPriceUnavailable = category === "SPREI_BED_COVER"
      && extraSets > 0
      && extraSetPrice <= 0;

    if (isCustom) {
      estimate.textContent = "Ditentukan Admin";
      priceExplanation.textContent = "Harga ukuran custom ditentukan Admin setelah ukuran Anda diverifikasi. Belum termasuk ongkir.";
    } else if (selectedPrice === null || !Number.isFinite(selectedPrice)) {
      estimate.textContent = "Harga belum tersedia";
      priceExplanation.textContent = "Hubungi Admin untuk memastikan harga produk.";
    } else if (extraPriceUnavailable) {
      estimate.textContent = "Harga tambahan belum tersedia";
      priceExplanation.textContent = "Harga paket tersedia, tetapi harga set sarung tambahan belum ditentukan Admin.";
    } else {
      estimate.textContent = formatPrice((selectedPrice + additionalPrice) * quantity);
      priceExplanation.textContent = category === "BED_COVER"
        ? "Estimasi harga, belum termasuk ongkir."
        : extraSets > 0 && extraSetPrice > 0
          ? `Termasuk tambahan ${extraSets} set sarung per produk; belum termasuk ongkir.`
          : "Estimasi harga, belum termasuk ongkir.";
    }

    submitButton.disabled = !isCustom && selectedPrice === null;
    updatePackageSummary();
  }

  function updateStepper(stepper) {
    const output = stepper.querySelector("output");
    const value = Number(output.textContent.trim());
    const minimum = Number(stepper.dataset.min);
    const maximum = Number(stepper.dataset.max);

    stepper.querySelectorAll("[data-step]").forEach((button) => {
      const nextValue = value + Number(button.dataset.step);
      button.disabled = nextValue < minimum || nextValue > maximum;
    });

    if (output === quantityOutput) {
      quantityInput.value = String(value);
    } else if (output === extraSetOutput) {
      pillowInput.value = String(value);
      bolsterInput.value = String(value);
    }
  }

  function updateSelectedSize() {
    const selected = orderForm.querySelector('input[name="standard_size"]:checked');
    if (!selected) {
      selectedPrice = null;
      updateEstimate();
      return;
    }

    const length = orderForm.querySelector("#length");
    const width = orderForm.querySelector("#width");
    if (length) length.value = selected.dataset.length;
    if (width) width.value = selected.dataset.width;
    const bedcoverLength = orderForm.querySelector("#bedcoverLength");
    const bedcoverWidth = orderForm.querySelector("#bedcoverWidth");
    if (bedcoverLength) {
      bedcoverLength.value = Number(selected.dataset.bedcoverLength) > 0
        ? selected.dataset.bedcoverLength
        : "";
    }
    if (bedcoverWidth) {
      bedcoverWidth.value = Number(selected.dataset.bedcoverWidth) > 0
        ? selected.dataset.bedcoverWidth
        : "";
    }
    selectedPrice = Number(selected.dataset.price);
    updateEstimate();
  }

  function setMode(mode) {
    if (standardOnly) mode = "standard";
    if (modeInput.value === "custom" && mode === "standard") {
      customDimensionValues = dimensionInputs.map((input) => input.value);
    }

    modeInput.value = mode;
    const isStandard = mode === "standard";
    orderForm.classList.toggle("is-standard", isStandard);
    if (standardSection) standardSection.hidden = !isStandard;
    if (customSection) customSection.hidden = isStandard;

    modeButtons.forEach((button) => {
      const selected = button.dataset.mode === mode;
      button.classList.toggle("is-active", selected);
      button.setAttribute("aria-selected", String(selected));
    });

    if (category === "BED_COVER") {
      sizeInputs.forEach((input) => {
        input.disabled = !isStandard || !input.dataset.price;
      });
    }

    dimensionInputs.forEach((input) => {
      input.readOnly = isStandard;
      input.closest(".detail-dimension-field")?.classList.remove("has-error");
    });

    if (isStandard && standardOnly) {
      selectedPrice = Number.isFinite(standardPrice) && standardPrice > 0
        ? standardPrice
        : null;
    } else if (isStandard) {
      updateSelectedSize();
    } else {
      if (customDimensionValues !== null) {
        dimensionInputs.forEach((input, index) => {
          input.value = customDimensionValues[index] ?? "";
        });
      } else if (category === "BED_COVER") {
        dimensionInputs.forEach((input, index) => {
          input.value = customDimensionValues[index] ?? "";
        });
      }
      selectedPrice = null;
      updateEstimate();
    }

    const quantityStepper = quantityOutput.closest("[data-stepper]");
    if (Number(quantityOutput.textContent.trim()) > Number(quantityStepper.dataset.max)) {
      quantityOutput.textContent = quantityStepper.dataset.max;
    }
    updateStepper(quantityStepper);
    updateEstimate();
  }

  orderForm.querySelectorAll("[data-stepper]").forEach((stepper) => {
    stepper.addEventListener("click", (event) => {
      const button = event.target.closest("[data-step]");
      if (!button || button.disabled) return;

      const output = stepper.querySelector("output");
      const minimum = Number(stepper.dataset.min);
      const maximum = Number(stepper.dataset.max);
      const nextValue = Number(output.textContent.trim()) + Number(button.dataset.step);
      output.textContent = String(Math.max(minimum, Math.min(maximum, nextValue)));
      updateStepper(stepper);
      updateEstimate();
    });
    updateStepper(stepper);
  });

  modeButtons.forEach((button) => {
    button.addEventListener("click", () => setMode(button.dataset.mode));
  });

  sizeInputs.forEach((input) => {
    input.addEventListener("change", updateSelectedSize);
  });

  dimensionInputs.forEach((input) => {
    input.addEventListener("input", () => {
      input.closest(".detail-dimension-field")?.classList.remove("has-error");
      updatePackageSummary();
    });
  });

  orderForm.addEventListener("submit", (event) => {
    if (orderForm.getAttribute("aria-busy") === "true") {
      event.preventDefault();
      return;
    }

    message.hidden = true;
    message.textContent = "";

    if (modeInput.value === "standard" && !standardOnly && !orderForm.querySelector('input[name="standard_size"]:checked')) {
      showMessage("Pilih ukuran standar yang tersedia atau gunakan ukuran custom.");
      event.preventDefault();
      return;
    }

    if (modeInput.value === "custom") {
      const invalidDimension = dimensionInputs.find((input) => {
        const value = Number(input.value);
        return !input.checkValidity() || !Number.isInteger(value) || value < 1 || value > 1000;
      });

      if (invalidDimension) {
        invalidDimension.closest(".detail-dimension-field")?.classList.add("has-error");
        showMessage("Isi ukuran dengan bilangan bulat antara 1 dan 1000 cm.");
        invalidDimension.focus();
        event.preventDefault();
        return;
      }
    }

    const quantity = Number(quantityInput.value);
    if (
      !Number.isInteger(quantity)
      || quantity < 1
      || quantity > 50
    ) {
      showMessage("Jumlah produk harus antara 1 dan 50.");
      event.preventDefault();
      return;
    }

    if (extraSetOutput) {
      const extraSets = Number(extraSetOutput.textContent.trim());
      if (!Number.isInteger(extraSets) || extraSets < 0 || extraSets > 20) {
        showMessage("Jumlah tambahan set sarung tidak valid.");
        event.preventDefault();
      }
    }
  });

  setMode(modeInput.value);
}

const initialOrderForm = document.getElementById("orderForm");
if (initialOrderForm) {
  const categoryForms = new Map();
  const initialMarkup = Promise.resolve(initialOrderForm.outerHTML);
  const initialCategory = initialOrderForm.querySelector(".detail-category-card[aria-current='page']");
  categoryForms.set(window.location.href, initialMarkup);
  if (initialCategory) categoryForms.set(initialCategory.href, initialMarkup);
  initializeOrderForm(initialOrderForm);
  let categoryRequest = 0;

  function getCategoryForm(url) {
    if (!categoryForms.has(url)) {
      const requestUrl = new URL(url);
      requestUrl.searchParams.set("fragment", "order-form");
      const request = fetch(requestUrl)
        .then((response) => {
          if (!response.ok) throw new Error("Category request failed");
          return response.text();
        })
        .catch((error) => {
          categoryForms.delete(url);
          throw error;
        });
      categoryForms.set(url, request);
    }
    return categoryForms.get(url);
  }

  async function changeCategory(url) {
    const request = ++categoryRequest;

    const form = document.getElementById("orderForm");
    const message = form.querySelector("#formMessage");
    form.setAttribute("aria-busy", "true");
    message.hidden = true;

    try {
      const html = await getCategoryForm(url);
      if (request !== categoryRequest) return;

      const page = new DOMParser().parseFromString(html, "text/html");
      const nextForm = page.getElementById("orderForm");
      if (!nextForm) {
        categoryForms.delete(url);
        throw new Error("Category form is unavailable");
      }

      form.replaceWith(nextForm);
      initializeOrderForm(nextForm);
      window.history.replaceState(window.history.state, "", url);
      nextForm.querySelector(".detail-category-card[aria-current='page']")?.focus({ preventScroll: true });
    } catch (error) {
      if (request !== categoryRequest) return;
      message.textContent = "Kategori gagal dimuat. Coba pilih lagi.";
      message.hidden = false;
    } finally {
      if (request === categoryRequest) {
        form.removeAttribute("aria-busy");
      }
    }
  }

  document.addEventListener("click", (event) => {
    const link = event.target.closest("#orderForm .detail-category-card");
    if (!link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    if (link.getAttribute("aria-current") === "page") return;
    changeCategory(link.href);
  });

  const prefetchCategories = () => {
    initialOrderForm.querySelectorAll(".detail-category-card").forEach((link) => {
      getCategoryForm(link.href).catch(() => {});
    });
  };
  if ("requestIdleCallback" in window) {
    window.requestIdleCallback(prefetchCategories, { timeout: 500 });
  } else {
    window.setTimeout(prefetchCategories, 0);
  }
}
