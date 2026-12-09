-- 48_fase4a_tipe_data.sql
-- Fase 4A (temuan T1-T5). Jalankan BERSAMAAN dengan patch PHP 4A.
--   T1 semua waktu menjadi timestamptz (nilai lama adalah UTC)
--   T2 uang menjadi NUMERIC(12,0): rupiah bulat, sama dengan yang dipakai PHP
--   T3 hash password_reset_state menjadi VARCHAR(64), sama dengan remember_me_tokens
--   T4 nomor telepon kurir VARCHAR(20), sama dengan user.no_hp
--   T5 produk.motif dibatasi 150 karakter, sama dengan batas di form
-- T6 (ukuran ID) dan T7 (ukuran di detail_pesanan) sengaja tidak diubah.
-- Bila ada data yang tidak cocok, seluruh skrip batal dengan pesan yang jelas.

BEGIN;

LOCK TABLE public.pesanan, public.detail_pesanan, public.pembayaran, public."user",
    public.produk, public.produk_variasi, public.keranjang_pelanggan,
    public.password_reset_state IN ACCESS EXCLUSIVE MODE;

-- Pemeriksaan data
DO $$
DECLARE
    v_msg TEXT;
BEGIN
    SELECT concat_ws('; ',
        CASE WHEN EXISTS (SELECT 1 FROM public.pesanan WHERE ongkir <> ROUND(ongkir) OR diskon <> ROUND(diskon))
             THEN 'pesanan.ongkir/diskon berdesimal' END,
        CASE WHEN EXISTS (SELECT 1 FROM public.detail_pesanan WHERE harga_satuan <> ROUND(harga_satuan))
             THEN 'detail_pesanan.harga_satuan berdesimal' END,
        CASE WHEN EXISTS (SELECT 1 FROM public.pembayaran WHERE nominal_transfer <> ROUND(nominal_transfer))
             THEN 'pembayaran.nominal_transfer berdesimal' END,
        CASE WHEN EXISTS (SELECT 1 FROM public.produk_variasi WHERE harga <> ROUND(harga))
             THEN 'produk_variasi.harga berdesimal' END,
        CASE WHEN EXISTS (SELECT 1 FROM public.produk
                          WHERE tambahan_set_sarung_harga <> ROUND(tambahan_set_sarung_harga)
                             OR harga_set_sarung <> ROUND(harga_set_sarung))
             THEN 'produk.tambahan_set_sarung_harga/harga_set_sarung berdesimal' END,
        CASE WHEN EXISTS (SELECT 1 FROM public.pesanan WHERE LENGTH(nomor_telepon_kurir) > 20)
             THEN 'nomor_telepon_kurir lebih dari 20 karakter' END,
        CASE WHEN EXISTS (SELECT 1 FROM public.produk WHERE LENGTH(motif) > 150)
             THEN 'motif lebih dari 150 karakter' END
    ) INTO v_msg;
    IF v_msg <> '' THEN
        RAISE EXCEPTION 'Data belum siap: %', v_msg;
    END IF;
END $$;

-- View dibuat ulang karena bergantung pada kolom yang tipenya berubah
DROP VIEW public.view_laporan_penjualan;
DROP VIEW public.v_pesanan_total;
DROP VIEW public.v_produk_kategori_utama;
DROP VIEW public.v_penawaran_produk;
DROP VIEW public.v_produk;
DROP VIEW public.v_detail_pesanan;

-- T1: timestamptz (nilai lama disimpan sebagai UTC)
ALTER TABLE public.pesanan
    ALTER COLUMN tanggal_pesan TYPE TIMESTAMPTZ USING tanggal_pesan AT TIME ZONE 'UTC',
    ALTER COLUMN tanggal_verifikasi_admin TYPE TIMESTAMPTZ USING tanggal_verifikasi_admin AT TIME ZONE 'UTC';
ALTER TABLE public.pembayaran
    ALTER COLUMN tanggal_upload TYPE TIMESTAMPTZ USING tanggal_upload AT TIME ZONE 'UTC',
    ALTER COLUMN tanggal_verifikasi TYPE TIMESTAMPTZ USING tanggal_verifikasi AT TIME ZONE 'UTC';
ALTER TABLE public."user"
    ALTER COLUMN created_at TYPE TIMESTAMPTZ USING created_at AT TIME ZONE 'UTC';
ALTER TABLE public.produk
    ALTER COLUMN created_at TYPE TIMESTAMPTZ USING created_at AT TIME ZONE 'UTC';
