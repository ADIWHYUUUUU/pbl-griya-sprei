-- 45_fase3c1_sarung_tambahan.sql
-- Fase 3 langkah 8, bagian pertama (S3 sisi pesanan): kolom berulang
-- bantal/guling di detail_pesanan dipindah ke tabel anak.
-- Jalankan BERSAMAAN dengan patch PHP 3C-1.

BEGIN;

LOCK TABLE public.detail_pesanan IN ACCESS EXCLUSIVE MODE;

CREATE TABLE public.detail_pesanan_tambahan (
    id_detail    INTEGER NOT NULL
        REFERENCES public.detail_pesanan (id_detail) ON DELETE CASCADE,
    jenis_sarung VARCHAR(10) NOT NULL CHECK (jenis_sarung IN ('BANTAL', 'GULING')),
    jumlah       INTEGER NOT NULL DEFAULT 0 CHECK (jumlah >= 0),
    panjang      INTEGER CHECK (panjang > 0),
    lebar        INTEGER CHECK (lebar > 0),
    PRIMARY KEY (id_detail, jenis_sarung),
    CHECK ((panjang IS NULL) = (lebar IS NULL)),
    CHECK (jumlah > 0 OR panjang IS NOT NULL)
);

INSERT INTO public.detail_pesanan_tambahan (id_detail, jenis_sarung, jumlah, panjang, lebar)
SELECT id_detail, 'BANTAL', tambah_sarban, panjang_sarung_bantal, lebar_sarung_bantal
FROM public.detail_pesanan
WHERE tambah_sarban > 0 OR panjang_sarung_bantal IS NOT NULL OR lebar_sarung_bantal IS NOT NULL
UNION ALL
SELECT id_detail, 'GULING', tambah_sargul, panjang_sarung_guling, lebar_sarung_guling
FROM public.detail_pesanan
WHERE tambah_sargul > 0 OR panjang_sarung_guling IS NOT NULL OR lebar_sarung_guling IS NOT NULL;

-- View baca dengan nama kolom yang sama seperti sebelumnya
CREATE VIEW public.v_detail_pesanan AS
SELECT d.id_detail, d.id_pesanan, d.id_produk, d.tipe_ukuran, d.jumlah,
       d.harga_satuan, d.panjang, d.lebar, d.tinggi, d.catatan_pesanan,
       COALESCE(b.jumlah, 0) AS tambah_sarban,
       COALESCE(g.jumlah, 0) AS tambah_sargul,
       b.panjang AS panjang_sarung_bantal,
       b.lebar   AS lebar_sarung_bantal,
       g.panjang AS panjang_sarung_guling,
       g.lebar   AS lebar_sarung_guling
FROM public.detail_pesanan d
LEFT JOIN public.detail_pesanan_tambahan b
       ON b.id_detail = d.id_detail AND b.jenis_sarung = 'BANTAL'
LEFT JOIN public.detail_pesanan_tambahan g
       ON g.id_detail = d.id_detail AND g.jenis_sarung = 'GULING';

CREATE OR REPLACE VIEW public.view_laporan_penjualan AS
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

ALTER TABLE public.detail_pesanan
    DROP COLUMN tambah_sarban,
    DROP COLUMN tambah_sargul,
    DROP COLUMN panjang_sarung_bantal,
    DROP COLUMN lebar_sarung_bantal,
    DROP COLUMN panjang_sarung_guling,
    DROP COLUMN lebar_sarung_guling;

COMMIT;

-- VERIFIKASI
SELECT jenis_sarung, COUNT(*) AS baris, SUM(jumlah) AS total_tambahan,
       COUNT(panjang) AS punya_ukuran
FROM public.detail_pesanan_tambahan
GROUP BY jenis_sarung;
