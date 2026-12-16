// =====================================================
// SCRIPT HALAMAN KERANJANG - GRIYA SPREI
// =====================================================

function formatRupiah(value) {
  return "Rp " + Math.round(value).toLocaleString("id-ID");
}

document.querySelectorAll("[data-edit-cart-open]").forEach(function (trigger) {
  var dialog = trigger.nextElementSibling;
  if (!(dialog instanceof HTMLDialogElement)) return;

  var editForm = dialog.querySelector(".edit-cart__form");
  var modeInput = editForm.querySelector('input[name="mode"]');
  var modeButtons = editForm.querySelectorAll("[data-edit-mode]");
  var standardSection = editForm.querySelector("[data-edit-standard]");
  var customSection = editForm.querySelector("[data-edit-custom]");
  var sizeRadios = editForm.querySelectorAll('input[name="standard_size"]');
  var setInput = editForm.querySelector('input[name="qtySet"]');
  var priceOutput = editForm.querySelector("[data-edit-price]");
  var isStandardOnly = editForm.dataset.standardOnly === "true";
  var basePrice = Number(editForm.dataset.basePrice || 0);
  var extraSetPrice = Number(editForm.dataset.extraSetPrice || 0);
  var initialState = new FormData(editForm);

  function selectedSizePrice() {
    var checked = editForm.querySelector('input[name="standard_size"]:checked');
    return checked ? Number(checked.dataset.price || 0) : 0;
  }

  function updatePrice() {
    if (!priceOutput) return;
    if (!isStandardOnly && modeInput.value === "custom") {
      priceOutput.textContent = "Ditentukan Admin";
      return;
    }
    var unit = isStandardOnly ? basePrice : selectedSizePrice();
    if (unit <= 0) {
      priceOutput.textContent = "Harga belum tersedia";
      return;
    }
    var sets = setInput ? Math.max(0, Number(setInput.value) || 0) : 0;
    priceOutput.textContent = formatRupiah(unit + sets * extraSetPrice);
  }

  // Bagian yang tersembunyi dinonaktifkan supaya isinya tidak ikut terkirim dan tidak memicu validasi.
  function toggleSection(section, isVisible) {
    if (!section) return;
    section.hidden = !isVisible;
    section.querySelectorAll("input").forEach(function (input) {
      input.disabled = !isVisible;
    });
  }

  function setEditMode(mode) {
    if (isStandardOnly) mode = "standard";
    modeInput.value = mode;
    modeButtons.forEach(function (modeButton) {
      var isSelected = modeButton.dataset.editMode === mode;
      modeButton.classList.toggle("is-active", isSelected);
      modeButton.setAttribute("aria-pressed", String(isSelected));
    });
    toggleSection(standardSection, mode === "standard");
    toggleSection(customSection, mode === "custom");
    updatePrice();
  }

  modeButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      setEditMode(button.dataset.editMode);
    });
  });

  sizeRadios.forEach(function (radio) {
    radio.addEventListener("change", updatePrice);
  });
  if (setInput) setInput.addEventListener("input", updatePrice);

  dialog.querySelectorAll("[data-quantity-step]").forEach(function (button) {
    button.addEventListener("click", function () {
      var input = button.parentElement.querySelector("input");
      var minimum = Number(input.min);
      var maximum = Number(input.max);
      var nextValue = Number(input.value) + Number(button.dataset.quantityStep);
      input.value = String(Math.max(minimum, Math.min(maximum, nextValue)));
      updatePrice();
    });
  });

  // Batal = kembalikan isi modal ke kondisi item di keranjang.
  function resetForm() {
    editForm.reset();
    setEditMode(initialState.get("mode") || "standard");
  }

  trigger.addEventListener("click", function () {
    resetForm();
    dialog.showModal();
  });

  dialog.querySelectorAll("[data-edit-cart-close]").forEach(function (button) {
    button.addEventListener("click", function () {
      dialog.close();
    });
  });

  dialog.addEventListener("click", function (event) {
    if (event.target === dialog) dialog.close();
  });

  setEditMode(modeInput.value);
});

// =====================================================
// BAGIAN KERANJANG KOSONG (dulu keranjangKosong.js)
// Hanya jalan kalau kotak keranjang kosong ada di halaman.
// =====================================================

// ---------- A. Animasi muncul ----------
// Setelah halaman selesai dimuat,
// tambahkan class "muncul" supaya kotak tampil pelan-pelan.
window.addEventListener("load", function () {
  var kotak = document.getElementById("kotakKosong");
  if (kotak) {
    kotak.classList.add("muncul");
  }
});

// ---------- B. Ikon keranjang bergoyang kecil saat diarahkan mouse ----------
var ikon = document.querySelector(".ikon-kosong");

if (ikon) {
  ikon.style.transition = "transform 0.3s ease";

  ikon.addEventListener("mouseenter", function () {
    ikon.style.transform = "rotate(-8deg) scale(1.05)";
  });

  ikon.addEventListener("mouseleave", function () {
    ikon.style.transform = "";
  });
}

// ---------- C. Tombol "Jelajahi Katalog" memberi tanda sedang memuat ----------
var tombolKatalog = document.querySelector(".kosong-besar .tombol");
var teksAsli = tombolKatalog ? tombolKatalog.innerHTML : "";

if (tombolKatalog) {
  tombolKatalog.addEventListener("click", function () {
    tombolKatalog.textContent = "Membuka katalog...";
    tombolKatalog.style.opacity = "0.7";
    tombolKatalog.style.pointerEvents = "none"; // cegah klik dua kali
  });
}

