<?php

/** Daftar nama bulan Indonesia (indeks 1-12). */
function nama_bulan(): array
{
    return [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
}

/** Daftar singkatan nama bulan Indonesia (indeks 1-12). */
function nama_bulan_singkat(): array
{
    return [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
}

function tanggal($value): string
{
    $timestamp = new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    return str_replace(
        ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        $timestamp->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d M Y, H:i')
    );
}

function sisaWaktuPembayaran(int $seconds): string
{
    $minutes = (int) ceil($seconds / 60);
    $days = intdiv($minutes, 1440);
    $hours = intdiv($minutes % 1440, 60);

    if ($days > 0) {
        return $days . ' hari' . ($hours > 0 ? ' ' . $hours . ' jam' : '');
    }

    return $hours > 0
        ? $hours . ' jam' . ($minutes % 60 > 0 ? ' ' . ($minutes % 60) . ' menit' : '')
        : $minutes . ' menit';
}

/**
 * Tombol pembuka dialog "Lacak Paket" (ekspedisi) atau "Hubungi Kurir" (Gojek).
 * Mengembalikan string kosong bila belum ada nomor resi / telepon kurir.
 */
function courier_dialog_button(string $method, string $reference, string $orderCode, string $class = 'tombol tombol-garis'): string
{
    $reference = trim($reference);
    if ($reference === '') {
        return '';
    }

    $instant = $method === 'INSTANT_GOJEK';
    $service = match ($method) {
        'INSTANT_GOJEK' => 'Gojek Instant',
        'EKSPEDISI_JNE' => 'JNE Ekspedisi',
        'EKSPEDISI_JNT' => 'J&T Ekspedisi',
        default => $method,
    };
    $site = match ($method) {
        'EKSPEDISI_JNE' => 'JNE',
        'EKSPEDISI_JNT' => 'JNT',
        default => '',
    };
    $url = match ($method) {
        'EKSPEDISI_JNE' => 'https://jne.co.id/tracking-package',
        'EKSPEDISI_JNT' => 'https://jet.co.id/track?' . http_build_query(['bills' => $reference, 'lang' => 'id-id']),
        default => '',
    };
    $attributes = [
        'data-kurir-dialog' => '',
        'data-mode' => $instant ? 'kurir' : 'resi',
        'data-kode' => $orderCode,
        'data-layanan' => $service,
        'data-nilai' => $reference,
        'data-situs' => $site,
        'data-url' => $url,
    ];
    $html = '';
    foreach ($attributes as $name => $value) {
        $html .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }

    return '<button type="button" class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' . $html . '>'
        . ($instant ? 'Hubungi Kurir' : 'Lacak Paket') . '</button>';
}
