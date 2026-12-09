<?php

require_once __DIR__ . '/../helpers/payment_deadline.php';

class OrderModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function autoCancelExpiredOrders(): int
    {
        $paymentDeadline = PAYMENT_DEADLINE_SQL;
        $sql = "
            WITH expired_orders AS MATERIALIZED (
                SELECT p.id_pesanan
                FROM pesanan AS p
                WHERE p.status_pesanan IN ('MENUNGGU_VERIFIKASI', 'MENUNGGU_PEMBAYARAN')
                  AND ($paymentDeadline) <= (clock_timestamp() AT TIME ZONE 'UTC')
                  AND NOT EXISTS (
                        SELECT 1
                        FROM pembayaran AS b
                        WHERE b.id_pesanan = p.id_pesanan
                          AND b.status_pembayaran IN ('MENUNGGU_VERIFIKASI', 'TERVERIFIKASI')
                  )
                ORDER BY p.tanggal_pesan, p.id_pesanan
                FOR UPDATE OF p SKIP LOCKED
            ), cancelled AS (
                UPDATE pesanan AS p
                SET status_pesanan = 'DIBATALKAN'
                FROM expired_orders AS e
                WHERE p.id_pesanan = e.id_pesanan
                  AND p.status_pesanan IN ('MENUNGGU_VERIFIKASI', 'MENUNGGU_PEMBAYARAN')
                RETURNING p.id_pesanan
            )
            SELECT COUNT(*)::integer FROM cancelled
        ";
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function getCustomerOrders(int $customerId): array
    {
        $paymentDeadline = PAYMENT_DEADLINE_SQL;
        $statement = $this->pdo->prepare(
            "SELECT
                p.id_pesanan,
                COALESCE(p.no_invoice, 'ORD-' || p.id_pesanan::text) AS kode,
                p.tanggal_pesan,
                p.tanggal_verifikasi_admin,
                ($paymentDeadline) AS batas_pembayaran,
                p.status_pesanan::text AS status_pesanan,
                p.alamat_pengiriman,
                p.catatan_alamat,
                p.metode_pengiriman::text AS metode_pengiriman,
                p.catatan_pengiriman,
                p.nomor_resi,
                p.nomor_telepon_kurir,
                t.tagihan_terverifikasi AS tagihan_pokok,
                p.ongkir,
                p.diskon,
                pembayaran_terbaru.status_pembayaran::text AS status_pembayaran,
                pembayaran_terbaru.metode_pembayaran::text AS metode_pembayaran,
                pembayaran_terbaru.nominal_transfer,
                pembayaran_terbaru.tanggal_upload,
                pembayaran_terbaru.catatan_admin,
                d.id_detail,
                d.tipe_ukuran::text AS tipe_ukuran,
                d.jumlah,
                d.panjang,
                d.lebar,
                d.tinggi,
                d.tambah_sarban,
                d.tambah_sargul,
                d.panjang_sarung_bantal,
                d.lebar_sarung_bantal,
                d.panjang_sarung_guling,
                d.lebar_sarung_guling,
                d.catatan_pesanan,
                CASE WHEN d.tipe_ukuran = 'CUSTOM'
                    THEN d.harga_satuan
                    ELSE COALESCE(d.harga_satuan, produk.harga_dasar)
                END AS harga_satuan,
                d.id_produk,
                produk.nama_produk,
                produk.gambar_produk
            FROM pesanan p
            JOIN v_pesanan_total t ON t.id_pesanan = p.id_pesanan
            LEFT JOIN v_detail_pesanan d ON d.id_pesanan = p.id_pesanan
            LEFT JOIN produk ON produk.id_produk = d.id_produk
            LEFT JOIN LATERAL (
                SELECT
                    status_pembayaran,
                    metode_pembayaran,
                    nominal_transfer,
                    tanggal_upload,
                    catatan_admin
                FROM pembayaran
                WHERE id_pesanan = p.id_pesanan
                ORDER BY tanggal_upload DESC, id_pembayaran DESC
                LIMIT 1
            ) pembayaran_terbaru ON TRUE
            WHERE p.id_user = :customer_id
            ORDER BY p.tanggal_pesan DESC, p.id_pesanan DESC, d.id_detail"
        );
        $statement->execute([':customer_id' => $customerId]);

        $orders = [];
        foreach ($statement->fetchAll() as $row) {
            $orderId = (int) $row['id_pesanan'];
            if (!isset($orders[$orderId])) {
                $orders[$orderId] = [
                    'id_pesanan' => $orderId,
                    'kode' => (string) $row['kode'],
                    'tanggal_pesan' => $row['tanggal_pesan'],
                    'tanggal_verifikasi_admin' => $row['tanggal_verifikasi_admin'],
                    'batas_pembayaran' => $row['batas_pembayaran'],
                    'status_pesanan' => (string) $row['status_pesanan'],
                    'alamat_pengiriman' => (string) $row['alamat_pengiriman'],
                    'catatan_alamat' => (string) ($row['catatan_alamat'] ?? ''),
                    'metode_pengiriman' => (string) $row['metode_pengiriman'],
                    'catatan_pengiriman' => (string) ($row['catatan_pengiriman'] ?? ''),
                    'nomor_resi' => (string) ($row['nomor_resi'] ?? ''),
                    'nomor_telepon_kurir' => (string) ($row['nomor_telepon_kurir'] ?? ''),
                    'tagihan_pokok' => $row['tagihan_pokok'] === null
                        ? null
                        : (float) $row['tagihan_pokok'],
                    'ongkir' => (float) $row['ongkir'],
                    'diskon' => (float) $row['diskon'],
                    'status_pembayaran' => (string) ($row['status_pembayaran'] ?? ''),
                    'metode_pembayaran' => (string) ($row['metode_pembayaran'] ?? ''),
                    'nominal_transfer' => $row['nominal_transfer'] === null
                        ? null
                        : (float) $row['nominal_transfer'],
                    'tanggal_upload' => $row['tanggal_upload'],
                    'catatan_admin' => (string) ($row['catatan_admin'] ?? ''),
                    'produk' => [],
                    'subtotal' => 0.0,
                ];
            }

            if ($row['id_detail'] !== null) {
                $quantity = (int) $row['jumlah'];
                $price = $row['harga_satuan'] === null ? null : (float) $row['harga_satuan'];
                $orders[$orderId]['produk'][] = [
                    'id_produk' => (int) ($row['id_produk'] ?? 0),
                    'nama' => (string) $row['nama_produk'],
                    'gambar' => (string) ($row['gambar_produk'] ?? ''),
                    'tipe_ukuran' => (string) $row['tipe_ukuran'],
                    'jumlah' => $quantity,
                    'panjang' => (int) $row['panjang'],
                    'lebar' => (int) $row['lebar'],
                    'tinggi' => $row['tinggi'] === null ? null : (int) $row['tinggi'],
                    'tambah_sarban' => (int) $row['tambah_sarban'],
                    'tambah_sargul' => (int) $row['tambah_sargul'],
                    'panjang_sarung_bantal' => $row['panjang_sarung_bantal'] === null ? null : (int) $row['panjang_sarung_bantal'],
                    'lebar_sarung_bantal' => $row['lebar_sarung_bantal'] === null ? null : (int) $row['lebar_sarung_bantal'],
                    'panjang_sarung_guling' => $row['panjang_sarung_guling'] === null ? null : (int) $row['panjang_sarung_guling'],
                    'lebar_sarung_guling' => $row['lebar_sarung_guling'] === null ? null : (int) $row['lebar_sarung_guling'],
                    'catatan' => (string) ($row['catatan_pesanan'] ?? ''),
                ];
                $orders[$orderId]['subtotal'] += ($price ?? 0.0) * $quantity;
            }
        }

        foreach ($orders as &$order) {
            $principal = (float) ($order['tagihan_pokok'] ?? 0) > 0
                ? (float) $order['tagihan_pokok']
                : $order['subtotal'];
            $order['total'] = max(0, $principal + $order['ongkir'] - $order['diskon']);
        }
        unset($order);

        return array_values($orders);
    }

    public function getOrderForVerification(int $orderId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT
                p.id_pesanan,
                COALESCE(p.no_invoice, 'ORD-' || p.id_pesanan::text) AS kode,
                p.status_pesanan::text AS status_pesanan,
                p.alamat_pengiriman,
                p.catatan_alamat,
                p.metode_pengiriman::text AS metode_pengiriman,
                p.catatan_pengiriman,
                t.tagihan_terverifikasi AS tagihan_pokok,
                p.ongkir,
                p.diskon,
                u.nama AS nama_pelanggan,
                u.email AS email_pelanggan,
                u.no_hp AS telepon_pelanggan,
                d.id_detail,
                d.tipe_ukuran::text AS tipe_ukuran,
                d.jumlah,
                d.panjang,
                d.lebar,
                d.tinggi,
                d.tambah_sarban,
                d.tambah_sargul,
                d.panjang_sarung_bantal,
                d.lebar_sarung_bantal,
                d.panjang_sarung_guling,
                d.lebar_sarung_guling,
                d.catatan_pesanan,
                CASE WHEN d.tipe_ukuran = 'CUSTOM'
                    THEN d.harga_satuan
                    ELSE COALESCE(d.harga_satuan, produk.harga_dasar)
                END AS harga_satuan,
                produk.nama_produk,
                produk.gambar_produk
            FROM pesanan p
            JOIN \"user\" u ON u.id_user = p.id_user
            JOIN v_pesanan_total t ON t.id_pesanan = p.id_pesanan
            LEFT JOIN v_detail_pesanan d ON d.id_pesanan = p.id_pesanan
            LEFT JOIN produk ON produk.id_produk = d.id_produk
            WHERE p.id_pesanan = :order_id
            ORDER BY d.id_detail"
        );
        $statement->execute([':order_id' => $orderId]);
        $rows = $statement->fetchAll();
        if ($rows === []) {
            return null;
        }

        $first = $rows[0];
        $order = [
            'id_pesanan' => (int) $first['id_pesanan'],
            'kode' => (string) $first['kode'],
            'status_pesanan' => (string) $first['status_pesanan'],
            'alamat_pengiriman' => (string) $first['alamat_pengiriman'],
            'catatan_alamat' => (string) ($first['catatan_alamat'] ?? ''),
            'metode_pengiriman' => (string) $first['metode_pengiriman'],
            'catatan_pengiriman' => (string) ($first['catatan_pengiriman'] ?? ''),
            'tagihan_pokok' => $first['tagihan_pokok'] === null ? null : (float) $first['tagihan_pokok'],
            'ongkir' => (float) $first['ongkir'],
            'diskon' => (float) $first['diskon'],
            'nama_pelanggan' => (string) $first['nama_pelanggan'],
            'email_pelanggan' => (string) $first['email_pelanggan'],
            'telepon_pelanggan' => (string) $first['telepon_pelanggan'],
            'produk' => [],
            'subtotal' => 0.0,
        ];

        foreach ($rows as $row) {
            if ($row['id_detail'] === null) {
                continue;
            }

            $quantity = (int) $row['jumlah'];
            $price = $row['harga_satuan'] === null ? null : (float) $row['harga_satuan'];
            $order['produk'][] = [
                'id_detail' => (int) $row['id_detail'],
                'nama' => (string) $row['nama_produk'],
                'gambar' => (string) ($row['gambar_produk'] ?? ''),
                'tipe_ukuran' => (string) $row['tipe_ukuran'],
                'jumlah' => $quantity,
                'panjang' => (int) $row['panjang'],
                'lebar' => (int) $row['lebar'],
                'tinggi' => $row['tinggi'] === null ? null : (int) $row['tinggi'],
                'tambah_sarban' => (int) $row['tambah_sarban'],
                'tambah_sargul' => (int) $row['tambah_sargul'],
                'panjang_sarung_bantal' => $row['panjang_sarung_bantal'] === null ? null : (int) $row['panjang_sarung_bantal'],
                'lebar_sarung_bantal' => $row['lebar_sarung_bantal'] === null ? null : (int) $row['lebar_sarung_bantal'],
                'panjang_sarung_guling' => $row['panjang_sarung_guling'] === null ? null : (int) $row['panjang_sarung_guling'],
                'lebar_sarung_guling' => $row['lebar_sarung_guling'] === null ? null : (int) $row['lebar_sarung_guling'],
                'catatan' => (string) ($row['catatan_pesanan'] ?? ''),
                'harga_satuan' => $price,
                'subtotal' => ($price ?? 0.0) * $quantity,
            ];
            $order['subtotal'] += ($price ?? 0.0) * $quantity;
        }

        return $order;
    }

    public function getAdminOrderDetail(int $orderId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                p.id_pesanan,
                p.no_invoice,
                p.tanggal_pesan,
                p.status_pesanan::text AS status_pesanan,
                p.alamat_pengiriman,
                p.catatan_alamat,
                p.metode_pengiriman::text AS metode_pengiriman,
                p.catatan_pengiriman,
                p.nomor_resi,
                p.nomor_telepon_kurir,
                u.nama AS nama_pelanggan,
                u.no_hp AS telepon
             FROM pesanan p
             JOIN "user" u ON u.id_user = p.id_user
             WHERE p.id_pesanan = :order_id'
        );
        $statement->execute([':order_id' => $orderId]);
        $order = $statement->fetch();
        if (!$order) {
            return null;
        }

        $items = $this->pdo->prepare(
            'SELECT
                d.tipe_ukuran::text AS tipe_ukuran,
                d.jumlah,
                d.harga_satuan,
                d.panjang,
                d.lebar,
                d.tinggi,
                d.tambah_sarban,
                d.tambah_sargul,
                d.panjang_sarung_bantal,
                d.lebar_sarung_bantal,
                d.panjang_sarung_guling,
                d.lebar_sarung_guling,
                d.catatan_pesanan,
                produk.nama_produk,
                produk.gambar_produk
             FROM v_detail_pesanan d
             JOIN produk ON produk.id_produk = d.id_produk
             WHERE d.id_pesanan = :order_id
             ORDER BY d.id_detail'
        );
        $items->execute([':order_id' => $orderId]);
        $order['items'] = $items->fetchAll();

        return $order;
    }

    public function saveShipmentDetails(int $orderId, string $shippingValue, string $shippingNote, bool $isGojek): bool
    {
        $sql = $isGojek
            ? "UPDATE pesanan AS p
               SET nomor_resi = NULL,
                   nomor_telepon_kurir = :shipping_value,
                   catatan_pengiriman = :catatan_pengiriman,
                   status_pesanan = 'DIKIRIM'
               WHERE p.id_pesanan = :order_id
                 AND p.status_pesanan::text IN ('DIPROSES', 'DIKIRIM')
                 AND EXISTS (
                    SELECT 1 FROM pembayaran AS b
                    WHERE b.id_pesanan = p.id_pesanan
                      AND b.status_pembayaran::text = 'TERVERIFIKASI'
                 )"
            : "UPDATE pesanan AS p
               SET nomor_resi = :shipping_value,
                   nomor_telepon_kurir = NULL,
                   catatan_pengiriman = :catatan_pengiriman,
                   status_pesanan = 'DIKIRIM'
               WHERE p.id_pesanan = :order_id
                 AND p.status_pesanan::text IN ('DIPROSES', 'DIKIRIM')
                 AND EXISTS (
                    SELECT 1 FROM pembayaran AS b
                    WHERE b.id_pesanan = p.id_pesanan
                      AND b.status_pembayaran::text = 'TERVERIFIKASI'
                 )";
        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            ':shipping_value' => $shippingValue,
            ':catatan_pengiriman' => $shippingNote,
            ':order_id' => $orderId,
        ]);

        return $statement->rowCount() === 1;
    }

    public function changeCustomerOrderStatus(int $orderId, int $customerId, string $newStatus): bool
    {
        if (!in_array($newStatus, ['DIBATALKAN', 'SELESAI'], true)) {
            throw new InvalidArgumentException('Status tujuan tidak valid.');
        }

        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare(
                'SELECT status_pesanan::text FROM pesanan
                 WHERE id_pesanan = :id AND id_user = :customer FOR UPDATE'
            );
            $params = ['id' => $orderId, 'customer' => $customerId];
            $lock->execute($params);
            $previousStatus = $lock->fetchColumn();
            $allowed = $newStatus === 'SELESAI'
                ? $previousStatus === 'DIKIRIM'
                : in_array($previousStatus, ['MENUNGGU_VERIFIKASI', 'MENUNGGU_PEMBAYARAN'], true);

            if ($allowed && $newStatus === 'DIBATALKAN') {
                $payment = $this->pdo->prepare(
                    "SELECT 1 FROM pembayaran WHERE id_pesanan = :id
                     AND status_pembayaran::text IN ('MENUNGGU_VERIFIKASI', 'TERVERIFIKASI') LIMIT 1"
                );
                $payment->execute(['id' => $orderId]);
                $allowed = $payment->fetchColumn() === false;
            } elseif ($allowed && $newStatus === 'SELESAI') {
                $payment = $this->pdo->prepare(
                    "SELECT 1 FROM pembayaran WHERE id_pesanan = :id
                     AND status_pembayaran::text = 'TERVERIFIKASI' LIMIT 1"
                );
                $payment->execute(['id' => $orderId]);
                $allowed = $payment->fetchColumn() !== false;
            }

            if ($allowed) {
                $update = $this->pdo->prepare(
                    'UPDATE pesanan SET status_pesanan = CAST(:status AS status_pesanan_enum)
                     WHERE id_pesanan = :id AND id_user = :customer'
                );
                $update->execute($params + ['status' => $newStatus]);
            }
            $this->pdo->commit();
            return $allowed || $previousStatus === $newStatus;
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function changeAdminOrderStatus(int $orderId, string $newStatus): void
    {
        $transitions = [
            'MENUNGGU_VERIFIKASI' => ['MENUNGGU_PEMBAYARAN', 'DIBATALKAN'],
            'MENUNGGU_PEMBAYARAN' => ['DIPROSES', 'DIBATALKAN'],
            'DIPROSES' => ['DIKIRIM', 'DIBATALKAN'],
            'DIKIRIM' => ['SELESAI'],
            'SELESAI' => [],
            'DIBATALKAN' => [],
        ];
        $workflowMessages = [
            'MENUNGGU_PEMBAYARAN' => 'Gunakan alur Verifikasi untuk menetapkan tagihan dan melanjutkan pesanan.',
            'DIPROSES' => 'Status Diproses diperbarui melalui verifikasi pembayaran.',
            'DIKIRIM' => 'Gunakan alur Nomor Resi untuk mencatat resi dan mengirim pesanan.',
        ];

        if (!array_key_exists($newStatus, $transitions)) {
            throw new DomainException('Status tujuan tidak valid.');
        }

        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare(
                'SELECT status_pesanan::text
                 FROM pesanan
                 WHERE id_pesanan = :order_id
                 FOR UPDATE'
            );
            $lock->execute([':order_id' => $orderId]);
            $currentStatus = $lock->fetchColumn();

            if ($currentStatus === false) {
                throw new DomainException('Pesanan tidak ditemukan.');
            }
            if (!in_array($newStatus, $transitions[$currentStatus] ?? [], true)) {
                throw new DomainException('Perpindahan status tersebut tidak diizinkan.');
            }
            if ($newStatus === 'SELESAI') {
                $payment = $this->pdo->prepare(
                    "SELECT 1 FROM pembayaran
                     WHERE id_pesanan = :order_id
                       AND status_pembayaran::text = 'TERVERIFIKASI'
                     LIMIT 1"
                );
                $payment->execute([':order_id' => $orderId]);
                if ($payment->fetchColumn() === false) {
                    throw new DomainException('Pesanan belum memiliki pembayaran terverifikasi.');
                }
            }
            if (isset($workflowMessages[$newStatus])) {
                throw new DomainException($workflowMessages[$newStatus]);
            }

            $update = $this->pdo->prepare(
                'UPDATE pesanan
                 SET status_pesanan = CAST(:new_status AS status_pesanan_enum)
                 WHERE id_pesanan = :order_id'
            );
            $update->execute([
                ':new_status' => $newStatus,
                ':order_id' => $orderId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function verifyOrder(int $orderId, array $unitPrices, int $shipping, int $discount): bool
    {
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare(
                'SELECT status_pesanan::text FROM pesanan WHERE id_pesanan = :order_id FOR UPDATE'
            );
            $lock->execute([':order_id' => $orderId]);
            if ($lock->fetchColumn() !== 'MENUNGGU_VERIFIKASI') {
                $this->pdo->rollBack();
                return false;
            }

            $itemStatement = $this->pdo->prepare(
                'SELECT id_detail, jumlah FROM detail_pesanan WHERE id_pesanan = :order_id'
            );
            $itemStatement->execute([':order_id' => $orderId]);
            $items = $itemStatement->fetchAll();
            if ($items === []) {
                throw new UnexpectedValueException('Pesanan tidak memiliki detail produk.');
            }

            $setPrice = $this->pdo->prepare(
                'UPDATE detail_pesanan SET harga_satuan = :harga WHERE id_detail = :id_detail'
            );
            $principal = 0;
            foreach ($items as $item) {
                $price = read_int($unitPrices[(int) $item['id_detail']] ?? null);
                if ($price === null || $price < 1 || $price > 9999999999) {
                    throw new DomainException('Harga setiap produk wajib diisi dengan benar.');
                }
                $principal += $price * (int) $item['jumlah'];
                $setPrice->execute([':harga' => $price, ':id_detail' => $item['id_detail']]);
            }

            if ($principal + $shipping > 9999999999 || $discount > $principal + $shipping) {
                throw new DomainException('Total tagihan terlalu besar atau diskon melebihi jumlah tagihan.');
            }

            $update = $this->pdo->prepare(
                "UPDATE pesanan
                SET ongkir = :ongkir,
                    diskon = :diskon,
                    status_pesanan = 'MENUNGGU_PEMBAYARAN',
                    tanggal_verifikasi_admin = CURRENT_TIMESTAMP
                WHERE id_pesanan = :order_id"
            );
            $update->execute([
                ':ongkir' => $shipping,
                ':diskon' => $discount,
                ':order_id' => $orderId,
            ]);
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function createOrder(array $order, array $items): array
    {
        $this->pdo->beginTransaction();

        try {
            $order['no_invoice'] = $this->createInvoice($items);
            $orderStatement = $this->pdo->prepare(
                'INSERT INTO pesanan (
                    id_user,
                    no_invoice,
                    alamat_pengiriman,
                    catatan_alamat,
                    metode_pengiriman,
                    catatan_pengiriman
                ) VALUES (
                    :id_user,
                    :no_invoice,
                    :alamat_pengiriman,
                    :catatan_alamat,
                    CAST(:metode_pengiriman AS metode_pengiriman_enum),
                    :catatan_pengiriman
                )
                RETURNING id_pesanan'
            );
            $orderStatement->execute([
                ':id_user' => $order['id_user'],
                ':no_invoice' => $order['no_invoice'],
                ':alamat_pengiriman' => $order['alamat_pengiriman'],
                ':catatan_alamat' => $order['catatan_alamat'],
                ':metode_pengiriman' => $order['metode_pengiriman'],
                ':catatan_pengiriman' => $order['catatan_pengiriman'],
            ]);
            $orderId = (int) $orderStatement->fetchColumn();

            $itemStatement = $this->pdo->prepare(
                'INSERT INTO detail_pesanan (
                    id_pesanan,
                    id_produk,
                    tipe_ukuran,
                    jumlah,
                    harga_satuan,
                    panjang,
                    lebar,
                    tinggi,
                    jumlah_set_tambahan,
                    catatan_pesanan
                ) VALUES (
                    :id_pesanan,
                    :id_produk,
                    CAST(:tipe_ukuran AS tipe_ukuran_enum),
                    :jumlah,
                    :harga_satuan,
                    :panjang,
                    :lebar,
                    :tinggi,
                    :jumlah_set_tambahan,
                    :catatan_pesanan
                ) RETURNING id_detail'
            );
            $extraStatement = $this->pdo->prepare(
                'INSERT INTO detail_pesanan_tambahan (id_detail, jenis_sarung, panjang, lebar)
                 VALUES (:id_detail, :jenis_sarung, :panjang, :lebar)'
            );
            foreach ($items as $item) {
                $itemStatement->execute([
                    ':id_pesanan' => $orderId,
                    ':id_produk' => $item['id_produk'],
                    ':tipe_ukuran' => $item['tipe_ukuran'],
                    ':jumlah' => $item['jumlah'],
                    ':harga_satuan' => $item['harga_satuan'],
                    ':panjang' => $item['panjang'],
                    ':lebar' => $item['lebar'],
                    ':tinggi' => $item['tinggi'],
                    ':jumlah_set_tambahan' => min((int) $item['tambah_sarban'], (int) $item['tambah_sargul']),
                    ':catatan_pesanan' => $item['catatan_pesanan'],
                ]);
                $detailId = (int) $itemStatement->fetchColumn();

                foreach (['BANTAL' => 'bantal', 'GULING' => 'guling'] as $type => $suffix) {
                    $length = $item['panjang_sarung_' . $suffix] ?? null;
                    if ($length === null) {
                        continue;
                    }
                    $extraStatement->execute([
                        ':id_detail' => $detailId,
                        ':jenis_sarung' => $type,
                        ':panjang' => $length,
                        ':lebar' => $item['lebar_sarung_' . $suffix] ?? null,
                    ]);
                }
            }

            $cartStatement = $this->pdo->prepare(
                'DELETE FROM keranjang_pelanggan WHERE id_user = :id_user AND item_id = :item_id'
            );
            foreach ($order['cart_item_ids'] as $itemId) {
                $cartStatement->execute([
                    ':id_user' => $order['id_user'],
                    ':item_id' => $itemId,
                ]);
            }

            $addressStatement = $this->pdo->prepare(
                'UPDATE "user"
                 SET alamat_pengiriman = :alamat_pengiriman
                 WHERE id_user = :id_user'
            );
            $addressStatement->execute([
                ':alamat_pengiriman' => $order['alamat_pengiriman'],
                ':id_user' => $order['id_user'],
            ]);

            $this->pdo->commit();
            return [
                'id_pesanan' => $orderId,
                'no_invoice' => $order['no_invoice'],
            ];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function createInvoice(array $items): string
    {
        $firstItem = $items[0] ?? null;
        if (!is_array($firstItem)) {
            throw new InvalidArgumentException('Pesanan harus memiliki setidaknya satu produk.');
        }

        $categoryCode = match ($firstItem['kategori_produk'] ?? '') {
            'SPREI' => 'SP',
            'BED_COVER' => 'BC',
            'SPREI_BED_COVER' => 'SPBC',
            'SARUNG_BANTAL' => 'SB',
            'SARUNG_GULING' => 'SG',
            'SARUNG_BANTAL_GULING' => 'SBG',
            default => throw new UnexpectedValueException('Kategori produk tidak valid untuk nomor invoice.'),
        };
        $productId = filter_var($firstItem['id_produk'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($productId === false || $productId === null) {
            throw new UnexpectedValueException('ID produk tidak valid untuk nomor invoice.');
        }

        $businessTimezone = new DateTimeZone('Asia/Jakarta');
        $today = new DateTimeImmutable('now', $businessTimezone);
        $invoiceDate = $today->format('Ymd');
        $dayStart = $today->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'));
        $nextDay = $dayStart->modify('+1 day');
        $lockStatement = $this->pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(:lock_key))');
        $lockStatement->execute([':lock_key' => 'invoice-' . $invoiceDate]);

        $sequenceStatement = $this->pdo->prepare(
            "SELECT GREATEST(
                (
                    SELECT COUNT(*)
                    FROM pesanan
                    WHERE tanggal_pesan >= :day_start AND tanggal_pesan < :next_day
                ),
                (
                    SELECT COALESCE(MAX(substring(no_invoice FROM '([0-9]+)$')::integer), 0)
                    FROM pesanan
                    WHERE no_invoice LIKE :invoice_prefix
                )
            )"
        );
        $sequenceStatement->execute([
            ':day_start' => $dayStart->format('Y-m-d H:i:s'),
            ':next_day' => $nextDay->format('Y-m-d H:i:s'),
            ':invoice_prefix' => 'INV-' . $invoiceDate . '-%',
        ]);
        $sequence = (int) $sequenceStatement->fetchColumn() + 1;

        return sprintf(
            'INV-%s-%s-%d-%04d',
            $invoiceDate,
            $categoryCode,
            $productId,
            $sequence
        );
    }
}
