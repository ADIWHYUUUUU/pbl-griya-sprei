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