ALTER TABLE public.keranjang_pelanggan
    ALTER COLUMN created_at TYPE TIMESTAMPTZ USING created_at AT TIME ZONE 'UTC',
    ALTER COLUMN updated_at TYPE TIMESTAMPTZ USING updated_at AT TIME ZONE 'UTC';
ALTER TABLE public.password_reset_state
    ALTER COLUMN password_reset_otp_expires_at TYPE TIMESTAMPTZ USING password_reset_otp_expires_at AT TIME ZONE 'UTC',
    ALTER COLUMN password_reset_last_sent_at TYPE TIMESTAMPTZ USING password_reset_last_sent_at AT TIME ZONE 'UTC',
    ALTER COLUMN password_reset_verified_at TYPE TIMESTAMPTZ USING password_reset_verified_at AT TIME ZONE 'UTC',
    ALTER COLUMN password_reset_grant_expires_at TYPE TIMESTAMPTZ USING password_reset_grant_expires_at AT TIME ZONE 'UTC',
    ALTER COLUMN password_reset_request_window_started_at TYPE TIMESTAMPTZ USING password_reset_request_window_started_at AT TIME ZONE 'UTC';

-- T2: uang dalam rupiah bulat
ALTER TABLE public.pesanan
    ALTER COLUMN ongkir TYPE NUMERIC(12,0),
    ALTER COLUMN diskon TYPE NUMERIC(12,0);
ALTER TABLE public.detail_pesanan ALTER COLUMN harga_satuan TYPE NUMERIC(12,0);
ALTER TABLE public.pembayaran ALTER COLUMN nominal_transfer TYPE NUMERIC(12,0);
ALTER TABLE public.produk_variasi ALTER COLUMN harga TYPE NUMERIC(12,0);
ALTER TABLE public.produk
    ALTER COLUMN tambahan_set_sarung_harga TYPE NUMERIC(12,0),
    ALTER COLUMN harga_set_sarung TYPE NUMERIC(12,0);

-- T3: hash
ALTER TABLE public.password_reset_state
    ALTER COLUMN password_reset_otp_digest TYPE VARCHAR(64),
    ALTER COLUMN password_reset_flow_digest TYPE VARCHAR(64),
    ALTER COLUMN password_reset_grant_digest TYPE VARCHAR(64);

-- T4 dan T5
ALTER TABLE public.pesanan ALTER COLUMN nomor_telepon_kurir TYPE VARCHAR(20);
ALTER TABLE public.produk ALTER COLUMN motif TYPE VARCHAR(150);

-- Fungsi auto-cancel: bandingkan langsung dengan clock_timestamp() (timestamptz)
CREATE OR REPLACE FUNCTION public.auto_cancel_expired_orders()
RETURNS integer
LANGUAGE plpgsql
VOLATILE
PARALLEL UNSAFE
SECURITY INVOKER
SET search_path = pg_catalog, public
AS $auto_cancel$
DECLARE
    v_cancelled_count integer := 0;
BEGIN
    WITH expired_orders AS MATERIALIZED (
        SELECT p.id_pesanan
        FROM public.pesanan AS p
        WHERE p.status_pesanan IN (
            'MENUNGGU_VERIFIKASI'::public.status_pesanan_enum,
            'MENUNGGU_PEMBAYARAN'::public.status_pesanan_enum
        )
          AND CASE
                WHEN p.status_pesanan = 'MENUNGGU_PEMBAYARAN'::public.status_pesanan_enum
                THEN COALESCE(
                    (
                        SELECT CASE
                            WHEN b.status_pembayaran = 'DITOLAK'::public.status_pembayaran_enum
                            THEN b.tanggal_verifikasi
                        END
                        FROM public.pembayaran AS b
                        WHERE b.id_pesanan = p.id_pesanan
                        ORDER BY b.tanggal_upload DESC, b.id_pembayaran DESC
                        LIMIT 1
                    ),
                    p.tanggal_verifikasi_admin,
                    p.tanggal_pesan
                ) + INTERVAL '48 hours'
                ELSE p.tanggal_pesan + INTERVAL '48 hours'
              END <= clock_timestamp()
          AND NOT EXISTS (
                SELECT 1
                FROM public.pembayaran AS b
                WHERE b.id_pesanan = p.id_pesanan
                  AND b.status_pembayaran IN (
                      'MENUNGGU_VERIFIKASI'::public.status_pembayaran_enum,
                      'TERVERIFIKASI'::public.status_pembayaran_enum
                  )
          )
        ORDER BY p.tanggal_pesan, p.id_pesanan
        FOR UPDATE OF p SKIP LOCKED
    ), cancelled_orders AS (
        UPDATE public.pesanan AS p
        SET status_pesanan = 'DIBATALKAN'::public.status_pesanan_enum
        FROM expired_orders AS expired
        WHERE p.id_pesanan = expired.id_pesanan
          AND p.status_pesanan IN (
              'MENUNGGU_VERIFIKASI'::public.status_pesanan_enum,
              'MENUNGGU_PEMBAYARAN'::public.status_pesanan_enum
          )
        RETURNING p.id_pesanan
    )
    SELECT COUNT(*)::integer
    INTO v_cancelled_count
    FROM cancelled_orders;

    RAISE NOTICE 'Auto-cancel expired orders finished: % order(s) cancelled.', v_cancelled_count;
    RETURN v_cancelled_count;
