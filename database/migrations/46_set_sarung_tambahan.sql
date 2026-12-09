-- 46_set_sarung_tambahan.sql
-- Tambahan sarung bantal & guling adalah SATU SET, jadi disimpan sebagai satu
-- angka. Jalankan SETELAH migration 45, BERSAMAAN dengan patch OrderModel.
-- Data lama yang tidak berpasangan dihitung memakai angka terkecil
-- (sama dengan cara aplikasi menghitung harganya).

BEGIN;

LOCK TABLE public.detail_pesanan, public.detail_pesanan_tambahan IN ACCESS EXCLUSIVE MODE;

ALTER TABLE public.detail_pesanan
    ADD COLUMN jumlah_set_tambahan INTEGER NOT NULL DEFAULT 0
        CONSTRAINT detail_pesanan_set_tambahan_check CHECK (jumlah_set_tambahan >= 0);

UPDATE public.detail_pesanan d
SET jumlah_set_tambahan = LEAST(b.jumlah, g.jumlah)
FROM public.detail_pesanan_tambahan b
JOIN public.detail_pesanan_tambahan g
  ON g.id_detail = b.id_detail AND g.jenis_sarung = 'GULING'
WHERE b.jenis_sarung = 'BANTAL' AND b.id_detail = d.id_detail;

-- Nama kolom lama tetap tersedia agar halaman yang ada tidak perlu diubah.
CREATE OR REPLACE VIEW public.v_detail_pesanan AS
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

-- Tabel anak sekarang hanya menyimpan ukuran sarung.
DELETE FROM public.detail_pesanan_tambahan WHERE panjang IS NULL;
ALTER TABLE public.detail_pesanan_tambahan DROP COLUMN jumlah CASCADE;
ALTER TABLE public.detail_pesanan_tambahan
    ALTER COLUMN panjang SET NOT NULL,
    ALTER COLUMN lebar SET NOT NULL;

COMMIT;

-- VERIFIKASI
SELECT jumlah_set_tambahan, COUNT(*) FROM public.detail_pesanan GROUP BY 1 ORDER BY 1;