// ---------- D. Kembali lewat tombol Back browser -> tombol normal lagi ----------
window.addEventListener("pageshow", function () {
  if (tombolKatalog) {
    tombolKatalog.innerHTML = teksAsli;
    tombolKatalog.style.opacity = "";
    tombolKatalog.style.pointerEvents = "";
  }
});

var cartSelectionRoot = document.querySelector("[data-cart-selectable-ids]");

if (cartSelectionRoot) {
  var selectableCartIds = JSON.parse(cartSelectionRoot.dataset.cartSelectableIds || "[]");
  var selectableCartIdSet = new Set(selectableCartIds);
  var selectionStorageKey = "griya-sprei-cart-selection";
  var selectedCartIds = new Set();
  try {
    var storedCartIds = JSON.parse(window.sessionStorage.getItem(selectionStorageKey) || "[]");
    if (!Array.isArray(storedCartIds)) {
      throw new TypeError("Pilihan keranjang tersimpan tidak valid.");
    }
    selectedCartIds = new Set(
      storedCartIds.filter(function (itemId) {
        return selectableCartIdSet.has(itemId);
      })
    );
  } catch (error) {
    console.error("[cart] Gagal membaca pilihan keranjang tersimpan.", error);
  }
  var selectAllButton = document.getElementById("cartSelectAll");
  var selectAllLabel = selectAllButton ? selectAllButton.querySelector("[data-select-all-label]") : null;
  var selectionCount = document.getElementById("cartSelectionCount");
  var summaryCount = document.getElementById("summarySelectedCount");
  var checkoutCount = document.getElementById("checkoutSelectedCount");
  var checkoutButton = document.getElementById("checkoutSelectedButton");
  var selectedItemsContainer = document.getElementById("selectedCartItems");
  var checkoutSelectionForm = document.getElementById("checkoutSelectionForm");

  function isAllSelected() {
    return (
      selectableCartIds.length > 0 &&
      selectableCartIds.every(function (itemId) {
        return selectedCartIds.has(itemId);
      })
    );
  }

  function updateCartSelection() {
    cartSelectionRoot.querySelectorAll(".cart-item-checkbox").forEach(function (checkbox) {
      checkbox.checked = selectedCartIds.has(checkbox.value);
    });

    if (selectAllButton) {
      var allSelected = isAllSelected();
      selectAllButton.setAttribute("aria-pressed", String(allSelected));
      selectAllButton.classList.toggle("is-active", allSelected);
      if (selectAllLabel) {
        selectAllLabel.textContent = allSelected ? "Batalkan Semua" : "Pilih Semua";
      }
    }

    if (selectionCount) {
      selectionCount.textContent = selectedCartIds.size + " produk dipilih";
    }
    if (summaryCount) {
      summaryCount.textContent = String(selectedCartIds.size);
    }
    if (checkoutCount) {
      checkoutCount.textContent = String(selectedCartIds.size);
    }
    if (checkoutButton) {
      checkoutButton.disabled = selectedCartIds.size === 0;
    }
    if (selectedItemsContainer) {
      selectedItemsContainer.replaceChildren();
      selectedCartIds.forEach(function (itemId) {
        var input = document.createElement("input");
        input.type = "hidden";
        input.name = "item_ids[]";
        input.value = itemId;
        selectedItemsContainer.appendChild(input);
      });
    }

    try {
      window.sessionStorage.setItem(selectionStorageKey, JSON.stringify(Array.from(selectedCartIds)));
    } catch (error) {
      console.error("[cart] Gagal menyimpan pilihan keranjang.", error);
    }
  }

  function syncSelectionFromCheckboxes(event) {
    var checkbox = event.target;
    if (!(checkbox instanceof HTMLInputElement) || !checkbox.classList.contains("cart-item-checkbox")) {
      return;
    }
    readSelectedCheckboxes();
    updateCartSelection();
  }

  function readSelectedCheckboxes() {
    selectedCartIds.clear();
    cartSelectionRoot.querySelectorAll(".cart-item-checkbox").forEach(function (itemCheckbox) {
      if (itemCheckbox.checked && !itemCheckbox.disabled) {
        selectedCartIds.add(itemCheckbox.value);
      }
    });
  }

  cartSelectionRoot.addEventListener("click", syncSelectionFromCheckboxes, true);
  cartSelectionRoot.addEventListener("change", syncSelectionFromCheckboxes, true);
  window.addEventListener("pageshow", function () {
    readSelectedCheckboxes();
    updateCartSelection();
  });

  if (selectAllButton) {
    selectAllButton.addEventListener("click", function () {
      var selectAll = !isAllSelected();
      selectableCartIds.forEach(function (itemId) {
        if (selectAll) {
          selectedCartIds.add(itemId);
        } else {
          selectedCartIds.delete(itemId);
        }
      });
      updateCartSelection();
    });
  }

  if (checkoutSelectionForm) {
    checkoutSelectionForm.addEventListener("submit", function (event) {
      if (selectedCartIds.size === 0) {
        event.preventDefault();
        return;
      }
      try {
        window.sessionStorage.removeItem(selectionStorageKey);
      } catch (error) {
        console.error("[cart] Gagal menghapus pilihan keranjang tersimpan.", error);
      }
    });
  }

  updateCartSelection();
}

// Notifikasi (toast) hilang otomatis setelah beberapa detik
var cartToast = document.querySelector(".cart-toast");

if (cartToast) {
  setTimeout(function () {
    cartToast.classList.add("is-hidden");
  }, 4000);
}
