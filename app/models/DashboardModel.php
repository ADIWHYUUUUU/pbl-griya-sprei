<?php

class DashboardModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getStats(): array
    {
        $stmt = $this->pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM pesanan WHERE status_pesanan::text = 'MENUNGGU_PEMBAYARAN') AS pesanan_baru,
                (
                    SELECT COUNT(*)
                    FROM pembayaran
                    WHERE status_pembayaran::text = 'MENUNGGU_VERIFIKASI'
                ) AS menunggu_verifikasi,
                (
                    SELECT COUNT(*)
                    FROM pesanan
                    WHERE status_pesanan::text IN ('DIPROSES', 'DIKIRIM')
                      AND (
                        (
                            metode_pengiriman::text = 'INSTANT_GOJEK'
                            AND NULLIF(BTRIM(nomor_telepon_kurir), '') IS NULL
                        )
                        OR (
                            COALESCE(metode_pengiriman::text, '') <> 'INSTANT_GOJEK'
                            AND NULLIF(BTRIM(nomor_resi), '') IS NULL
                        )
                      )
                ) AS perlu_resi"
        );

        return $stmt->fetch();
    }

    public function getRecentOrders(int $limit = 10): array
    {
        return $this->fetchOrders('', [], $limit, true);
    }

    public function getOrderStatusCounts(): array
    {
        $counts = [
            'MENUNGGU_VERIFIKASI' => 0,
            'MENUNGGU_PEMBAYARAN' => 0,
            'DIPROSES' => 0,
            'DIKIRIM' => 0,
            'SELESAI' => 0,
            'DIBATALKAN' => 0,
        ];
        $statement = $this->pdo->query(
            'SELECT status_pesanan::text AS status_pesanan, COUNT(*) AS jumlah
             FROM pesanan
             GROUP BY status_pesanan'
        );

        foreach ($statement->fetchAll() as $row) {
            if (array_key_exists($row['status_pesanan'], $counts)) {
                $counts[$row['status_pesanan']] = (int) $row['jumlah'];
            }
        }

        return $counts;
    }

    public function getOrdersForShipping(int $limit = 100): array
    {
        return $this->fetchOrders(
            "(p.status_pesanan::text IN ('DIPROSES', 'DIKIRIM') OR
              (p.status_pesanan::text = 'SELESAI'
               AND (p.nomor_resi IS NOT NULL OR p.nomor_telepon_kurir IS NOT NULL)))",
            [],
            $limit
        );
    }

    public function getWaitingVerificationPayments(int $limit = 5): array
    {
        $statement = $this->pdo->prepare(
            "SELECT
                pembayaran.id_pembayaran,
                pembayaran.id_pesanan,
                pembayaran.metode_pembayaran::text AS metode_pembayaran,
                pembayaran.nominal_transfer,
                pembayaran.tanggal_upload,
                COALESCE(pesanan.no_invoice, 'ORD-' || pesanan.id_pesanan::text) AS kode,
                pengguna.nama AS nama_pelanggan
             FROM pembayaran
             JOIN pesanan ON pesanan.id_pesanan = pembayaran.id_pesanan
             JOIN \"user\" pengguna ON pengguna.id_user = pesanan.id_user
             WHERE pembayaran.status_pembayaran::text = 'MENUNGGU_VERIFIKASI'
             ORDER BY pembayaran.tanggal_upload DESC, pembayaran.id_pembayaran DESC
             LIMIT :limit"
        );
        $statement->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function getEarliestOrderYear(): ?int
    {
        $statement = $this->pdo->query(
            'SELECT MIN(EXTRACT(YEAR FROM tanggal_pesan))::int FROM pesanan'
        );
        $year = $statement->fetchColumn();

        return $year === false || $year === null ? null : (int) $year;
    }

    public function getEarliestOrderDate(): ?DateTimeImmutable
    {
        $statement = $this->pdo->query('SELECT MIN(tanggal_pesan)::date FROM pesanan');
        $date = $statement->fetchColumn();

        return $date === false || $date === null ? null : new DateTimeImmutable((string) $date);
    }

  public function getOrdersForDateRange(string $startDate, string $endDate): array
{
    $start = new DateTimeImmutable($startDate);
    $end = (new DateTimeImmutable($endDate))->modify('+1 day');

    $sql = "
        SELECT *
        FROM view_laporan_penjualan
        WHERE tanggal_pesan >= :start_date
          AND tanggal_pesan < :end_date
        ORDER BY tanggal_pesan DESC, id_pesanan DESC
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        ':start_date' => $start->format('Y-m-d H:i:s'),
        ':end_date' => $end->format('Y-m-d H:i:s'),
    ]);

    return $stmt->fetchAll();
}

    private function fetchOrders(
        string $condition,
        array $parameters,
        ?int $limit = null,
        bool $includeModalDetails = false
    ): array {
        $modalOrderFields = $includeModalDetails
            ? "
                    p.diskon,
                    detail.items AS produk_detail,
                    pembayaran_terbaru.bukti_nama_asli,
                    pembayaran_terbaru.tanggal_upload,
                    pembayaran_terbaru.nama_pemilik_pengirim,
                    pembayaran_terbaru.nomor_rekening_pengirim,"
            : '';
        $modalItemsField = $includeModalDetails
            ? ",
                        JSON_AGG(
                            JSON_BUILD_OBJECT(
                                'nama_produk', produk.nama_produk,
                                'kategori_produk', CASE WHEN d.panjang_sarung_bantal IS NOT NULL OR d.panjang_sarung_guling IS NOT NULL
                                    THEN 'SARUNG_BANTAL_GULING' ELSE ku.kategori_utama END,
                                'gambar_produk', produk.gambar_produk,
                                'tipe_ukuran', d.tipe_ukuran::text,
                                'jumlah', d.jumlah,
                                'panjang', d.panjang,
                                'lebar', d.lebar,
                                'tinggi', d.tinggi,
                                'panjang_sarung_bantal', d.panjang_sarung_bantal,
                                'lebar_sarung_bantal', d.lebar_sarung_bantal,
                                'panjang_sarung_guling', d.panjang_sarung_guling,
                                'lebar_sarung_guling', d.lebar_sarung_guling,
                                'tambah_sarban', d.tambah_sarban,
                                'tambah_sargul', d.tambah_sargul,
                                'catatan_pesanan', d.catatan_pesanan
                            ) ORDER BY d.id_detail
                        ) AS items"
            : '';
        $modalPaymentFields = $includeModalDetails
            ? "
                        b.bukti_nama_asli,
                        b.tanggal_upload,
                        r.nama_pemilik AS nama_pemilik_pengirim,
                        r.nomor_rekening AS nomor_rekening_pengirim,"
            : '';

        $sql = "SELECT
                    p.id_pesanan,
                    COALESCE(p.no_invoice, 'ORD-' || p.id_pesanan::text) AS kode,
                    p.tanggal_pesan,
                    p.status_pesanan::text AS status_pesanan,
                    u.nama AS nama_pelanggan,
                    u.no_hp AS telepon,
                    p.alamat_pengiriman,
                    p.catatan_alamat,
                    p.metode_pengiriman::text AS metode_pengiriman,
                    p.catatan_pengiriman,
                    p.nomor_resi,
                    p.nomor_telepon_kurir,
                    t.tagihan_terverifikasi AS tagihan_pokok,
                    p.ongkir,
                    t.total,
                    COALESCE(detail.daftar_produk, 'Produk tidak tersedia') AS daftar_produk,
                    COALESCE(detail.daftar_spesifikasi, 'Spesifikasi tidak tersedia') AS daftar_spesifikasi,
                    pembayaran_terbaru.status_pembayaran::text AS status_pembayaran,
                    pembayaran_terbaru.metode_pembayaran::text AS metode_pembayaran,
                    pembayaran_terbaru.nominal_transfer,
                    pembayaran_terbaru.bukti_transfer,
                    batal.dibatalkan_oleh,
                    batal.status_sebelum_batal,
                    batal.nama_pembatal,
                    {$modalOrderFields}
                    pembayaran_terbaru.catatan_admin
                FROM pesanan p
                JOIN \"user\" u ON u.id_user = p.id_user
                JOIN v_pesanan_total t ON t.id_pesanan = p.id_pesanan
                LEFT JOIN LATERAL (
                    SELECT
                        r.status_lama::text AS status_sebelum_batal,
                        CASE
                            WHEN r.diubah_oleh IS NULL THEN 'SISTEM'
                            ELSE COALESCE(bu.role::text, 'TIDAK_DIKETAHUI')
                        END AS dibatalkan_oleh,
                        bu.nama AS nama_pembatal
                    FROM riwayat_status_pesanan r
                    LEFT JOIN \"user\" bu ON bu.id_user = r.diubah_oleh
                    WHERE r.id_pesanan = p.id_pesanan
                      AND r.status_baru = 'DIBATALKAN'
                    ORDER BY r.id_riwayat DESC
                    LIMIT 1
                ) batal ON p.status_pesanan = 'DIBATALKAN'
                LEFT JOIN (
                    SELECT
                        d.id_pesanan,
                        STRING_AGG(
                            produk.nama_produk || ' × ' || d.jumlah::text,
                            ', ' ORDER BY d.id_detail
                        ) AS daftar_produk,
                        STRING_AGG(
                            produk.nama_produk || CHR(10) ||
                            CASE d.tipe_ukuran::text WHEN 'CUSTOM' THEN 'Custom: ' ELSE 'Standar: ' END ||
                            CASE
                                WHEN d.panjang_sarung_bantal IS NOT NULL OR d.panjang_sarung_guling IS NOT NULL
                                THEN concat_ws(
                                    CHR(10),
                                    CASE WHEN d.panjang_sarung_bantal IS NOT NULL
                                        THEN 'Sarung Bantal: ' || d.panjang_sarung_bantal::text || ' × ' || d.lebar_sarung_bantal::text || ' cm'
                                    END,
                                    CASE WHEN d.panjang_sarung_guling IS NOT NULL
                                        THEN 'Sarung Guling: ' || d.panjang_sarung_guling::text || ' × ' || d.lebar_sarung_guling::text || ' cm'
                                    END
                                )
                                ELSE d.panjang::text || ' × ' || d.lebar::text ||
                                    CASE WHEN d.tinggi IS NOT NULL THEN ' × ' || d.tinggi::text ELSE '' END || ' cm'
                            END ||
                            CASE
                                WHEN d.tambah_sarban > 0 OR d.tambah_sargul > 0 THEN
                                    CHR(10) || '+' ||
                                    CASE WHEN d.tambah_sarban > 0 THEN d.tambah_sarban::text || ' Sarung Bantal' ELSE '' END ||
                                    CASE WHEN d.tambah_sarban > 0 AND d.tambah_sargul > 0 THEN ', ' ELSE '' END ||
                                    CASE WHEN d.tambah_sargul > 0 THEN d.tambah_sargul::text || ' Sarung Guling' ELSE '' END
                                ELSE ''
                            END,
                            CHR(10) || CHR(10) ORDER BY d.id_detail
                        ) AS daftar_spesifikasi{$modalItemsField}
                    FROM v_detail_pesanan d
                    JOIN produk ON produk.id_produk = d.id_produk
                    LEFT JOIN v_produk_kategori_utama ku ON ku.id_produk = d.id_produk
                    GROUP BY d.id_pesanan
                ) detail ON detail.id_pesanan = p.id_pesanan
                LEFT JOIN LATERAL (
                    SELECT
                        b.status_pembayaran,
                        b.metode_pembayaran,
                        b.nominal_transfer,
                        b.bukti_transfer,
                        {$modalPaymentFields}
                        b.catatan_admin
                    FROM pembayaran b
                    LEFT JOIN rekening_pengirim r ON r.id_rekening = b.id_rekening_pengirim
                    WHERE b.id_pesanan = p.id_pesanan
                    ORDER BY b.tanggal_upload DESC, b.id_pembayaran DESC
                    LIMIT 1
                ) pembayaran_terbaru ON TRUE";

        if ($condition !== '') {
            $sql .= ' WHERE ' . $condition;
        }
        $sql .= ' ORDER BY p.tanggal_pesan DESC, p.id_pesanan DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, min(100, $limit));
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($parameters);

        return $stmt->fetchAll();
    }
}