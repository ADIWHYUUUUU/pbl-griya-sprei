document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("productForm");
  if (!form) return;

  const heightField = document.getElementById("tinggi_standar_field");
  const heightInput = document.getElementById("tinggi_standar");
  const extraSetField = form.querySelector("[data-extra-set]");
  const extraSetInput = document.getElementById("tambahan_set_sarung_harga");
  const packageNote = form.querySelector("[data-package-note]");
  const pillowPrice = document.getElementById("harga_dasar_pillow");

  function updateCategory() {
    const categories = new Set([...form.querySelectorAll('[data-category-choice]:checked')]
      .map((input) => input.value));

    form.querySelectorAll("[data-variant-section]").forEach((section) => {
      const active = categories.has(section.dataset.variantSection);
      section.hidden = !active;
      section.querySelectorAll("input").forEach((input) => {
        input.disabled = !active;
      });
    });

    const isPillow = categories.has("SARUNG_BANTAL_GULING");
    const showsHeight = categories.has("SPREI");
    heightField.hidden = !showsHeight;
    heightInput.disabled = !showsHeight;
    heightInput.required = showsHeight;
    pillowPrice.disabled = !isPillow;
    pillowPrice.required = isPillow;

    const showsExtraSet = categories.has("SPREI") || categories.has("SPREI_BED_COVER");
    extraSetField.hidden = !showsExtraSet;
    extraSetInput.disabled = !showsExtraSet;
    packageNote.hidden = !categories.has("SPREI_BED_COVER");
  }

  form.querySelectorAll('[data-category-choice]').forEach((input) => {
    input.addEventListener("change", updateCategory);
  });
  updateCategory();
});
