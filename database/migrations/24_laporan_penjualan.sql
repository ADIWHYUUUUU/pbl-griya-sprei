-- View ini menggabungkan data pesanan, pelanggan, detail produk, dan pembayaran
-- menjadi satu tabel virtual yang siap dipakai untuk laporan penjualan
CREATE OR REPLACE VIEW view_laporan_penjualan AS

SELECT
    -- ID pesanan dari tabel pesanan
    p.id_pesanan,

    -- Kode tampilan: pakai no_invoice jika ada, fallback ke "ORD-{id}"
    COALESCE(p.no_invoice, 'ORD-' || p.id_pesanan) AS kode,

    -- Waktu pesanan dibuat dan status pesanan (dikonversi dari enum ke text)
    p.tanggal_pesan,
    p.status_pesanan::text,

    -- Nama dan nomor HP pelanggan (dari tabel user)
    u.nama  AS nama_pelanggan,
    u.no_hp AS telepon,

    -- Total bayar: ambil tagihan_pokok atau subtotal detail, lalu + ongkir - diskon
    COALESCE(p.tagihan_pokok, detail.subtotal, 0) + p.ongkir - p.diskon AS total,

    -- Daftar produk yang dipesan, contoh: "Mawar × 2, Sprei White × 1"
    COALESCE(detail.daftar_produk,      'Produk tidak tersedia')      AS daftar_produk,

    -- Spesifikasi ukuran tiap produk beserta tambahan sarung bantal/guling
    COALESCE(detail.daftar_spesifikasi, 'Spesifikasi tidak tersedia') AS daftar_spesifikasi,

    -- Info pembayaran terbaru (status, metode, nominal, bukti, catatan admin)
    bayar.status_pembayaran::text,
    bayar.metode_pembayaran::text,
    bayar.nominal_transfer,
    bayar.bukti_transfer,
    bayar.catatan_admin

FROM pesanan p

-- Gabungkan dengan tabel user untuk mendapatkan data pelanggan
-- Pakai tanda kutip karena "user" adalah kata kunci reserved di PostgreSQL
JOIN "user" u ON u.id_user = p.id_user

-- Subquery: hitung subtotal dan rangkum produk + spesifikasi per pesanan
-- LEFT JOIN agar pesanan tanpa detail tetap muncul (nilai NULL)
LEFT JOIN (
    SELECT
        d.id_pesanan,

        -- Subtotal = jumlah × harga satuan (pakai harga_dasar produk jika harga_satuan NULL)
        SUM(d.jumlah * COALESCE(d.harga_satuan, pr.harga_dasar)) AS subtotal,

        -- Gabung semua produk jadi satu baris teks, diurutkan by id_detail
        STRING_AGG(
            pr.nama_produk || ' × ' || d.jumlah,
            ', ' ORDER BY d.id_detail
        ) AS daftar_produk,

        -- Gabung spesifikasi ukuran tiap produk jadi satu teks
        STRING_AGG(
            pr.nama_produk || CHR(10) ||                  -- nama produk + baris baru

            -- Label tipe ukuran: Custom atau Standar
            CASE d.tipe_ukuran::text
                WHEN 'CUSTOM' THEN 'Custom: '
                ELSE 'Standar: '
            END ||

            -- Dimensi ukuran: panjang x lebar x tinggi cm
            d.panjang || ' × ' || d.lebar || ' × ' || d.tinggi || ' cm' ||

            -- Tambahkan info sarung bantal/guling jika jumlahnya > 0
            CASE
                WHEN d.tambah_sarban > 0 OR d.tambah_sargul > 0 THEN
                    CHR(10) || '+ ' ||
                    CASE WHEN d.tambah_sarban > 0 THEN d.tambah_sarban || ' Sarung Bantal' ELSE '' END ||
                    CASE WHEN d.tambah_sarban > 0 AND d.tambah_sargul > 0 THEN ', ' ELSE '' END ||
                    CASE WHEN d.tambah_sargul > 0 THEN d.tambah_sargul || ' Sarung Guling' ELSE '' END
                ELSE ''
            END,

            -- Pisahkan antar produk dengan baris kosong
            CHR(10) || CHR(10) ORDER BY d.id_detail
        ) AS daftar_spesifikasi

    FROM detail_pesanan d
    JOIN produk pr ON pr.id_produk = d.id_produk

    -- Kelompokkan per pesanan agar SUM dan STRING_AGG dihitung per pesanan
    GROUP BY d.id_pesanan
) detail ON detail.id_pesanan = p.id_pesanan

-- Subquery: ambil 1 data pembayaran terbaru per pesanan
-- LATERAL memungkinkan subquery merujuk ke kolom tabel luar (p.id_pesanan)
LEFT JOIN LATERAL (
    SELECT status_pembayaran, metode_pembayaran, nominal_transfer, bukti_transfer, catatan_admin
    FROM pembayaran
    WHERE id_pesanan = p.id_pesanan

    -- Urutkan terbaru: prioritas tanggal upload, lalu id terbesar jika tanggal sama
    ORDER BY tanggal_upload DESC, id_pembayaran DESC
    LIMIT 1  -- hanya ambil 1 baris (pembayaran terbaru)
) bayar ON TRUE;  -- ON TRUE karena filter sudah dilakukan di dalam subquery
