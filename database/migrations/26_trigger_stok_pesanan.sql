-- 26_trigger_stok_pesanan.sql
--
-- Stok produk dipotong SAAT PESANAN DIBUAT dan dikembalikan saat pesanan
-- DIBATALKAN (oleh customer, admin, maupun auto_cancel_expired_orders()).
--
--  * Hanya item ukuran STANDAR yang memakai stok (item CUSTOM tidak),
--    sama seperti pengecekan di OrderController.
--  * Pemotongan memakai UPDATE ... WHERE stok >= jumlah, jadi aman dari
--    race condition: dua checkout bersamaan tidak bisa menjual stok yang sama.
--  * Kolom detail_pesanan.stok_dipotong menandai item yang benar-benar sudah
--    memotong stok, sehingga pengembalian selalu tepat dan tidak ganda.
--  * Pesanan yang dibuat SEBELUM migrasi ini bertanda false: stoknya tidak
--    dipotong ulang dan tidak akan dikembalikan saat dibatalkan. Setelah
--    migrasi, hitung ulang stok fisik lalu isi lewat form produk admin.

ALTER TABLE detail_pesanan
    ADD COLUMN IF NOT EXISTS stok_dipotong boolean NOT NULL DEFAULT false;

-- 1) Potong stok ketika baris detail_pesanan dibuat
CREATE OR REPLACE FUNCTION public.trg_detail_pesanan_potong_stok()
RETURNS trigger
LANGUAGE plpgsql
SET search_path = pg_catalog, public
AS $potong_stok$
BEGIN
    IF NEW.tipe_ukuran::text = 'STANDAR' THEN
        UPDATE public.produk
        SET stok = stok - NEW.jumlah
        WHERE id_produk = NEW.id_produk
          AND stok >= NEW.jumlah;

        IF NOT FOUND THEN
            RAISE EXCEPTION 'Stok produk % tidak mencukupi untuk jumlah %',
                NEW.id_produk, NEW.jumlah
                USING ERRCODE = 'check_violation';
        END IF;

        NEW.stok_dipotong := true;
    END IF;

    RETURN NEW;
END;
$potong_stok$;

DROP TRIGGER IF EXISTS trg_detail_pesanan_potong_stok ON public.detail_pesanan;
CREATE TRIGGER trg_detail_pesanan_potong_stok
    BEFORE INSERT ON public.detail_pesanan
    FOR EACH ROW
    EXECUTE FUNCTION public.trg_detail_pesanan_potong_stok();

-- 2) Kembalikan stok ketika pesanan menjadi DIBATALKAN
CREATE OR REPLACE FUNCTION public.trg_pesanan_kembalikan_stok()
RETURNS trigger
LANGUAGE plpgsql
SET search_path = pg_catalog, public
AS $kembalikan_stok$
BEGIN
    WITH dikembalikan AS (
        UPDATE public.detail_pesanan
        SET stok_dipotong = false
        WHERE id_pesanan = NEW.id_pesanan
          AND stok_dipotong
        RETURNING id_produk, jumlah
    ), total AS (
        SELECT id_produk, SUM(jumlah)::integer AS qty
        FROM dikembalikan
        GROUP BY id_produk
    )
    UPDATE public.produk AS pr
    SET stok = pr.stok + total.qty
    FROM total
    WHERE pr.id_produk = total.id_produk;

    RETURN NULL;
END;
$kembalikan_stok$;

DROP TRIGGER IF EXISTS trg_pesanan_kembalikan_stok ON public.pesanan;
CREATE TRIGGER trg_pesanan_kembalikan_stok
    AFTER UPDATE OF status_pesanan ON public.pesanan
    FOR EACH ROW
    WHEN (
        NEW.status_pesanan::text = 'DIBATALKAN'
        AND OLD.status_pesanan IS DISTINCT FROM NEW.status_pesanan
    )
    EXECUTE FUNCTION public.trg_pesanan_kembalikan_stok();
