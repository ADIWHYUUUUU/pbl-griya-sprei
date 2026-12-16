<?php
require_once __DIR__ . '/../helpers/order_item_name.php';

require_once __DIR__ . '/../helpers/payment_deadline.php';
require_once __DIR__ . '/../helpers/audit.php';

class PaymentModel
{
    // Business rule: a fully paid order moves from waiting payment to processing.
    private const ORDER_STATUS_BEFORE_FULL_PAYMENT = 'MENUNGGU_PEMBAYARAN';
    private const ORDER_STATUS_AFTER_FULL_PAYMENT = 'DIPROSES';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getCustomerOrder(int $orderId, int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id_pesanan, p.no_invoice, p.tanggal_pesan, p.tanggal_verifikasi_admin,
                   p.nomor_resi, p.nomor_telepon_kurir,
                   p.status_pesanan::text AS status_pesanan,
                   (' . PAYMENT_DEADLINE_SQL . ') AS batas_pembayaran,
                   CASE WHEN (' . PAYMENT_DEADLINE_SQL . ") <= CURRENT_TIMESTAMP
                        THEN 1 ELSE 0 END AS pembayaran_kedaluwarsa,
                   u.alamat_pengiriman, u.catatan_alamat,
                   p.metode_pengiriman::text AS metode_pengiriman,
                   p.catatan_pengiriman, t.tagihan_terverifikasi AS tagihan_pokok, p.ongkir, p.diskon,
                   u.nama AS nama_pelanggan, u.no_hp AS telepon_pelanggan
            FROM pesanan p
            JOIN \"user\" u ON u.id_user = p.id_user
            JOIN v_pesanan_total t ON t.id_pesanan = p.id_pesanan
            WHERE p.id_pesanan = :id_pesanan AND p.id_user = :id_user"
        );
        $statement->execute([':id_pesanan' => $orderId, ':id_user' => $userId]);
        $order = $statement->fetch();
        if (!$order) {
            return null;
        }

        $itemStatement = $this->pdo->prepare(
            "SELECT d.jumlah,
                    d.harga_satuan,
                    d.panjang, d.lebar, d.tinggi, d.tambah_sarban, d.tambah_sargul,
                    d.panjang_sarung_bantal, d.lebar_sarung_bantal,
                    d.panjang_sarung_guling, d.lebar_sarung_guling,
                    d.tipe_ukuran::text AS tipe_ukuran, d.catatan_pesanan,
                    d.id_produk, produk.nama_produk, produk.gambar_produk
             FROM v_detail_pesanan d
             JOIN produk ON produk.id_produk = d.id_produk
             WHERE d.id_pesanan = :id_pesanan
             ORDER BY d.id_detail"
        );
        $itemStatement->execute([':id_pesanan' => $orderId]);
        $order['items'] = array_map(static function (array $item): array {
            $item['nama_produk'] = order_item_name($item, (string) $item['nama_produk']);
            return $item;
        }, $itemStatement->fetchAll());

        $paymentStatement = $this->pdo->prepare(
            'SELECT b.id_pembayaran, b.metode_pembayaran::text AS metode_pembayaran,
                    b.nominal_transfer, b.bukti_transfer,
                    b.status_pembayaran::text AS status_pembayaran,
                    b.bukti_nama_asli, b.bukti_ukuran, b.bukti_mime, b.tanggal_upload,
                    b.catatan_admin, b.tanggal_verifikasi,
                    r.nama_pemilik AS nama_pemilik_pengirim,
                    RIGHT(r.nomor_rekening, 4) AS akhir_rekening
             FROM pembayaran b
             LEFT JOIN rekening_pengirim r ON r.id_rekening = b.id_rekening_pengirim
             WHERE b.id_pesanan = :id_pesanan
             ORDER BY b.tanggal_upload DESC, b.id_pembayaran DESC
             LIMIT 1'
        );
        $paymentStatement->execute([':id_pesanan' => $orderId]);
        $order['payment'] = $paymentStatement->fetch() ?: null;

        return $order;
    }

