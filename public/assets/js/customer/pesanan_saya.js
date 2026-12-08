(function () {
  var pagination = document.getElementById("paginationPesanan");
  var orderCards = Array.from(document.querySelectorAll("[data-pesanan-card]"));
  var filters = Array.from(document.querySelectorAll("[data-status-filter]"));
  var statusInput = document.getElementById("statusPesanan");
  var emptyState = document.getElementById("pesananKosong");
  var emptyMessage = document.getElementById("pesananKosongMessage");
  var resetFilter = document.getElementById("resetStatusPesanan");
  var startShopping = document.getElementById("mulaiBelanja");
  var hasSearch = Boolean(document.getElementById("cariPesanan").defaultValue);
  var matchingCards = [];
  var pageSize = 5;
  var currentPage = 1;

  if (!pagination) return;

  function renderPagination() {
    var pageCount = Math.ceil(matchingCards.length / pageSize);
    var start = (currentPage - 1) * pageSize;
    var visibleCards = new Set(matchingCards.slice(start, start + pageSize));
    orderCards.forEach(function (card) {
      card.hidden = !visibleCards.has(card);
    });

    pagination.hidden = pageCount <= 1;
    if (pagination.hidden) {
      pagination.innerHTML = "";
      return;
    }

    var previousDisabled = currentPage === 1 ? " disabled" : "";
    var nextDisabled = currentPage === pageCount ? " disabled" : "";
    var pageButtons = Array.from({ length: pageCount }, function (_, index) {
      var page = index + 1;
      var activeClass = page === currentPage ? " page-btn--active" : "";
      var current = page === currentPage ? ' aria-current="page"' : "";
      return '<button type="button" class="page-btn' + activeClass + '" data-page="' + page + '"' + current + '>' + page + "</button>";
    }).join("");

    pagination.innerHTML =
      '<button type="button" class="page-btn" data-page="' + (currentPage - 1) + '" aria-label="Halaman sebelumnya"' + previousDisabled + '>' +
      '<svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>' +
      "</button>" + pageButtons +
      '<button type="button" class="page-btn" data-page="' + (currentPage + 1) + '" aria-label="Halaman berikutnya"' + nextDisabled + '>' +
      '<svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>' +
      "</button>";
  }

  pagination.addEventListener("click", function (event) {
    var button = event.target.closest("[data-page]");
    if (!button || button.disabled) return;
    currentPage = Number(button.dataset.page) || 1;
    renderPagination();
  });

  function applyFilter(status) {
    filters.forEach(function (filter) {
      if (filter.dataset.statusFilter === status) {
        filter.setAttribute("aria-current", "page");
      } else {
        filter.removeAttribute("aria-current");
      }
    });

    statusInput.value = status;
    statusInput.disabled = status === "";
    matchingCards = orderCards.filter(function (card) {
      return status === "" || card.dataset.pesananCard === status;
    });
    currentPage = 1;

    var hasFilters = hasSearch || status !== "";
    emptyState.hidden = matchingCards.length > 0;
    emptyMessage.textContent = hasFilters ? "Pesanan tidak ditemukan." : "Anda belum memiliki pesanan.";
    resetFilter.hidden = !hasFilters;
    startShopping.hidden = hasFilters;
    renderPagination();
  }

  function selectFilter(event, filter) {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (filter.href !== window.location.href) {
      window.history.pushState(null, "", filter.href);
    }
    applyFilter(filter.dataset.statusFilter);
  }

  filters.forEach(function (filter) {
    filter.addEventListener("click", function (event) {
      selectFilter(event, filter);
    });
  });

  if (!hasSearch) {
    resetFilter.addEventListener("click", function (event) {
      selectFilter(event, filters[0]);
    });
  }

  window.addEventListener("popstate", function () {
    var status = new URLSearchParams(window.location.search).get("status") || "";
    applyFilter(filters.some(function (filter) {
      return filter.dataset.statusFilter === status;
    }) ? status : "");
  });

  applyFilter(statusInput.value);
})();
