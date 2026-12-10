<?php

// Tanda pesanan yang baru dibuat customer dan belum disentuh Admin.
const ORDER_UPDATE_INITIAL_SIGNATURE = 'MENUNGGU_VERIFIKASI|0|';

function orderUpdatePdo(): ?PDO
{
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        return $GLOBALS['pdo'];
    }
    require_once __DIR__ . '/../config/database.php';
    if (isset($pdo) && $pdo instanceof PDO) {
        $GLOBALS['pdo'] = $pdo;
        return $pdo;
    }
    return null;
}

/**
 * Pesan pembatalan sesuai pelakunya (dibaca dari riwayat_status_pesanan).
 * SISTEM = auto-cancel 48 jam, CUSTOMER, ADMIN; selain itu (data lama) memakai pesan netral.
 */
function orderCancelMessage(string $cancelledBy, string $previousStatus = ''): string
{
    return match ($cancelledBy) {
        'SISTEM' => $previousStatus === 'MENUNGGU_VERIFIKASI'
            ? 'Dibatalkan otomatis: pesanan belum diverifikasi Admin dalam 2×24 jam sejak dipesan.'
            : 'Dibatalkan otomatis: tidak ada pembayaran yang diterima dalam 2×24 jam.',
        'CUSTOMER' => 'Anda membatalkan pesanan ini.',
        'ADMIN' => 'Pesanan dibatalkan oleh Admin.',
        default => 'Pesanan ini telah dibatalkan.',
    };
}

/** Daftar pesanan customer beserta tanda kondisinya saat ini. */
function orderUpdateCurrentOrders(int $customerId): array
{
    static $cache = [];
    if (isset($cache[$customerId])) {
        return $cache[$customerId];
    }

    $pdo = orderUpdatePdo();
    if ($pdo === null) {
        return [];
    }

    $statement = $pdo->prepare(
        "SELECT
            p.id_pesanan,
            COALESCE(p.no_invoice, 'ORD-' || p.id_pesanan::text) AS kode,
            p.status_pesanan::text AS status_pesanan,
            COALESCE(p.nomor_resi, '') AS nomor_resi,
            COALESCE(p.nomor_telepon_kurir, '') AS nomor_telepon_kurir,
            p.metode_pengiriman::text AS metode_pengiriman,
            (
                SELECT COUNT(*)
                FROM pembayaran b
                WHERE b.id_pesanan = p.id_pesanan
                  AND b.status_pembayaran::text <> 'MENUNGGU_VERIFIKASI'
            ) AS pembayaran_diputuskan,
            (
                SELECT b.status_pembayaran::text
                FROM pembayaran b
                WHERE b.id_pesanan = p.id_pesanan
                ORDER BY b.tanggal_upload DESC, b.id_pembayaran DESC
                LIMIT 1
            ) AS status_pembayaran,
            batal.dibatalkan_oleh,
            batal.status_sebelum_batal
         FROM pesanan p
         LEFT JOIN LATERAL (
             SELECT
                 r.status_lama::text AS status_sebelum_batal,
                 CASE
                     WHEN r.diubah_oleh IS NULL THEN 'SISTEM'
                     ELSE COALESCE(u.role::text, 'TIDAK_DIKETAHUI')
                 END AS dibatalkan_oleh
             FROM riwayat_status_pesanan r
             LEFT JOIN \"user\" u ON u.id_user = r.diubah_oleh
             WHERE r.id_pesanan = p.id_pesanan
               AND r.status_baru = 'DIBATALKAN'
             ORDER BY r.id_riwayat DESC
             LIMIT 1
         ) batal ON p.status_pesanan = 'DIBATALKAN'
         WHERE p.id_user = :customer_id
         ORDER BY p.tanggal_pesan DESC, p.id_pesanan DESC"
    );
    $statement->execute([':customer_id' => $customerId]);

    $orders = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $orders[(string) $row['id_pesanan']] = [
            'id_pesanan' => (int) $row['id_pesanan'],
            'kode' => (string) $row['kode'],
            'status_pesanan' => (string) $row['status_pesanan'],
            'status_pembayaran' => (string) ($row['status_pembayaran'] ?? ''),
            'dibatalkan_oleh' => (string) ($row['dibatalkan_oleh'] ?? ''),
            'status_sebelum_batal' => (string) ($row['status_sebelum_batal'] ?? ''),
            'nomor_resi' => (string) $row['nomor_resi'],
            'nomor_telepon_kurir' => (string) $row['nomor_telepon_kurir'],
            'metode_pengiriman' => (string) $row['metode_pengiriman'],
            'signature' => $row['status_pesanan'] . '|' . (int) $row['pembayaran_diputuskan'] . '|' . $row['nomor_resi'] . '|' . $row['nomor_telepon_kurir'],
        ];
    }

    return $cache[$customerId] = $orders;
}

/** Tanda terakhir yang dilihat customer per pesanan; null bila customer belum tercatat. */
function orderUpdateReadSeen(int $customerId): ?array
{
    $pdo = orderUpdatePdo();
    if ($pdo === null) {
        return null;
    }
    $statement = $pdo->prepare(
        'SELECT s.id_pesanan, s.tanda
         FROM pesanan_dilihat s
         JOIN pesanan p ON p.id_pesanan = s.id_pesanan
         WHERE p.id_user = :customer_id'
    );
    $statement->execute([':customer_id' => $customerId]);
    $rows = $statement->fetchAll(PDO::FETCH_KEY_PAIR);

    return $rows === [] ? null : $rows;
}

