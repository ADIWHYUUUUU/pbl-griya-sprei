<?php
require_once __DIR__ . '/../../controllers/ProductController.php';
require_once __DIR__ . '/../../helpers/product_pricing.php';
$productController = new ProductController();
$catalogOffers = $productController->getCatalogOffers();
$salesByProduct = [];
foreach ($catalogOffers as $offer) {
    $productId = (int) ($offer['id_produk'] ?? 0);
    $salesByProduct[$productId] = max(
        $salesByProduct[$productId] ?? 0,
        (int) ($offer['jumlah_terjual'] ?? 0)
    );
}
$rankedProducts = [];
foreach ($salesByProduct as $productId => $salesCount) {
    if ($salesCount > 0) {
        $rankedProducts[] = ['id' => (int) $productId, 'sales' => $salesCount];
    }
}
usort($rankedProducts, static fn ($first, $second) =>
    ($second['sales'] <=> $first['sales']) ?: ($second['id'] <=> $first['id'])
);
$topSellerIds = array_fill_keys(
    array_column(array_slice($rankedProducts, 0, 4), 'id'),
    true
);
$catalogProducts = array_map(static function ($product) use ($topSellerIds) {
    $dimensions = array_filter([
        $product['panjang_default'] ?? null,
        $product['lebar_default'] ?? null,
        $product['tinggi_standar'] ?? null,
    ], static fn ($dimension) => $dimension !== null && $dimension !== '');
    $category = (string) ($product['kategori_produk'] ?? '');
    $categoryKey = strtoupper(str_replace(['_', ' '], '', $category));
    $categoryLabel = match ($categoryKey) {
      'SPREI' => 'Sprei',
      'BEDCOVER' => 'Bed Cover',
      'SPREIBEDCOVER' => 'Sprei + Bedcover',
      'SARUNGBANTAL', 'SARUNGGULING', 'SARUNGBANTALGULING' => 'Sarung Bantal & Guling',
      default => $category,
    };
    $categoryFilter = match ($categoryKey) {
      'BEDCOVER' => 'bedcover',
      'SPREIBEDCOVER' => 'paket',
      'SARUNGBANTAL', 'SARUNGGULING', 'SARUNGBANTALGULING' => 'sarung',
      default => 'sprei',
    };
    $fabric = (string) ($product['jenis_kain'] ?? '');
    $fabricLabel = product_fabric_label($fabric);
    $price = (float) ($product['harga_dasar'] ?? 0);
    $imageName = (string) ($product['gambar_produk'] ?? '');
    $coverSizes = [];
    foreach (product_standard_cover_sizes($product) as $label => $size) {
        $coverSizes[] = "{$label} {$size}";
    }
    return [
        // ID ASLI DATABASE
        'id' => (int) $product['id_produk'],
        'categoryCode' => $category,
        // DATA PRODUK
        'name' => $product['nama_produk'] ?? '',
        'type' => $categoryLabel,
        'category' => $categoryFilter,
        'fabric' => $fabric,
        'fabricLabel' => $fabricLabel,
        'size' => implode(' × ', $dimensions),
        'coverSizes' => $coverSizes,
        'price' => $price,
        'isBestSeller' => isset($topSellerIds[(int) $product['id_produk']]),
        'color' => '#e8e4d8',
        'desc' => $product['deskripsi'] ?? '',
        // GAMBAR HASIL UPLOAD ADMIN
        'image' => $imageName !== ''
            ? product_image_url($imageName)
            : '',
    ];
}, $catalogOffers);
// =========================================
// INFORMASI TOKO
// =========================================
$nama_toko = "Griya Sprei";
$tagline   = "Homemade Pillow, Bolster, Sprei, Bedcover, Etc.";
$alamat    = "Jl. Kanjuruhan Asri No. 8, Tlogomas, Kec. Lowokwaru, Kota Malang";
$instagram = "@produksispreikatun";
$email     = "griyasprei@gmail.com";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php require __DIR__ . '/../layouts/head-common.php'; ?>
  <title>
    Katalog Produk - <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8') ?>
  </title>
  <link rel="stylesheet" href="/assets/css/base.css">
  <link rel="stylesheet" href="/assets/css/customer/katalog.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/customer/katalog.css') ?>">