END;
$auto_cancel$;

-- View dibuat ulang
CREATE VIEW public.v_detail_pesanan AS
SELECT d.id_detail, d.id_pesanan, d.id_produk, d.tipe_ukuran, d.jumlah,
       d.harga_satuan, d.panjang, d.lebar, d.tinggi, d.catatan_pesanan,
       d.jumlah_set_tambahan AS tambah_sarban,
       d.jumlah_set_tambahan AS tambah_sargul,
       b.panjang AS panjang_sarung_bantal,
       b.lebar   AS lebar_sarung_bantal,
       g.panjang AS panjang_sarung_guling,
       g.lebar   AS lebar_sarung_guling,
       d.jumlah_set_tambahan
FROM public.detail_pesanan d
LEFT JOIN public.detail_pesanan_tambahan b
       ON b.id_detail = d.id_detail AND b.jenis_sarung = 'BANTAL'
LEFT JOIN public.detail_pesanan_tambahan g
       ON g.id_detail = d.id_detail AND g.jenis_sarung = 'GULING';

CREATE VIEW public.v_pesanan_total AS
SELECT p.id_pesanan,
       COALESCE(SUM(d.jumlah * d.harga_satuan), 0) AS subtotal,
       CASE WHEN p.tanggal_verifikasi_admin IS NOT NULL
             AND p.status_pesanan <> 'MENUNGGU_VERIFIKASI'
            THEN SUM(d.jumlah * d.harga_satuan) END AS tagihan_terverifikasi,
       COALESCE(SUM(d.jumlah * d.harga_satuan), 0) + p.ongkir - p.diskon AS total
FROM public.pesanan p
LEFT JOIN public.detail_pesanan d ON d.id_pesanan = p.id_pesanan
GROUP BY p.id_pesanan;

CREATE VIEW public.v_penawaran_produk AS
SELECT id_produk, kategori_jual, harga_jual, panjang_kasur, lebar_kasur FROM (
    (SELECT DISTINCT ON (v.id_produk, v.jenis_variasi)
            v.id_produk,
            CASE v.jenis_variasi WHEN 'PAKET' THEN 'SPREI_BED_COVER' ELSE v.jenis_variasi END AS kategori_jual,
            v.harga AS harga_jual, v.panjang_kasur, v.lebar_kasur
     FROM public.produk_variasi v
     WHERE v.jenis_variasi IN ('SPREI', 'BED_COVER', 'PAKET')
     ORDER BY v.id_produk, v.jenis_variasi, v.harga, v.panjang_kasur, v.lebar_kasur)
    UNION ALL
    SELECT p.id_produk, 'SARUNG_BANTAL_GULING', p.harga_set_sarung, NULL::integer, NULL::integer
    FROM public.produk p
    WHERE p.harga_set_sarung IS NOT NULL
) o;

CREATE VIEW public.v_produk_kategori_utama AS
SELECT DISTINCT ON (id_produk) id_produk, kategori_jual AS kategori_utama
FROM public.v_penawaran_produk
ORDER BY id_produk, CASE kategori_jual
    WHEN 'SPREI' THEN 1 WHEN 'BED_COVER' THEN 2
    WHEN 'SPREI_BED_COVER' THEN 3 ELSE 4 END;

CREATE VIEW public.v_produk AS
SELECT p.id_produk, p.nama_produk, p.tinggi_standar, p.deskripsi, p.gambar_produk,
       p.created_at, p.jenis_kain, p.motif, p.tambahan_set_sarung_harga,
       p.jumlah_terjual, p.harga_set_sarung,
       sb.panjang AS panjang_sarung_bantal_standar,
       sb.lebar   AS lebar_sarung_bantal_standar,
       sg.panjang AS panjang_sarung_guling_standar,
       sg.lebar   AS lebar_sarung_guling_standar
