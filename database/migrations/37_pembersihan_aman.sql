-- =====================================================================
-- 36_pembersihan_aman.sql
-- Pembersihan yang TIDAK mengubah perilaku kode aplikasi.
-- Perubahan struktur 3NF (tagihan_pokok, kategori_produk, kolom sarung,
-- remember_me_tokens) sengaja TIDAK ada di sini karena butuh perubahan PHP.
--
-- CARA PAKAI (wajib uji dulu di salinan, jangan langsung ke database live):
--   1. createdb pbl_uji
--   2. psql pbl_uji -f backup_db_pbl
--   3. psql pbl_uji -f 36_pembersihan_aman.sql
--   4. jalankan blok VERIFIKASI di paling bawah
-- Skrip ini belum pernah dijalankan (PostgreSQL tidak tersedia saat disusun).
-- =====================================================================

BEGIN;

-- ---------------------------------------------------------------------
-- 1. Backfill tagihan_pokok untuk pesanan lama yang tidak punya detail
--    (#1-#4 dan sejenisnya). Nilai diturunkan dari pembayaran terverifikasi:
--    tagihan_pokok = dibayar - ongkir + diskon
--    Hanya menyentuh baris dengan tagihan_pokok = 0 DAN tanpa detail_pesanan.
-- ---------------------------------------------------------------------
UPDATE public.pesanan p
SET tagihan_pokok = s.dibayar - p.ongkir + p.diskon
FROM (
    SELECT id_pesanan, SUM(nominal_transfer) AS dibayar
    FROM public.pembayaran
    WHERE status_pembayaran = 'TERVERIFIKASI'
    GROUP BY id_pesanan
) s
WHERE s.id_pesanan = p.id_pesanan
  AND p.tagihan_pokok = 0
  AND s.dibayar - p.ongkir + p.diskon >= 0
  AND NOT EXISTS (
      SELECT 1 FROM public.detail_pesanan d WHERE d.id_pesanan = p.id_pesanan
  );

-- ---------------------------------------------------------------------
-- 2. Hapus fungsi stok yatim (tidak ada trigger yang memakainya sejak
--    migration 33). Kolom produk.stok dan detail_pesanan.stok_dipotong
--    DIPERTAHANKAN: keputusan membuang atau menghidupkan stok belum diambil.
-- ---------------------------------------------------------------------
DROP FUNCTION IF EXISTS public.trg_detail_pesanan_potong_stok();
DROP FUNCTION IF EXISTS public.trg_pesanan_kembalikan_stok();

-- ---------------------------------------------------------------------
-- 3. Hapus tabel dan view yang tidak dipakai kode (produk_pilihan,
--    v_produk_pilihan). Beranda memakai produk.jumlah_terjual.
--    Isinya hanya 4 baris, 2 di antaranya tanpa produk dan berisi salah ketik.
-- ---------------------------------------------------------------------
DROP VIEW  IF EXISTS public.v_produk_pilihan;
DROP TABLE IF EXISTS public.produk_pilihan;

-- ---------------------------------------------------------------------
-- 4. Constraint: nomor_resi dan nomor_telepon_kurir saling eksklusif
--    menurut metode pengiriman. Data saat ini sudah memenuhi aturan ini.
-- ---------------------------------------------------------------------
ALTER TABLE public.pesanan
    ADD CONSTRAINT pesanan_pelacakan_sesuai_metode CHECK (
        (metode_pengiriman = 'INSTANT_GOJEK' AND nomor_resi IS NULL)
        OR
        (metode_pengiriman <> 'INSTANT_GOJEK' AND nomor_telepon_kurir IS NULL)
    );

-- ---------------------------------------------------------------------
-- 5. Index pada kolom foreign key yang dipakai join (belum ada di dump).
--    Index diperbolehkan.
-- ---------------------------------------------------------------------
CREATE INDEX IF NOT EXISTS idx_detail_pesanan_pesanan ON public.detail_pesanan (id_pesanan);
CREATE INDEX IF NOT EXISTS idx_detail_pesanan_produk  ON public.detail_pesanan (id_produk);
CREATE INDEX IF NOT EXISTS idx_pesanan_user           ON public.pesanan (id_user);

COMMIT;

-- =====================================================================
-- VERIFIKASI (jalankan setelah COMMIT)
-- =====================================================================
-- a. Harus kosong: pesanan terbayar tanpa detail yang tagihan_pokok-nya masih 0
--    SELECT id_pesanan FROM public.pesanan p
--    WHERE tagihan_pokok = 0 AND status_pesanan <> 'DIBATALKAN'
--      AND EXISTS (SELECT 1 FROM public.pembayaran b
--                  WHERE b.id_pesanan = p.id_pesanan AND b.status_pembayaran = 'TERVERIFIKASI');
-- b. Harus 400000, 425000, 465000, 510000 untuk #4, #2, #1, #3:
--    SELECT id_pesanan, tagihan_pokok FROM public.pesanan WHERE id_pesanan IN (1,2,3,4) ORDER BY 1;
-- c. Harus 0 baris:
--    SELECT proname FROM pg_proc WHERE proname IN ('trg_detail_pesanan_potong_stok','trg_pesanan_kembalikan_stok');
-- d. Harus 0 baris:
--    SELECT to_regclass('public.produk_pilihan'), to_regclass('public.v_produk_pilihan');
--    (hasil: dua kolom NULL)
--
-- Catatan: data yang SENGAJA tidak disentuh karena butuh keputusan Anda:
--   #16 (DIPROSES) dan #17 (DIKIRIM) tanpa pembayaran terverifikasi
--   #2 dan #17 (Gojek) tanpa nomor telepon kurir
--   gambar_produk #28, #29, #30 tanpa prefix supabase://foto_produk/
--   akun ADMIN uji dan data pesanan yang didominasi DIBATALKAN
