document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("productForm");
  if (!form) return;

  const heightField = document.getElementById("tinggi_standar_field");
  const heightInput = document.getElementById("tinggi_standar");
  const extraSetField = form.querySelector("[data-extra-set]");
  const extraSetInput = document.getElementById("tambahan_set_sarung_harga");
  const packageNote = form.querySelector("[data-package-note]");
  const pillowPrice = document.getElementById("harga_dasar_pillow");
  const pillowSection = form.querySelector('[data-variant-section="SARUNG_BANTAL_GULING"]');

  function updateCategory() {
    const category = form.querySelector('input[name="kategori_produk"]:checked')?.value;
    if (!category) return;

    form.querySelectorAll("[data-variant-section]").forEach((section) => {
      const active = section.dataset.variantSection === category;
      section.hidden = !active;
      section.querySelectorAll("input").forEach((input) => {
        input.disabled = !active;
      });
    });

    const isPillow = category === "SARUNG_BANTAL_GULING";
    const showsHeight = category === "SPREI";
    heightField.hidden = !showsHeight;
    heightInput.disabled = !showsHeight;
    heightInput.required = showsHeight;
    pillowPrice.disabled = !isPillow;
    pillowPrice.required = isPillow;

    const showsExtraSet = category === "SPREI" || category === "SPREI_BED_COVER";
    extraSetField.hidden = !showsExtraSet;
    extraSetInput.disabled = !showsExtraSet;
    packageNote.hidden = category !== "SPREI_BED_COVER";
  }

  form.querySelectorAll('input[name="kategori_produk"]').forEach((input) => {
    input.addEventListener("change", updateCategory);
  });
  updateCategory();
});
