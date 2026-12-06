const productGrid = document.getElementById("productGrid");
const pagination = document.getElementById("pagination");
const searchInput = document.getElementById("searchInput");
const categoryFilters = document.getElementById("categoryFilters");
const fabricChips = document.getElementById("fabricChips");
const priceSort = document.getElementById("priceSort");
const catalogSummary = document.getElementById("catalogSummary");
const resetFilters = document.getElementById("resetFilters");
const products = Array.isArray(window.catalogProducts) ? window.catalogProducts : [];
const pageSize = 8;
const currency = new Intl.NumberFormat("id-ID", {
  style: "currency",
  currency: "IDR",
  maximumFractionDigits: 0,
});

const escapeHtml = (value) =>
  String(value ?? "").replace(/[&<>"']/g, (character) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;",
  })[character]);

const availableCategories = ["all", "sprei", "bedcover", "paket", "sarung"];
let activeCategory = availableCategories.includes(window.catalogCategory)
  ? window.catalogCategory
  : "all";
let activeFabric = "all";
let currentPage = 1;

function getFabricCategories(fabric) {
  const categoryKeys = new Set(
    products
      .filter((product) => product.fabric === fabric)
      .map((product) => product.category)
      .filter((category) => availableCategories.includes(category)),
  );

  return [
    { key: "sprei", label: "Sprei" },
    { key: "bedcover", label: "Bedcover" },
    { key: "sarung", label: "Sarung B&G" },
    { key: "paket", label: "Set" },
  ].filter((category) => categoryKeys.has(category.key));
}

function setActiveFabric(fabric) {
  const selectedFabric = ["all", "TENCEL", "KATUN_JEPANG", "KATUN_LOKAL", "MICROTENCEL", "MICROTEX"].includes(fabric)
    ? fabric
    : "all";
  activeFabric = selectedFabric;

  fabricChips.querySelectorAll("[data-fabric]").forEach((button) => {
    const isActive = button.dataset.fabric === selectedFabric;
    button.classList.toggle("fabric-chip--active", isActive);
    button.setAttribute("aria-pressed", String(isActive));
  });

  currentPage = 1;
  renderProducts();
}

function setActiveCategory(category, updateHistory = false) {
  activeCategory = availableCategories.includes(category)
    ? category
    : "all";
  currentPage = 1;
  categoryFilters.querySelectorAll("[data-category]").forEach((button) => {
    const isActive = button.dataset.category === activeCategory;
    button.classList.toggle("category-chip--active", isActive);
    button.setAttribute("aria-pressed", String(isActive));
  });

  if (updateHistory) {
    const url = new URL(window.location.href);
    if (activeCategory === "all") {
      url.searchParams.delete("category");
    } else {
      url.searchParams.set("category", activeCategory);
    }
    window.history.pushState({ category: activeCategory }, "", url);
  }

  renderProducts();
}

function getFilteredProducts() {
  const query = searchInput.value.trim().toLocaleLowerCase("id-ID");
  const productsByGroup = new Map();
  products.forEach((product) => {
    const searchableText = [product.name, product.type, product.fabricLabel, product.desc, product.size, ...product.coverSizes]
      .join(" ")
      .toLocaleLowerCase("id-ID");
    const matches =
      (activeCategory === "all" || product.category === activeCategory) &&
      (activeFabric === "all" || product.fabric === activeFabric) &&
      searchableText.includes(query);
    if (!matches) return;

    const current = productsByGroup.get(product.id);
    if (!current || Number(product.price) < Number(current.price)) {
      productsByGroup.set(product.id, product);
    }
  });
  const matchingProducts = [...productsByGroup.values()];

  if (priceSort.value === "price-low") {
    return matchingProducts.sort((first, second) => Number(first.price) - Number(second.price));
  }
  if (priceSort.value === "price-high") {
    return matchingProducts.sort((first, second) => Number(second.price) - Number(first.price));
  }
  return matchingProducts;
}

