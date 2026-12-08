-- 39_hapus_produk_28_30.sql
-- Menghapus produk #28, #29, #30 beserta SEMUA pesanan yang memuatnya.
-- PERMANEN setelah COMMIT. Backup database dulu.

BEGIN;

CREATE TEMP TABLE target_pesanan ON COMMIT DROP AS
SELECT DISTINCT id_pesanan FROM public.detail_pesanan
WHERE id_produk IN (28, 29, 30);

-- Pengaman: batal bila ada pesanan yang juga berisi produk lain.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.detail_pesanan d
               JOIN target_pesanan t USING (id_pesanan)
               WHERE d.id_produk NOT IN (28, 29, 30)) THEN
        RAISE EXCEPTION 'Ada pesanan campuran dengan produk lain. Penghapusan dibatalkan.';
    END IF;
END $$;

DELETE FROM public.pembayaran
WHERE id_pesanan IN (SELECT id_pesanan FROM target_pesanan);

-- detail_pesanan ikut terhapus (ON DELETE CASCADE).
DELETE FROM public.pesanan
WHERE id_pesanan IN (SELECT id_pesanan FROM target_pesanan);

DELETE FROM public.keranjang_pelanggan
WHERE item_data ~ '"id_produk":"?(28|29|30)[",}]';

-- produk_variasi ikut terhapus (ON DELETE CASCADE).
DELETE FROM public.produk WHERE id_produk IN (28, 29, 30);

COMMIT;

-- VERIFIKASI: ketiga angka harus 0
SELECT
    (SELECT COUNT(*) FROM public.produk WHERE id_produk IN (28, 29, 30)) AS produk,
    (SELECT COUNT(*) FROM public.detail_pesanan WHERE id_produk IN (28, 29, 30)) AS detail,
    (SELECT COUNT(*) FROM public.produk_variasi WHERE id_produk IN (28, 29, 30)) AS variasi;
