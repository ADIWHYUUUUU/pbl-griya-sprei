BEGIN;

DROP TRIGGER IF EXISTS trg_detail_pesanan_potong_stok ON public.detail_pesanan;
DROP TRIGGER IF EXISTS trg_pesanan_kembalikan_stok ON public.pesanan;

COMMIT;