function renderProducts() {
  const filteredProducts = getFilteredProducts();
  const pageCount = Math.max(1, Math.ceil(filteredProducts.length / pageSize));
  currentPage = Math.min(currentPage, pageCount);
  const pageProducts = filteredProducts.slice(
    (currentPage - 1) * pageSize,
    currentPage * pageSize,
  );
  catalogSummary.innerHTML = `Menampilkan <strong>${pageProducts.length} produk</strong> · Halaman ${currentPage} dari ${pageCount}`;

  if (filteredProducts.length === 0) {
    productGrid.innerHTML = '<p class="empty">Produk tidak ditemukan.</p>';
  } else {
    productGrid.innerHTML = pageProducts
      .map((product) => {
        const fabricCategories = getFabricCategories(product.fabric);
        const categoryChips = fabricCategories.length
          ? `<div class="card__categories" aria-label="Kategori tersedia untuk ${escapeHtml(product.fabricLabel || "jenis kain ini")}">
              ${fabricCategories
                .map(
                  (category) =>
                    `<button class="card__category" type="button" data-category="${category.key}">${category.label}</button>`,
                )
                .join("")}
            </div>`
          : "";
        const imageUrl = product.image
          ? `<img src="${escapeHtml(product.image)}" alt="${escapeHtml(product.name)}" loading="lazy">`
          : "";
        return `
          <article class="card" id="product-${Number(product.id) || 0}">
            <div class="card__image">
              ${imageUrl}
            </div>
            <div class="card__body">
              <h2 class="card__title">${escapeHtml(product.name)}</h2>
              <p class="card__fabric">Jenis kain: ${escapeHtml(product.fabricLabel || "Belum diatur")}</p>
              ${categoryChips}
              <p class="card__desc">${escapeHtml(product.desc)}</p>
              <div class="card__footer">
                <div class="card__price-group">
                  <span class="card__label">Harga Mulai</span>
                  <span class="card__price">${currency.format(Number(product.price) || 0)}</span>
                </div>
                <a
                  class="card__detail-button"
                  href="/?page=customer-detail&id=${Number(product.id) || 0}&amp;jenis=${encodeURIComponent(product.categoryCode)}"
                  aria-label="Lihat detail ${escapeHtml(product.name)}"
                ><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></a>
              </div>
            </div>
          </article>`;
      })
      .join("");

    productGrid.querySelectorAll(".card__image img").forEach((image) => {
      const imageContainer = image.parentElement;
      image.addEventListener(
        "load",
        () => imageContainer.classList.add("card__image--loaded"),
        { once: true },
      );
      image.addEventListener("error", () => image.remove(), { once: true });

      if (image.complete) {
        if (image.naturalWidth > 0) {
          imageContainer.classList.add("card__image--loaded");
        } else {
          image.remove();
        }
      }
    });
  }

  const previousDisabled = currentPage === 1 ? " disabled" : "";
  const nextDisabled = currentPage === pageCount ? " disabled" : "";
  const pageButtons = Array.from({ length: pageCount }, (_, index) => {
    const page = index + 1;
    const activeClass = page === currentPage ? " page-btn--active" : "";
    const current = page === currentPage ? ' aria-current="page"' : "";
    return `<button type="button" class="page-btn${activeClass}" data-page="${page}"${current}>${page}</button>`;
  }).join("");

  pagination.innerHTML = `
    <button type="button" class="page-btn" data-page="${currentPage - 1}" aria-label="Halaman sebelumnya"${previousDisabled}>
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path d="m15 18-6-6 6-6"/>
      </svg>
    </button>
    ${pageButtons}
    <button type="button" class="page-btn" data-page="${currentPage + 1}" aria-label="Halaman berikutnya"${nextDisabled}>
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path d="m9 18 6-6-6-6"/>
      </svg>
    </button>`;
}

categoryFilters.addEventListener("click", (event) => {
  const button = event.target.closest("[data-category]");
  if (!button) return;
  setActiveCategory(button.dataset.category, true);
});

productGrid.addEventListener("click", (event) => {
  const button = event.target.closest(".card__category");
  if (!button) return;
  setActiveCategory(button.dataset.category, true);
});

window.addEventListener("popstate", () => {
  const category = new URL(window.location.href).searchParams.get("category");
  setActiveCategory(category || "all");
});

searchInput.addEventListener("input", () => {
  currentPage = 1;
  renderProducts();
});

fabricChips.addEventListener("click", (event) => {
  const button = event.target.closest("[data-fabric]");
  if (!button) return;
  setActiveFabric(button.dataset.fabric);
});

priceSort.addEventListener("change", () => {
  currentPage = 1;
  renderProducts();
});

resetFilters.addEventListener("click", () => {
  searchInput.value = "";
  priceSort.value = "default";
  setActiveFabric("all");
  setActiveCategory("all", true);
});

pagination.addEventListener("click", (event) => {
  const button = event.target.closest("[data-page]");
  if (!button) return;
  currentPage = Number(button.dataset.page) || 1;
  renderProducts();
});

setActiveCategory(activeCategory);
