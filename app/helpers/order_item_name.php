<?php

require_once __DIR__ . '/product_pricing.php';
require_once __DIR__ . '/../controllers/ProductController.php';

/**
 * Menebak kategori item pesanan dari data yang sudah tersimpan, tanpa kolom kategori di database.
 * Hanya mengembalikan kategori bila hasilnya pasti satu; bila ragu, null (nama tampil tanpa kategori).
 */
function orderItemCategory(array $item, ProductController $products, array &$cache): ?string
{
    // Hanya sarung bantal & guling yang disimpan tanpa tinggi.
    if ($item['tinggi'] === null) {
        return 'SARUNG_BANTAL_GULING';
    }

    $hasExtraSets = (int) $item['tambah_sarban'] > 0;
    $hasBedcoverNote = str_contains($item['catatan'], 'Ukuran custom bedcover:');

    if ($item['tipe_ukuran'] === 'CUSTOM') {
        // Saat checkout, catatan ini selalu ditambahkan untuk bedcover dan paket custom, tidak untuk sprei.
        if (!$hasBedcoverNote) {
            return 'SPREI';
        }
        // Bedcover tidak bisa memakai set sarung tambahan.
        if ($hasExtraSets) {
            return 'SPREI_BED_COVER';
        }
        // Bedcover saja: ukuran di catatan sama dengan ukuran item.
        // Paket: ukuran bedcover dicatat terpisah dari ukuran sprei.
        preg_match_all('/Ukuran custom bedcover: (\d+) × (\d+) cm/u', $item['catatan'], $sizes, PREG_SET_ORDER);
        $size = end($sizes);
        if ($size === false) {
            return null;
        }
        return (int) $size[1] === (int) $item['panjang'] && (int) $size[2] === (int) $item['lebar']
            ? 'BED_COVER'
            : 'SPREI_BED_COVER';
    }

    // Standar: cocokkan harga satuan dengan harga varian setiap kategori.
    $price = $item['harga_satuan'];
    $productId = (int) $item['id_produk'];
    if ($price === null || $productId < 1) {
        return null;
    }
    if (!array_key_exists($productId, $cache)) {
        $product = $products->getProductById($productId);
        $cache[$productId] = $product
            ? ['product' => $product, 'variants' => $products->getProductVariants($productId)]
            : null;
    }
    if ($cache[$productId] === null) {
        return null;
    }

    $matches = [];
    foreach (['SPREI', 'BED_COVER', 'SPREI_BED_COVER'] as $category) {
        if ($category === 'BED_COVER' && $hasExtraSets) {
            continue;
        }
        $expected = product_standard_order_unit_price(
            array_merge($cache[$productId]['product'], ['kategori_produk' => $category]),
            $cache[$productId]['variants'],
            (int) $item['panjang'],
            (int) $item['lebar'],
            (int) $item['tambah_sarban'],
            (int) $item['tambah_sargul']
        );
        if ($expected !== null && abs($expected - $price) < 0.5) {
            $matches[] = $category;
        }
    }

    return count($matches) === 1 ? $matches[0] : null;
}

/** Kategori item dari baris query pesanan; null bila tidak bisa dipastikan. */
function order_item_category(array $item): ?string
{
    static $products = null;
    static $cache = [];
    $products ??= new ProductController();

    return orderItemCategory([
        'id_produk' => (int) ($item['id_produk'] ?? 0),
        'tipe_ukuran' => (string) ($item['tipe_ukuran'] ?? ''),
        'panjang' => (int) ($item['panjang'] ?? 0),
        'lebar' => (int) ($item['lebar'] ?? 0),
        'tinggi' => $item['tinggi'] ?? null,
        'tambah_sarban' => (int) ($item['tambah_sarban'] ?? 0),
        'tambah_sargul' => (int) ($item['tambah_sargul'] ?? 0),
        'catatan' => (string) ($item['catatan'] ?? $item['catatan_pesanan'] ?? ''),
        'harga_satuan' => isset($item['harga_satuan']) ? (float) $item['harga_satuan'] : null,
    ], $products, $cache);
}

/** Nama item seperti di halaman customer, mis. "Sprei – Kotak Hitam". */
function order_item_name(array $item, string $name): string
{
    $category = order_item_category($item);

    return $category === null ? $name : product_category_label($category) . ' – ' . $name;
}
