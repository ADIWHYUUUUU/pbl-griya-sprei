(function () {
  var overlay = document.getElementById("dialogKurir");
  if (!overlay) return;

  var box = overlay.querySelector(".dialog-kurir");
  var judul = overlay.querySelector("[data-dialog-judul]");
  var pesanan = overlay.querySelector("[data-dialog-pesanan]");
  var label1 = overlay.querySelector("[data-dialog-label-1]");
  var nilai1 = overlay.querySelector("[data-dialog-nilai-1]");
  var label2 = overlay.querySelector("[data-dialog-label-2]");
  var nilai2 = overlay.querySelector("[data-dialog-nilai-2]");
  var catatan = overlay.querySelector("[data-dialog-catatan]");
  var tombolSalin = overlay.querySelector("[data-dialog-salin]");
  var status = overlay.querySelector("[data-dialog-status]");

  var pemicu = null;
  var teksSalin = "";
  var nilaiSalin = "";
  var timerSalin = null;

  function formatTelepon(nomor) {
    var digit = nomor.replace(/\D/g, "");
    return digit.length >= 10 ? digit.replace(/^(\d{4})(\d{4})(\d+)$/, "$1-$2-$3") : nomor;
  }

  function isiCatatan(mode, situs, url) {
    catatan.textContent = "";
    if (mode === "kurir") {
      catatan.textContent = "Salin nomor kurir, lalu hubungi lewat telepon atau WhatsApp.";
      return;
    }
    catatan.appendChild(document.createTextNode("Salin nomor resi, lalu cek posisi paket di situs "));
    if (url) {
      var tautan = document.createElement("a");
      tautan.href = url;
      tautan.target = "_blank";
      tautan.rel = "noopener noreferrer";
      tautan.textContent = situs || "ekspedisi";
      catatan.appendChild(tautan);
    } else {
      catatan.appendChild(document.createTextNode(situs || "ekspedisi"));
    }
    catatan.appendChild(document.createTextNode("."));
  }

  function buka(tombol) {
    var data = tombol.dataset;
    var kurir = data.mode === "kurir";
    pemicu = tombol;
    nilaiSalin = data.nilai || "";
    teksSalin = kurir ? "Salin Nomor" : "Salin Resi";

    judul.textContent = kurir ? "Hubungi Kurir" : "Lacak Paket";
    pesanan.textContent = "Pesanan [" + (data.kode || "") + "]";
    label1.textContent = kurir ? "Pengiriman" : "Ekspedisi";
    nilai1.textContent = data.layanan || "";
    label2.textContent = kurir ? "Telepon kurir" : "Nomor resi";
    nilai2.textContent = kurir ? formatTelepon(nilaiSalin) : nilaiSalin;
    if (kurir) {
      nilai2.setAttribute("href", "tel:" + nilaiSalin.replace(/[^0-9+]/g, ""));
    } else {
      nilai2.removeAttribute("href");
    }
    isiCatatan(data.mode, data.situs, data.url);
    tombolSalin.textContent = teksSalin;
    status.textContent = "";

    overlay.hidden = false;
    document.body.classList.add("ada-dialog");
    tombolSalin.focus();
  }

  function tutup() {
    overlay.hidden = true;
    document.body.classList.remove("ada-dialog");
    window.clearTimeout(timerSalin);
    if (pemicu) pemicu.focus();
    pemicu = null;
  }

  function tandaiTersalin() {
    tombolSalin.textContent = "Tersalin";
    status.textContent = "Tersalin ke papan klip.";
    window.clearTimeout(timerSalin);
    timerSalin = window.setTimeout(function () {
      tombolSalin.textContent = teksSalin;
    }, 1600);
  }

  function salinCadangan() {
    var area = document.createElement("textarea");
    area.value = nilaiSalin;
    area.setAttribute("readonly", "");
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();
    try {
      if (document.execCommand("copy")) tandaiTersalin();
    } catch (error) {
      /* browser tidak mengizinkan penyalinan */
    }
    document.body.removeChild(area);
    tombolSalin.focus();
  }

  function salin() {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(nilaiSalin).then(tandaiTersalin, salinCadangan);
    } else {
      salinCadangan();
    }
  }

  document.addEventListener("click", function (event) {
    var pembuka = event.target.closest("[data-kurir-dialog]");
    if (pembuka) {
      event.preventDefault();
      buka(pembuka);
      return;
    }
    if (overlay.hidden) return;
    if (event.target === overlay || event.target.closest("[data-dialog-tutup]")) {
      tutup();
    } else if (event.target.closest("[data-dialog-salin]")) {
      salin();
    }
  });

  document.addEventListener("keydown", function (event) {
    if (overlay.hidden) return;
    if (event.key === "Escape") {
      tutup();
      return;
    }
    if (event.key !== "Tab") return;
    var fokus = Array.from(box.querySelectorAll("a[href], button:not([disabled])"));
    if (fokus.length === 0) return;
    var awal = fokus[0];
    var akhir = fokus[fokus.length - 1];
    if (event.shiftKey && document.activeElement === awal) {
      event.preventDefault();
      akhir.focus();
    } else if (!event.shiftKey && document.activeElement === akhir) {
      event.preventDefault();
      awal.focus();
    }
  });
})();