FROM public.produk p
LEFT JOIN public.produk_ukuran_sarung sb ON sb.id_produk = p.id_produk AND sb.jenis_sarung = 'BANTAL'
LEFT JOIN public.produk_ukuran_sarung sg ON sg.id_produk = p.id_produk AND sg.jenis_sarung = 'GULING';

CREATE VIEW public.view_laporan_penjualan AS
 SELECT p.id_pesanan,
    COALESCE(p.no_invoice, (('ORD-'::text || p.id_pesanan))::character varying) AS kode,
    p.tanggal_pesan,
    (p.status_pesanan)::text AS status_pesanan,
    u.nama AS nama_pelanggan,
    u.no_hp AS telepon,
    t.total,
    COALESCE(detail.daftar_produk, 'Produk tidak tersedia'::text) AS daftar_produk,
    COALESCE(detail.daftar_spesifikasi, 'Spesifikasi tidak tersedia'::text) AS daftar_spesifikasi,
    (bayar.status_pembayaran)::text AS status_pembayaran,
    (bayar.metode_pembayaran)::text AS metode_pembayaran,
    bayar.nominal_transfer,
    bayar.bukti_transfer,
    bayar.catatan_admin
   FROM ((((public.pesanan p
     JOIN public.v_pesanan_total t ON ((t.id_pesanan = p.id_pesanan)))
     JOIN public."user" u ON ((u.id_user = p.id_user)))
     LEFT JOIN ( SELECT d.id_pesanan,
            string_agg((((pr.nama_produk)::text || ' × '::text) || d.jumlah), ', '::text ORDER BY d.id_detail) AS daftar_produk,
            string_agg(((((((((((pr.nama_produk)::text || chr(10)) ||
                CASE (d.tipe_ukuran)::text
                    WHEN 'CUSTOM'::text THEN 'Custom: '::text
                    ELSE 'Standar: '::text
                END) || d.panjang) || ' × '::text) || d.lebar) || ' × '::text) || d.tinggi) || ' cm'::text) ||
                CASE
                    WHEN ((d.tambah_sarban > 0) OR (d.tambah_sargul > 0)) THEN ((((chr(10) || '+ '::text) ||
                    CASE
                        WHEN (d.tambah_sarban > 0) THEN (d.tambah_sarban || ' Sarung Bantal'::text)
                        ELSE ''::text
                    END) ||
                    CASE
                        WHEN ((d.tambah_sarban > 0) AND (d.tambah_sargul > 0)) THEN ', '::text
                        ELSE ''::text
                    END) ||
                    CASE
                        WHEN (d.tambah_sargul > 0) THEN (d.tambah_sargul || ' Sarung Guling'::text)
                        ELSE ''::text
                    END)
                    ELSE ''::text
                END), (chr(10) || chr(10)) ORDER BY d.id_detail) AS daftar_spesifikasi
           FROM (public.v_detail_pesanan d
             JOIN public.produk pr ON ((pr.id_produk = d.id_produk)))
          GROUP BY d.id_pesanan) detail ON ((detail.id_pesanan = p.id_pesanan)))
     LEFT JOIN LATERAL ( SELECT pembayaran.status_pembayaran,
            pembayaran.metode_pembayaran,
            pembayaran.nominal_transfer,
            pembayaran.bukti_transfer,
            pembayaran.catatan_admin
           FROM public.pembayaran
          WHERE (pembayaran.id_pesanan = p.id_pesanan)
          ORDER BY pembayaran.tanggal_upload DESC, pembayaran.id_pembayaran DESC
         LIMIT 1) bayar ON (true));

-- D4: tanggal verifikasi tidak boleh lebih awal dari tanggal pesan.
-- Dipasang hanya bila data sudah bersih; bila belum, hanya diberi peringatan.
DO $$
DECLARE
    v_ids TEXT;
BEGIN
    SELECT string_agg(id_pesanan::text, ', ') INTO v_ids
    FROM public.pesanan WHERE tanggal_verifikasi_admin < tanggal_pesan;
    IF v_ids IS NULL THEN
        ALTER TABLE public.pesanan ADD CONSTRAINT pesanan_verifikasi_setelah_pesan
            CHECK (tanggal_verifikasi_admin IS NULL OR tanggal_verifikasi_admin >= tanggal_pesan);
    ELSE
        RAISE NOTICE 'CHECK tanggal verifikasi belum dipasang. Pesanan bermasalah: %', v_ids;
    END IF;
END $$;

COMMIT;

-- VERIFIKASI: semua kolom waktu harus timestamp with time zone
SELECT table_name, column_name, data_type FROM information_schema.columns
WHERE table_schema = 'public' AND data_type LIKE 'timestamp%'
ORDER BY data_type, table_name, column_name;
