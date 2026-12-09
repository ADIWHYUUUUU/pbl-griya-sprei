-- 43_fase3a_satu_aturan_harga.sql
-- Fase 3 langkah 6 (temuan S1). Jalankan BERSAMAAN dengan pemasangan patch PHP.
-- Harga per item menjadi satu-satunya sumber; pesanan.tagihan_pokok dihapus.

BEGIN;

LOCK TABLE public.pesanan, public.detail_pesanan IN ACCESS EXCLUSIVE MODE;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.pesanan p WHERE p.tagihan_pokok > 0
               AND NOT EXISTS (SELECT 1 FROM public.detail_pesanan d
                               WHERE d.id_pesanan = p.id_pesanan)) THEN
        RAISE EXCEPTION 'Masih ada pesanan bertagihan tanpa detail. Jalankan migration 42 dulu.';
    END IF;
END $$;

-- 1. Pindahkan tagihan hasil verifikasi admin ke harga per item.
-- Pesanan satu item: harga = tagihan / jumlah.
UPDATE public.detail_pesanan d
SET harga_satuan = p.tagihan_pokok / d.jumlah
FROM public.pesanan p
WHERE p.id_pesanan = d.id_pesanan AND p.tagihan_pokok > 0
  AND (SELECT COUNT(*) FROM public.detail_pesanan x WHERE x.id_pesanan = d.id_pesanan) = 1;

-- Pesanan banyak item: dibagi sebanding dengan harga sebelumnya.
WITH lama AS (
    SELECT id_pesanan, SUM(jumlah * harga_satuan) AS subtotal
    FROM public.detail_pesanan
    GROUP BY id_pesanan
    HAVING COUNT(*) > 1 AND COUNT(*) = COUNT(harga_satuan)
)
UPDATE public.detail_pesanan d
SET harga_satuan = ROUND(d.harga_satuan * p.tagihan_pokok / lama.subtotal, 2)
FROM public.pesanan p, lama
WHERE p.id_pesanan = d.id_pesanan AND lama.id_pesanan = d.id_pesanan
  AND p.tagihan_pokok > 0 AND lama.subtotal > 0
  AND p.tagihan_pokok <> lama.subtotal;

-- Batalkan semuanya bila ada total yang berubah.
DO $$
DECLARE
    v_beda TEXT;
BEGIN
    SELECT string_agg(p.id_pesanan::text, ', ') INTO v_beda
    FROM public.pesanan p
    WHERE p.tagihan_pokok > 0
      AND p.tagihan_pokok IS DISTINCT FROM (
          SELECT SUM(d.jumlah * d.harga_satuan) FROM public.detail_pesanan d
          WHERE d.id_pesanan = p.id_pesanan);
    IF v_beda IS NOT NULL THEN
        RAISE EXCEPTION 'Total tidak sama dengan tagihan lama pada pesanan: %', v_beda;
    END IF;
END $$;

-- 2. Satu view total untuk semua modul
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

-- 3. Laporan penjualan memakai view yang sama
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
           FROM (public.detail_pesanan d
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

-- 4. Hapus kolom turunan
ALTER TABLE public.pesanan DROP COLUMN tagihan_pokok;

COMMIT;

-- VERIFIKASI
SELECT p.id_pesanan, p.status_pesanan, t.subtotal, p.ongkir, p.diskon, t.total
FROM public.pesanan p
JOIN public.v_pesanan_total t USING (id_pesanan)
WHERE p.status_pesanan <> 'DIBATALKAN'
ORDER BY p.id_pesanan;