</head>
<body>
  <!-- HEADER -->
  <?php require __DIR__ . '/../layouts/header.php'; ?>
  <main class="container">
    <section class="catalog-heading">
      <h1>Katalog</h1>
      <p>Klik produk untuk melihat detail dan memesan. Ukuran ditampilkan dalam sentimeter.</p>
    </section>
    <!-- TOOLBAR -->
    <section class="toolbar">
      <label class="search">
        <svg
          viewBox="0 0 24 24"
          width="16"
          height="16"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
        >
          <circle cx="11" cy="11" r="7"/>
          <path d="m20 20-3.5-3.5"/>
        </svg>
        <input
          type="search"
          id="searchInput"
          placeholder="Cari produk, jenis kain, motif..."
        >
      </label>
      <div class="fabric-chips" id="fabricChips" aria-label="Filter cepat jenis kain">
        <button class="fabric-chip fabric-chip--active" type="button" data-fabric="all" aria-pressed="true">Semua jenis kain</button>
        <button class="fabric-chip" type="button" data-fabric="MICROTEX" aria-pressed="false">Microtex</button>
        <button class="fabric-chip" type="button" data-fabric="MICROTENCEL" aria-pressed="false">Premium Microtencel</button>
        <button class="fabric-chip" type="button" data-fabric="KATUN_LOKAL" aria-pressed="false">Katun Lokal / 3D</button>
        <button class="fabric-chip" type="button" data-fabric="KATUN_JEPANG" aria-pressed="false">Katun Jepang</button>
        <button class="fabric-chip" type="button" data-fabric="TENCEL" aria-pressed="false">Tencel</button>
      </div>
      <select class="select filter-select" id="priceSort" aria-label="Urutkan harga">
        <option value="default">Urutkan Harga</option>
        <option value="price-low">Harga Terendah</option>
        <option value="price-high">Harga Tertinggi</option>
      </select>
    </section>
    <div class="catalog-categories" aria-label="Filter kategori produk" style="display:none">
      <span class="catalog-categories__label">Kategori</span>
      <div class="catalog-categories__options" id="categoryFilters">
        <button class="category-chip" type="button" data-category="all">Semua</button>
        <button class="category-chip" type="button" data-category="sprei">Sprei</button>
        <button class="category-chip" type="button" data-category="bedcover">Bed Cover</button>
        <button class="category-chip" type="button" data-category="paket">Sprei + Bedcover</button>
        <button class="category-chip" type="button" data-category="sarung">Sarung Bantal &amp; Guling</button>
      </div>
    </div>
    <div class="catalog-results">
      <p id="catalogSummary" aria-live="polite"></p>
      <button class="catalog-reset" type="button" id="resetFilters">Reset filter</button>
    </div>
    <!-- GRID PRODUK -->
    <section
      class="grid"
      id="productGrid"
      aria-live="polite"
    ></section>
    <!-- PAGINATION -->
    <nav
      class="pagination"
      id="pagination"
      aria-label="Halaman"
    ></nav>
  </main>
  <!-- FOOTER -->
  <?php require __DIR__ . '/../layouts/footer.php'; ?>
  <!-- DATA POSTGRESQL UNTUK JAVASCRIPT -->
  <script>
    window.catalogProducts = <?= json_encode(
        $catalogProducts,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_INVALID_UTF8_SUBSTITUTE
    ); ?>;
    window.catalogCategory = <?= json_encode(
        $_GET['category'] ?? 'all',
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ); ?>;
    window.catalogFabric = <?= json_encode(
        $_GET['fabric'] ?? 'all',
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ); ?>;
  </script>
  <script src="/assets/js/customer/katalog.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/customer/katalog.js') ?>"></script>
</body>
</html>
