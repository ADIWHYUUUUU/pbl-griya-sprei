-- 42_hapus_pesanan_tanpa_detail.sql
-- Menghapus pesanan lama #1, #3, #4 (tanpa detail produk). PERMANEN.

BEGIN;

CREATE TEMP TABLE target ON COMMIT DROP AS
SELECT p.id_pesanan FROM public.pesanan p
WHERE p.id_pesanan IN (1, 3, 4)
  AND NOT EXISTS (SELECT 1 FROM public.detail_pesanan d WHERE d.id_pesanan = p.id_pesanan);

DELETE FROM public.pembayaran WHERE id_pesanan IN (SELECT id_pesanan FROM target);
DELETE FROM public.pesanan WHERE id_pesanan IN (SELECT id_pesanan FROM target);

COMMIT;
