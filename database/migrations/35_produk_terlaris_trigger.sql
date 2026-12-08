BEGIN;

ALTER TABLE public.produk
    ADD COLUMN IF NOT EXISTS jumlah_terjual BIGINT NOT NULL DEFAULT 0
        CHECK (jumlah_terjual >= 0);

CREATE OR REPLACE FUNCTION public.sync_product_sales_count_from_order_status()
RETURNS trigger
LANGUAGE plpgsql
AS $sync_sales$
DECLARE
    v_was_counted BOOLEAN;
    v_is_counted BOOLEAN;
    v_direction INTEGER;
BEGIN
    v_was_counted := OLD.status_pesanan::text IN ('DIPROSES', 'DIKIRIM', 'SELESAI');
    v_is_counted := NEW.status_pesanan::text IN ('DIPROSES', 'DIKIRIM', 'SELESAI');

    IF v_was_counted = v_is_counted THEN
        RETURN NEW;
    END IF;

    v_direction := CASE WHEN v_is_counted THEN 1 ELSE -1 END;

    UPDATE public.produk AS p
    SET jumlah_terjual = GREATEST(
        0,
        p.jumlah_terjual + (v_direction * detail.total_jumlah)
    )
    FROM (
        SELECT d.id_produk, SUM(d.jumlah)::BIGINT AS total_jumlah
        FROM public.detail_pesanan AS d
        WHERE d.id_pesanan = NEW.id_pesanan
        GROUP BY d.id_produk
    ) AS detail
    WHERE p.id_produk = detail.id_produk;

    RETURN NEW;
END;
$sync_sales$;

DROP TRIGGER IF EXISTS trg_update_produk_jumlah_terjual ON public.pesanan;
CREATE TRIGGER trg_update_produk_jumlah_terjual
    AFTER UPDATE OF status_pesanan ON public.pesanan
    FOR EACH ROW
    WHEN (OLD.status_pesanan IS DISTINCT FROM NEW.status_pesanan)
    EXECUTE FUNCTION public.sync_product_sales_count_from_order_status();

-- Isi hitungan awal dari pesanan yang sudah dibayar dan tidak dibatalkan.
UPDATE public.produk AS p
SET jumlah_terjual = COALESCE((
    SELECT SUM(d.jumlah)::BIGINT
    FROM public.detail_pesanan AS d
    JOIN public.pesanan AS pesanan ON pesanan.id_pesanan = d.id_pesanan
    WHERE d.id_produk = p.id_produk
      AND pesanan.status_pesanan::text IN ('DIPROSES', 'DIKIRIM', 'SELESAI')
), 0);

COMMIT;