    public function create(
        int $orderId,
        string $method,
        float $amount,
        array $upload,
        string $senderName,
        string $senderAccount
    ): void
    {
        $senderName = trim($senderName);
        $senderAccount = trim($senderAccount);
        if ($senderName === '') {
            throw new DomainException('Nama pemilik rekening pengirim wajib diisi.');
        }

        $this->pdo->beginTransaction();
        try {
            $orderStatement = $this->pdo->prepare(
                'SELECT status_pesanan::text AS status_pesanan, id_user
                 FROM pesanan WHERE id_pesanan = :id_pesanan FOR UPDATE'
            );
            $orderStatement->execute([':id_pesanan' => $orderId]);
            $orderRow = $orderStatement->fetch();
            if (!$orderRow || $orderRow['status_pesanan'] !== self::ORDER_STATUS_BEFORE_FULL_PAYMENT) {
                throw new DomainException('Pesanan belum dapat menerima pembayaran.');
            }

            $activeStatement = $this->pdo->prepare(
                'SELECT status_pembayaran::text FROM pembayaran
                 WHERE id_pesanan = :id_pesanan
                 ORDER BY tanggal_upload DESC, id_pembayaran DESC
                 LIMIT 1'
            );
            $activeStatement->execute([':id_pesanan' => $orderId]);
            $latestStatus = $activeStatement->fetchColumn();
            if ($latestStatus !== false && $latestStatus !== 'DITOLAK') {
                throw new DomainException('Pembayaran aktif untuk pesanan ini sudah ada.');
            }

            $deadline = $this->pdo->prepare(
                'SELECT CASE WHEN (' . PAYMENT_DEADLINE_SQL . ") <= clock_timestamp()
                             THEN 1 ELSE 0 END
                 FROM pesanan p WHERE p.id_pesanan = :id_pesanan"
            );
            $deadline->execute([':id_pesanan' => $orderId]);
            if ((int) $deadline->fetchColumn() === 1) {
                throw new DomainException('Batas waktu pembayaran sudah lewat.');
            }

            // Rekening yang sama milik pelanggan yang sama dipakai ulang (UNIQUE NULLS NOT DISTINCT).
            $accountStatement = $this->pdo->prepare(
                'INSERT INTO rekening_pengirim (id_user, nama_pemilik, nomor_rekening)
                 VALUES (:id_user, :nama_pemilik, :nomor_rekening)
                 ON CONFLICT (id_user, nama_pemilik, nomor_rekening)
                 DO UPDATE SET nama_pemilik = EXCLUDED.nama_pemilik
                 RETURNING id_rekening'
            );
            $accountStatement->execute([
                ':id_user' => (int) $orderRow['id_user'],
                ':nama_pemilik' => $senderName,
                ':nomor_rekening' => $senderAccount !== '' ? $senderAccount : null,
            ]);
            $accountId = (int) $accountStatement->fetchColumn();

            $statement = $this->pdo->prepare(
                'INSERT INTO pembayaran (
                    id_pesanan, metode_pembayaran, nominal_transfer, bukti_transfer,
                    status_pembayaran, bukti_nama_asli, bukti_ukuran, bukti_mime,
                    id_rekening_pengirim
                 ) VALUES (
                    :id_pesanan, CAST(:metode_pembayaran AS metode_pembayaran_enum),
                    :nominal_transfer, :bukti_transfer,
                    CAST(:status_pembayaran AS status_pembayaran_enum),
                    :bukti_nama_asli, :bukti_ukuran, :bukti_mime,
                    :id_rekening_pengirim
                 )'
            );
            $statement->execute([
                ':id_pesanan' => $orderId,
                ':metode_pembayaran' => $method,
                ':nominal_transfer' => $amount,
                ':bukti_transfer' => $upload['path'],
                ':status_pembayaran' => 'MENUNGGU_VERIFIKASI',
                ':bukti_nama_asli' => $upload['original_name'],
                ':bukti_ukuran' => $upload['size'],
                ':bukti_mime' => $upload['mime'],
                ':id_rekening_pengirim' => $accountId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function getAdminPayments(int $page, int $perPage = 5): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $countStatement = $this->pdo->prepare('SELECT COUNT(*) FROM pembayaran');
        $countStatement->execute();
        $totalRows = (int) $countStatement->fetchColumn();
        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $page = min($page, $totalPages);

        $statusStatement = $this->pdo->prepare(
            'SELECT status_pembayaran::text AS status_pembayaran, COUNT(*) AS total
             FROM pembayaran
             GROUP BY status_pembayaran'
        );
        $statusStatement->execute();
        $statusCounts = [
            'MENUNGGU_VERIFIKASI' => 0,
            'TERVERIFIKASI' => 0,
            'DITOLAK' => 0,
        ];
        foreach ($statusStatement->fetchAll() as $statusRow) {
            $statusCounts[$statusRow['status_pembayaran']] = (int) $statusRow['total'];
        }

        $oldestWaitingStatement = $this->pdo->prepare(
            'SELECT id_pembayaran, tanggal_upload
             FROM pembayaran
             WHERE status_pembayaran::text = :status
             ORDER BY tanggal_upload ASC, id_pembayaran ASC
             LIMIT 1'
        );
        $oldestWaitingStatement->execute([':status' => 'MENUNGGU_VERIFIKASI']);

        $statement = $this->pdo->prepare(
            'SELECT
                b.id_pembayaran,
                b.id_pesanan,
                b.metode_pembayaran::text AS metode_pembayaran,
                b.nominal_transfer,
                b.status_pembayaran::text AS status_pembayaran,
                b.tanggal_upload,
                COALESCE(p.no_invoice, \'ORD-\' || p.id_pesanan::text) AS no_invoice,
                u.alamat_pengiriman,
                t.total AS total_tagihan,
                u.nama AS nama_pelanggan,
                u.no_hp AS telepon
             FROM pembayaran b
             JOIN pesanan p ON p.id_pesanan = b.id_pesanan
             JOIN "user" u ON u.id_user = p.id_user
             JOIN v_pesanan_total t ON t.id_pesanan = p.id_pesanan
             ORDER BY
                CASE WHEN b.status_pembayaran::text = \'MENUNGGU_VERIFIKASI\' THEN 0 ELSE 1 END,
                b.tanggal_upload DESC,
                b.id_pembayaran DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'rows' => $statement->fetchAll(),
            'page' => $page,
            'total_pages' => $totalPages,
            'total_rows' => $totalRows,
            'status_counts' => $statusCounts,
            'oldest_waiting' => $oldestWaitingStatement->fetch() ?: null,
        ];
    }

    public function getAdminPayment(int $paymentId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                b.id_pembayaran,
                b.id_pesanan,
                b.metode_pembayaran::text AS metode_pembayaran,
                b.nominal_transfer,
                b.bukti_transfer,
                b.status_pembayaran::text AS status_pembayaran,
                b.tanggal_upload,
                b.tanggal_verifikasi,
                b.catatan_admin,
                b.bukti_nama_asli,
                b.bukti_ukuran,
                b.bukti_mime,
                r.nama_pemilik AS nama_pemilik_pengirim,
                r.nomor_rekening AS nomor_rekening_pengirim,
                adm.nama AS nama_verifikator,
                p.no_invoice,
                p.status_pesanan::text AS status_pesanan,
                u.alamat_pengiriman,
                u.catatan_alamat,
                t.tagihan_terverifikasi AS tagihan_pokok,
                p.ongkir,
                p.diskon,
                u.nama AS nama_pelanggan,
                u.no_hp AS telepon,
                t.total AS total_tagihan
             FROM pembayaran b
             JOIN pesanan p ON p.id_pesanan = b.id_pesanan
             JOIN "user" u ON u.id_user = p.id_user
             JOIN v_pesanan_total t ON t.id_pesanan = p.id_pesanan
             LEFT JOIN rekening_pengirim r ON r.id_rekening = b.id_rekening_pengirim
             LEFT JOIN "user" adm ON adm.id_user = b.diverifikasi_oleh
             WHERE b.id_pembayaran = :id_pembayaran'
        );
        $statement->execute([':id_pembayaran' => $paymentId]);
        $payment = $statement->fetch();
        if (!$payment) {
            return null;
        }

        $itemStatement = $this->pdo->prepare(
            'SELECT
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
                d.harga_satuan,
                d.id_produk,
                produk.nama_produk
             FROM v_detail_pesanan d
             JOIN produk ON produk.id_produk = d.id_produk
             WHERE d.id_pesanan = :id_pesanan
             ORDER BY d.id_detail'
        );
        $itemStatement->execute([':id_pesanan' => $payment['id_pesanan']]);
        $payment['items'] = array_map(static function (array $item): array {
            $item['nama_produk'] = order_item_name($item, (string) $item['nama_produk']);
            return $item;
        }, $itemStatement->fetchAll());

        return $payment;
    }

    public function verifyAdminPayment(int $paymentId, ?int $adminId = null): void
    {
        $this->pdo->beginTransaction();

        try {
            set_audit_actor($this->pdo, $adminId);
            $paymentStatement = $this->pdo->prepare(
                'SELECT id_pesanan, nominal_transfer, status_pembayaran::text AS status_pembayaran
                 FROM pembayaran
                 WHERE id_pembayaran = :id_pembayaran
                 FOR UPDATE'
            );
            $paymentStatement->execute([':id_pembayaran' => $paymentId]);
            $payment = $paymentStatement->fetch();
            if (!$payment) {
                throw new DomainException('Pembayaran tidak ditemukan.');
            }
            if ($payment['status_pembayaran'] !== 'MENUNGGU_VERIFIKASI') {
                throw new DomainException('Pembayaran ini sudah diproses sebelumnya.');
            }

            $updatePayment = $this->pdo->prepare(
                'UPDATE pembayaran
                 SET status_pembayaran = CAST(:status AS status_pembayaran_enum),
                     tanggal_verifikasi = now(),
                     diverifikasi_oleh = :admin,
                     catatan_admin = NULL
                 WHERE id_pembayaran = :id_pembayaran'
            );
            $updatePayment->execute([
                ':status' => 'TERVERIFIKASI',
                ':admin' => $adminId,
                ':id_pembayaran' => $paymentId,
            ]);

            $sumStatement = $this->pdo->prepare(
                'SELECT COALESCE(SUM(nominal_transfer), 0)
                 FROM pembayaran
                 WHERE id_pesanan = :id_pesanan
                   AND status_pembayaran::text = :status'
            );
            $sumStatement->execute([
                ':id_pesanan' => $payment['id_pesanan'],
                ':status' => 'TERVERIFIKASI',
            ]);
            $paidAmount = (float) $sumStatement->fetchColumn();

            $orderStatement = $this->pdo->prepare(
                'SELECT
                    p.id_pesanan,
                    p.status_pesanan::text AS status_pesanan
                 FROM pesanan p
                 WHERE p.id_pesanan = :id_pesanan
                 FOR UPDATE'
            );
            $orderStatement->execute([':id_pesanan' => $payment['id_pesanan']]);
            $order = $orderStatement->fetch();
            if (!$order) {
                throw new DomainException('Pesanan pembayaran tidak ditemukan.');
            }

            $totalStatement = $this->pdo->prepare(
                'SELECT total FROM v_pesanan_total WHERE id_pesanan = :id_pesanan'
            );
            $totalStatement->execute([':id_pesanan' => $payment['id_pesanan']]);
            $total = max(0, (float) $totalStatement->fetchColumn());
            if (abs($paidAmount - $total) >= 0.01) {
                throw new DomainException('Nominal pembayaran belum sama dengan total tagihan.');
            }

            if ($order['status_pesanan'] === self::ORDER_STATUS_BEFORE_FULL_PAYMENT) {
                $updateOrder = $this->pdo->prepare(
                    'UPDATE pesanan
                     SET status_pesanan = CAST(:processing AS status_pesanan_enum)
                     WHERE id_pesanan = :id_pesanan'
                );
                $updateOrder->execute([
                    ':processing' => self::ORDER_STATUS_AFTER_FULL_PAYMENT,
                    ':id_pesanan' => $payment['id_pesanan'],
                ]);
            }

            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function rejectAdminPayment(int $paymentId, string $reason, ?int $adminId = null): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new DomainException('Alasan penolakan wajib diisi.');
        }

        $this->pdo->beginTransaction();
        try {
            set_audit_actor($this->pdo, $adminId);
            $statement = $this->pdo->prepare(
                'UPDATE pembayaran
                 SET status_pembayaran = CAST(:status AS status_pembayaran_enum),
                     tanggal_verifikasi = now(),
                     diverifikasi_oleh = :admin,
                     catatan_admin = :catatan_admin
                 WHERE id_pembayaran = :id_pembayaran
                   AND status_pembayaran::text = :waiting_status'
            );
            $statement->execute([
                ':status' => 'DITOLAK',
                ':admin' => $adminId,
                ':catatan_admin' => $reason,
                ':id_pembayaran' => $paymentId,
                ':waiting_status' => 'MENUNGGU_VERIFIKASI',
            ]);
            if ($statement->rowCount() === 0) {
                throw new DomainException('Pembayaran ini sudah diproses sebelumnya atau tidak ditemukan.');
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
