-- 47_fase3c2_produk_sumber_tunggal.sql
-- Fase 3 langkah 8, bagian akhir (S2 dan S3 sisi produk). Jalankan SETELAH 46,
-- BERSAMAAN dengan patch PHP 3C-2.
--   * Kategori dan harga sprei/bedcover/paket hanya dari produk_variasi.
--   * Ukuran sarung dipindah ke produk_ukuran_sarung (satu baris per jenis).
--   * Harga set sarung disimpan di produk.harga_set_sarung (NULL = tidak dijual).
--   * produk.kategori_produk dan produk.harga_dasar dihapus.
-- TIDAK menyentuh produk terlaris: kolom produk.jumlah_terjual dan trigger
-- trg_update_produk_jumlah_terjual (di tabel pesanan) dibiarkan apa adanya.

BEGIN;

LOCK TABLE public.produk, public.produk_variasi IN ACCESS EXCLUSIVE MODE;

CREATE TABLE public.produk_ukuran_sarung (
    id_produk    INTEGER NOT NULL
        REFERENCES public.produk (id_produk) ON DELETE CASCADE,
    jenis_sarung VARCHAR(10) NOT NULL CHECK (jenis_sarung IN ('BANTAL', 'GULING')),
    panjang      INTEGER NOT NULL CHECK (panjang > 0),
    lebar        INTEGER NOT NULL CHECK (lebar > 0),
    PRIMARY KEY (id_produk, jenis_sarung)
);

INSERT INTO public.produk_ukuran_sarung (id_produk, jenis_sarung, panjang, lebar)
SELECT id_produk, 'BANTAL', panjang_sarung_bantal_standar, lebar_sarung_bantal_standar
FROM public.produk WHERE panjang_sarung_bantal_standar IS NOT NULL
UNION ALL
SELECT id_produk, 'GULING', panjang_sarung_guling_standar, lebar_sarung_guling_standar
FROM public.produk WHERE panjang_sarung_guling_standar IS NOT NULL;

ALTER TABLE public.produk
    ADD COLUMN harga_set_sarung NUMERIC(12,2)
        CONSTRAINT produk_harga_set_sarung_check CHECK (harga_set_sarung > 0);

-- Aturan lama: produk dijual sebagai sarung bila ukurannya terisi atau kategorinya sarung.
UPDATE public.produk
SET harga_set_sarung = harga_dasar
WHERE panjang_sarung_bantal_standar IS NOT NULL
   OR panjang_sarung_guling_standar IS NOT NULL
   OR kategori_produk::text IN ('SARUNG_BANTAL', 'SARUNG_GULING', 'SARUNG_BANTAL_GULING');

-- Semua penawaran katalog dalam satu view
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

-- Produk dengan nama kolom ukuran sarung yang lama, dipakai untuk membaca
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

-- Peringatan: produk yang tidak punya penawaran apa pun (tidak tampil di katalog)
DO $$
DECLARE
    v_ids TEXT;
BEGIN
    SELECT string_agg(p.id_produk::text, ', ') INTO v_ids
    FROM public.produk p
    WHERE NOT EXISTS (SELECT 1 FROM public.v_penawaran_produk o WHERE o.id_produk = p.id_produk);
    IF v_ids IS NOT NULL THEN
        RAISE NOTICE 'Produk tanpa penawaran katalog: %', v_ids;
    END IF;
END $$;

ALTER TABLE public.produk
    DROP CONSTRAINT IF EXISTS produk_ukuran_bantal_guling_berpasangan,
    DROP CONSTRAINT IF EXISTS produk_ukuran_bantal_guling_positif;
ALTER TABLE public.produk
    DROP COLUMN kategori_produk,
    DROP COLUMN harga_dasar,
    DROP COLUMN panjang_sarung_bantal_standar,
    DROP COLUMN lebar_sarung_bantal_standar,
    DROP COLUMN panjang_sarung_guling_standar,
    DROP COLUMN lebar_sarung_guling_standar;

DROP TYPE public.kategori_produk_enum;

COMMIT;

-- VERIFIKASI: bandingkan dengan katalog sebelum migrasi
SELECT p.id_produk, p.nama_produk, o.kategori_jual, o.harga_jual
FROM public.produk p
LEFT JOIN public.v_penawaran_produk o USING (id_produk)
ORDER BY p.id_produk, o.kategori_jual;

-- VERIFIKASI TERLARIS: trigger harus masih ada (1 baris) dan nilainya tidak berubah
SELECT tgname FROM pg_trigger WHERE tgname = 'trg_update_produk_jumlah_terjual';
SELECT id_produk, nama_produk, jumlah_terjual FROM public.produk
WHERE jumlah_terjual > 0 ORDER BY jumlah_terjual DESC, id_produk DESC;
