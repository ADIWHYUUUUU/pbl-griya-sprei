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