function orderUpdateSaveSeen(int $customerId, array $orders): void
{
    $pdo = orderUpdatePdo();
    if ($pdo === null || $orders === []) {
        return;
    }
    $statement = $pdo->prepare(
        'INSERT INTO pesanan_dilihat (id_pesanan, tanda, dilihat_pada)
         VALUES (:id_pesanan, :tanda, CURRENT_TIMESTAMP)
         ON CONFLICT (id_pesanan) DO UPDATE
         SET tanda = EXCLUDED.tanda, dilihat_pada = EXCLUDED.dilihat_pada'
    );
    $pdo->beginTransaction();
    try {
        foreach ($orders as $order) {
            $statement->execute([
                ':id_pesanan' => $order['id_pesanan'],
                ':tanda' => $order['signature'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

/** Pesanan yang punya update baru dari Admin dan belum dilihat customer. */
function orderUpdatesUnseen(int $customerId): array
{
    try {
        $orders = orderUpdateCurrentOrders($customerId);
        $seen = orderUpdateReadSeen($customerId);

        // Customer yang belum pernah tercatat: anggap semua pesanan lamanya sudah dilihat.
        if ($seen === null) {
            orderUpdateSaveSeen($customerId, $orders);
            return [];
        }

        return array_values(array_filter($orders, static function (array $order) use ($seen): bool {
            $last = $seen[(string) $order['id_pesanan']] ?? ORDER_UPDATE_INITIAL_SIGNATURE;
            return $order['signature'] !== $last;
        }));
    } catch (Throwable $error) {
        error_log('Gagal memeriksa update pesanan: ' . $error->getMessage());
        return [];
    }
}

/** Dipanggil saat customer membuka Pesanan Saya: semua update dianggap sudah dibaca. */
function orderUpdatesMarkSeen(int $customerId): void
{
    try {
        orderUpdateSaveSeen($customerId, orderUpdateCurrentOrders($customerId));
    } catch (Throwable $error) {
        error_log('Gagal menyimpan status pesanan dilihat: ' . $error->getMessage());
    }
}

/**
 * Isi popup untuk satu pesanan yang di-update Admin.
 * Mengembalikan: label status, warna (ok|warn|danger|info), pesan, dan tombol aksi (boleh kosong).
 */
function orderUpdateInfo(array $order): array
{
    $paymentUrl = '/?page=customer-payment&id=' . $order['id_pesanan'];
    $ordersUrl = '/?page=customer-orders';

    if ($order['status_pesanan'] === 'MENUNGGU_PEMBAYARAN' && $order['status_pembayaran'] === 'DITOLAK') {
        return [
            'label' => 'Bukti Transfer Ditolak',
            'tone' => 'danger',
            'message' => 'Bukti transfer Anda ditolak Admin. Cek catatan Admin lalu unggah ulang bukti pembayaran.',
            'action_label' => 'Unggah Ulang',
            'action_url' => $paymentUrl,
        ];
    }

    return match ($order['status_pesanan']) {
        'MENUNGGU_PEMBAYARAN' => [
            'label' => 'Pesanan Diverifikasi',
            'tone' => 'info',
            'message' => 'Pesanan sudah diverifikasi Admin. Tagihan resmi siap dibayar.',
            'action_label' => 'Bayar Sekarang',
            'action_url' => $paymentUrl,
        ],
        'DIPROSES' => [
            'label' => 'Pembayaran Terverifikasi',
            'tone' => 'ok',
            'message' => 'Pembayaran sudah terverifikasi. Pesanan sedang disiapkan dan siap dikirim.',
            'action_label' => '',
            'action_url' => $ordersUrl,
        ],
        'DIKIRIM' => [
            'label' => 'Pesanan Dikirim',
            'tone' => 'ok',
            'message' => (($order['metode_pengiriman'] ?? '') === 'INSTANT_GOJEK'
                    ? $order['nomor_telepon_kurir'] !== ''
                    : $order['nomor_resi'] !== '')
                ? (($order['metode_pengiriman'] ?? '') === 'INSTANT_GOJEK'
                    ? 'Pesanan sudah dikirim. Nomor telepon kurir Gojek: ' . $order['nomor_telepon_kurir'] . '.'
                    : 'Pesanan sudah dikirim. Nomor resi: ' . $order['nomor_resi'] . '.')
                : 'Pesanan sudah dikirim.',
            'action_label' => '',
            'action_url' => $ordersUrl,
        ],
        'SELESAI' => [
            'label' => 'Pesanan Selesai',
            'tone' => 'ok',
            'message' => 'Pesanan sudah selesai. Terima kasih telah berbelanja di Griya Sprei.',
            'action_label' => '',
            'action_url' => $ordersUrl,
        ],
        'DIBATALKAN' => [
            'label' => 'Pesanan Dibatalkan',
            'tone' => 'danger',
            'message' => orderCancelMessage((string) ($order['dibatalkan_oleh'] ?? ''), (string) ($order['status_sebelum_batal'] ?? '')),
            'action_label' => '',
            'action_url' => $ordersUrl,
        ],
        default => [
            'label' => 'Ada Pembaruan',
            'tone' => 'info',
            'message' => 'Ada pembaruan pada pesanan Anda.',
            'action_label' => '',
            'action_url' => $ordersUrl,
        ],
    };
}
