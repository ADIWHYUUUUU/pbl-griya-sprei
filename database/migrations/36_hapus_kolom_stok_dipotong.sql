BEGIN;

DROP FUNCTION IF EXISTS public.trg_detail_pesanan_potong_stok();
DROP FUNCTION IF EXISTS public.trg_pesanan_kembalikan_stok();

ALTER TABLE public.detail_pesanan
    DROP COLUMN IF EXISTS stok_dipotong;

COMMIT;
