document.addEventListener("DOMContentLoaded", function () {
  const categoryInputs = document.querySelectorAll("input[name='kategori_produk'][type='radio']");
  const heightField = document.getElementById("tinggi_standar_field");
  const heightInput = document.getElementById("tinggi_standar");
  const sizeGrid = document.getElementById("generalProductSizes");
  const coverSizes = document.getElementById("coverProductSizes");

  if (!categoryInputs.length || !heightField || !heightInput) return;

  function updateHeightField() {
    const categoryInput = document.querySelector("input[name='kategori_produk']:checked");
    const category = categoryInput?.value;
    const hideHeight = category !== "SPREI";
    const isPillowBolster = category === "SARUNG_BANTAL_GULING";
    heightField.hidden = hideHeight;
    heightInput.required = !hideHeight;
    heightInput.disabled = hideHeight;

    sizeGrid.hidden = isPillowBolster;
    sizeGrid.classList.toggle("without-height", hideHeight);
    sizeGrid.querySelectorAll('input:not(#tinggi_standar)').forEach((input) => {
      input.required = !isPillowBolster;
      input.disabled = isPillowBolster;
    });
    coverSizes.hidden = !isPillowBolster;
    coverSizes.querySelectorAll("input").forEach((input) => {
      input.required = isPillowBolster;
      input.disabled = !isPillowBolster;
    });
  }

  categoryInputs.forEach((input) => input.addEventListener("change", updateHeightField));
  updateHeightField();
});
