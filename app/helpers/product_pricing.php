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

function product_category_label(string $category): string
{
    return match (product_normalize_category($category)) {
        'SPREI' => 'Sprei',
        'BED_COVER' => 'Bedcover',
        'SPREI_BED_COVER' => 'Sprei + Bedcover',
        'SARUNG_BANTAL_GULING' => 'Sarung Bantal & Guling',
        default => $category,
    };
}

function product_variant_catalog(): array
{
    $mattressSizes = [
        [90, 200],
        [100, 200],
        [120, 200],
        [140, 200],
        [160, 200],
        [180, 200],
        [200, 200],
    ];
    $bedcoverSizes = [
        [150, 240],
        [150, 240],
        [150, 240],
        [150, 240],
        [200, 240],
        [200, 240],
        [225, 240],
    ];
    $packageBedcoverSizes = [
        [150, 240],
        [150, 240],
        [150, 240],
        [150, 240],
        [200, 240],
        [225, 240],
        [225, 240],
    ];

    $variants = [];
    foreach ($mattressSizes as $index => [$length, $width]) {
        $variants['SPREI'][] = [
            'length' => $length,
            'width' => $width,
            'bedcover_length' => null,
            'bedcover_width' => null,
            'included_sets' => $length >= 160 ? 2 : 1,
        ];
        $variants['BED_COVER'][] = [
            'length' => $length,
            'width' => $width,
            'bedcover_length' => $bedcoverSizes[$index][0],
            'bedcover_width' => $bedcoverSizes[$index][1],
            'included_sets' => null,
        ];
        $variants['SPREI_BED_COVER'][] = [
            'length' => $length,
            'width' => $width,
            'bedcover_length' => $packageBedcoverSizes[$index][0],
            'bedcover_width' => $packageBedcoverSizes[$index][1],
            'included_sets' => null,
        ];
    }

    return $variants;
}

function product_category_variant_type(string $category): ?string
{
    return match (product_normalize_category($category)) {
        'SPREI' => 'SPREI',
        'BED_COVER' => 'BED_COVER',
        'SPREI_BED_COVER' => 'PAKET',
        default => null,
    };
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
