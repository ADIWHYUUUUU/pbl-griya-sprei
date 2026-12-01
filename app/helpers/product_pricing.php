<?php

/**
 * Normalisasi kode kategori produk ke nilai enum kanonik.
 * Alias lama (BEDCOVER, SARUNG_BANTAL, SARUNG_GULING) dipetakan ke nilai baku.
 */
function product_normalize_category($category)
{
    if ($category === 'BEDCOVER') {
        return 'BED_COVER';
    }
    if (in_array($category, ['SARUNG_BANTAL', 'SARUNG_GULING'], true)) {
        return 'SARUNG_BANTAL_GULING';
    }
    return $category;
}

function product_is_pillow_bolster_category(string $category): bool
{
    return in_array(strtoupper($category), [
        'SARUNG_BANTAL',
        'SARUNG_GULING',
        'SARUNG_BANTAL_GULING',
    ], true);
}

function product_standard_cover_sizes(array $product): array
{
    return product_cover_size_labels(product_standard_cover_dimensions($product));
}

function product_standard_cover_dimensions(array $product): array
{
    if (!product_is_pillow_bolster_category((string) ($product['kategori_produk'] ?? ''))) {
        return [];
    }

    $sizes = [];
    foreach (['bantal', 'guling'] as $type) {
        $length = (int) ($product["panjang_sarung_{$type}_standar"] ?? 0);
        $width = (int) ($product["lebar_sarung_{$type}_standar"] ?? 0);
        if ($length > 0 && $width > 0) {
            $sizes["panjang_sarung_{$type}"] = $length;
            $sizes["lebar_sarung_{$type}"] = $width;
        }
    }

    return $sizes;
}

function product_cover_size_labels(array $dimensions): array
{
    $labels = [];
    foreach (['bantal' => 'Sarung bantal', 'guling' => 'Sarung guling'] as $type => $label) {
        $length = (int) ($dimensions["panjang_sarung_{$type}"] ?? 0);
        $width = (int) ($dimensions["lebar_sarung_{$type}"] ?? 0);
        if ($length > 0 && $width > 0) {
            $labels[$label] = "{$length} × {$width} cm";
        }
    }

    return $labels;
}

function product_default_height_for_fabric(string $fabric): int
{
    return match (strtoupper($fabric)) {
        'MICROTEX' => 20,
        'MICROTENCEL' => 30,
        default => 25,
    };
}

function product_fabric_label(?string $fabric): string
{
    $labels = [
        'TENCEL' => 'Tencel',
        'KATUN_JEPANG' => 'Katun Jepang',
        'KATUN_LOKAL' => 'Katun lokal / 3D',
        'MICROTENCEL' => 'Premium Microtencel',
        'MICROTEX' => 'Microtex / Microsilk / Embos',
    ];

    return $labels[$fabric ?? ''] ?? 'Belum diatur';
}
